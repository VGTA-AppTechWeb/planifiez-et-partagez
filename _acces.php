<?php
// Accès à l'écran : mot de passe de l'écran et lien automatique (?ecran=…), réglés dans l'admin.
// Rien n'est stocké en clair (hash) ; une connexion réussie pose un cookie signé, valable un an,
// qui devient invalide dès que le mot de passe ou le lien change.
// Limite d'essais commune à l'écran et à l'admin : 10 erreurs par adresse IP en 15 min, puis refus.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const ACCES_FICHIER    = CAL_DATA . '/acces.json';
const ACCES_SECRET     = CAL_DATA . '/secret.key';
const ACCES_ESSAIS     = CAL_DATA . '/acces_essais.json';
const ACCES_MAX_ECHECS = 10;
const ACCES_FENETRE    = 900;
const ACCES_CLES       = ['mdp' => "Mot de passe de l'écran", 'lien' => 'Lien automatique (écran / Raspberry Pi)'];

function acces_secret(): string {
    if (!is_file(ACCES_SECRET)) {
        file_put_contents(ACCES_SECRET, bin2hex(random_bytes(32)), LOCK_EX);
        chmod(ACCES_SECRET, 0600);
    }
    return trim((string)file_get_contents(ACCES_SECRET));
}

/** Hashes (non vides) : ['mdp' => '$2y$…', 'lien' => '…']. */
function acces_hashes(): array {
    return array_filter(array_intersect_key(cal_json_lire(ACCES_FICHIER), ACCES_CLES));
}

function acces_protege(): bool {
    return (bool)acces_hashes();
}

/** Change (ou retire si $valeur est vide) une clé d'accès. */
function acces_definir(string $cle, ?string $valeur): void {
    if (!isset(ACCES_CLES[$cle])) return;
    cal_json_maj(ACCES_FICHIER, function (&$d) use ($cle, $valeur) {
        if ($valeur === null || $valeur === '') unset($d[$cle]);
        else $d[$cle] = password_hash($valeur, PASSWORD_DEFAULT);
    });
}

function acces_empreinte(): string {
    return hash('sha256', json_encode(acces_hashes()));
}

function acces_signature(): string {
    return hash_hmac('sha256', 'ecran|' . acces_empreinte(), acces_secret());
}

function acces_nom_cookie(): string {
    // Un nom par installation : deux calendriers sur le même domaine ne se mélangent pas
    return 'calendrier_ecran_' . substr(hash('sha256', CAL_RACINE), 0, 8);
}

function acces_poser_cookie(): void {
    setcookie(acces_nom_cookie(), acces_signature(), [
        'expires' => time() + 365 * 86400, 'path' => cal_chemin_base(),
        'secure' => cal_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

/** Vrai si l'écran n'est pas protégé ou si le navigateur a un cookie valide. */
function acces_ok(): bool {
    if (!acces_protege()) return true;
    $c = (string)($_COOKIE[acces_nom_cookie()] ?? '');
    return $c !== '' && hash_equals(acces_signature(), $c);
}

/**
 * Échecs récents de l'adresse IP du visiteur (fenêtre glissante de 15 min).
 * $action : 'lire', 'ajouter' (un échec de plus) ou 'effacer' (après une connexion réussie).
 */
function acces_echecs(string $action = 'lire'): int {
    $ip = cal_ip();
    return (int)cal_json_maj(ACCES_ESSAIS, function (&$d) use ($ip, $action) {
        $limite = time() - ACCES_FENETRE;
        foreach ($d as $k => $temps) { // oublie les vieux échecs
            $d[$k] = array_values(array_filter((array)$temps, fn($t) => $t > $limite));
            if (!$d[$k]) unset($d[$k]);
        }
        if ($action === 'ajouter') $d[$ip][] = time();
        if ($action === 'effacer') unset($d[$ip]);
        return count($d[$ip] ?? []);
    });
}

function acces_trop_d_essais(): bool {
    return acces_echecs() >= ACCES_MAX_ECHECS;
}

/** Vérifie un mot de passe d'écran (ou un lien automatique) et pose le cookie. */
function acces_connexion(string $essai): bool {
    if (acces_trop_d_essais()) return false;
    foreach (acces_hashes() as $hash) {
        if ($essai !== '' && password_verify($essai, $hash)) {
            acces_poser_cookie();
            acces_echecs('effacer');
            return true;
        }
    }
    acces_echecs('ajouter');
    usleep(500000); // freine les essais en série
    return false;
}

/** À appeler en tête des API de l'écran. */
function acces_exiger(): void {
    if (acces_ok()) return;
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'acces_requis']);
    exit;
}
