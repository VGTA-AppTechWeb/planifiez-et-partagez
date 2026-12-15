<?php
// Socle du calendrier : réglages d'installation (config.php), réglages modifiables depuis l'admin
// (config.json dans le dossier des données), lecture-écriture des JSON sous verrou, adresse IP, chemins.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

ini_set('display_errors', '0'); // les erreurs vont dans le journal du serveur, jamais au navigateur

const CAL_RACINE  = __DIR__;
const CAL_VERSION = '1.0.0';

/** Réglages d'installation : config.php (copie de config.exemple.php), sinon valeurs par défaut. */
function cal_install(): array {
    static $c = null;
    if ($c !== null) return $c;
    $defauts = [
        'dossier_donnees'     => dirname(__DIR__) . '/calendrier-donnees',
        'fuseau'              => 'Europe/Paris',
        'admin_mdp_hash'      => '',
        'admin_entete'        => '',
        'proxys_de_confiance' => [],
        'taches_auto'         => true,
        'user_agent'          => 'calendrier-ecran/' . CAL_VERSION . ' (logiciel libre, AGPL-3.0)',
    ];
    $f = __DIR__ . '/config.php';
    $lu = is_file($f) ? include $f : [];
    $c = array_merge($defauts, is_array($lu) ? $lu : []);
    $c['proxys_de_confiance'] = array_values(array_filter(array_map('trim', (array)$c['proxys_de_confiance'])));
    $c['dossier_donnees'] = rtrim((string)$c['dossier_donnees'], '/\\');
    return $c;
}

date_default_timezone_set(in_array(cal_install()['fuseau'], timezone_identifiers_list(), true) ? cal_install()['fuseau'] : 'Europe/Paris');

define('CAL_DATA', cal_install()['dossier_donnees']);
const CAL_CONFIG  = CAL_DATA . '/config.json';
const CAL_REPLAYS = CAL_DATA . '/replays';

/** Crée le dossier des données et ses protections (au cas où il serait placé dans la racine web). */
function cal_preparer_donnees(): bool {
    if (!is_dir(CAL_DATA) && !mkdir(CAL_DATA, 0750, true) && !is_dir(CAL_DATA)) return false;
    $protections = [
        '.htaccess'  => "# Données privées du calendrier : jamais servies par le serveur web\n"
                      . "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
                      . "<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n",
        'index.html' => '',
    ];
    foreach ($protections as $nom => $contenu) {
        if (!is_file(CAL_DATA . '/' . $nom)) file_put_contents(CAL_DATA . '/' . $nom, $contenu);
    }
    return is_writable(CAL_DATA);
}
cal_preparer_donnees();

require_once __DIR__ . '/_acces.php';

function cal_libelles_defaut(): array {
    return [
        'chat'          => "💬 Messages de l'équipe",
        'speciaux'      => '⭐ Événement spécial',
        'a_faire'       => '📝 À faire',
        'faits'         => '✅ Faits',
        'programme'     => '📅 Programme du jour',
        'cocher'        => 'Marquer comme fait',
        'coche'         => 'Fait ✅',
        'dispo'         => '▶ DISPO',
        'indispo'       => '✕ INDISPO',
        'compteur'      => '{n} disponible(s) sur {total}',
        'agenda_vide'   => "Aucun événement aujourd'hui.",
    ];
}

function cal_defaults(): array {
    return [
        'titre'            => 'Calendrier du jour',
        'ics_url'          => '',
        'rafraichissement' => 2,
        'replays_titre'    => '🎧 Replays',
        'modules'          => ['replays' => true, 'chat' => true, 'evenements' => true],
        'emissions'        => [],
        'libelles'         => cal_libelles_defaut(),
        'prefixes'         => ['a_faire' => 'todo:', 'fait' => 'ok:', 'alerte' => '!'],
        'mots_ignores'     => [],
    ];
}

function cal_config(): array {
    $d = cal_defaults();
    $c = is_file(CAL_CONFIG) ? json_decode((string)file_get_contents(CAL_CONFIG), true) : null;
    if (!is_array($c)) return $d;
    $c = array_merge($d, $c);
    foreach (['modules', 'libelles', 'prefixes'] as $k) $c[$k] = array_merge($d[$k], (array)$c[$k]);
    $c['mots_ignores'] = array_values(array_filter(array_map('strval', (array)$c['mots_ignores'])));
    foreach ($c['emissions'] as &$em) $em['source'] = cal_source_valide($em['source'] ?? '', (string)($em['url'] ?? ''));
    unset($em);
    return $c;
}

function cal_config_save(array $c): bool {
    cal_preparer_donnees();
    return file_put_contents(CAL_CONFIG, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

/** Types de source des replays (un fichier par type dans sources/). */
const CAL_SOURCES = [
    'rss' => 'Flux RSS / podcast',
    'ici' => 'Page ici.fr (exemple)',
];

/** Type de source d'une émission ; sans réglage : « ici » pour une page ici.fr, sinon « rss ». */
function cal_source_valide(string $source, string $url): string {
    if (isset(CAL_SOURCES[$source])) return $source;
    return preg_match('#^https?://(www\.)?ici\.fr/#i', $url) ? 'ici' : 'rss';
}

/** Nom de fichier stable pour la page téléchargée d'une émission. */
function cal_fichier_emission(string $nom): string {
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom) ?: $nom;
    $s = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $s)), '-');
    return CAL_REPLAYS . '/' . ($s ?: md5($nom)) . '.html';
}

/** Lit un fichier JSON des données (tableau vide s'il manque ou s'il est illisible). */
function cal_json_lire(string $f): array {
    if (!is_file($f)) return [];
    $h = fopen($f, 'r');
    if (!$h) return [];
    flock($h, LOCK_SH);
    $d = json_decode((string)stream_get_contents($h), true);
    flock($h, LOCK_UN); fclose($h);
    return is_array($d) ? $d : [];
}

/** Modifie un fichier JSON sous verrou (lecture + écriture d'un bloc) : aucune perte si deux écrans écrivent en même temps. */
function cal_json_maj(string $f, callable $modifier) {
    if (!is_dir(dirname($f))) mkdir(dirname($f), 0750, true);
    $h = fopen($f, 'c+');
    if (!$h) return null;
    flock($h, LOCK_EX);
    $d = json_decode((string)stream_get_contents($h), true);
    $d = is_array($d) ? $d : [];
    $res = $modifier($d);
    ftruncate($h, 0); rewind($h);
    fwrite($h, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $res;
}

/** Refuse une action d'admin lancée depuis un autre site (en plus du jeton CSRF). */
function cal_meme_site(): void {
    $s = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    $o = $_SERVER['HTTP_ORIGIN'] ?? '';
    $refus = ($s !== '' && !in_array($s, ['same-origin', 'none'], true))
          || ($o !== '' && parse_url($o, PHP_URL_HOST) !== explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
    if ($refus) { http_response_code(403); exit('Origine refusée'); }
}

/** Date AAAA-MM-JJ valide, sinon chaîne vide. */
function cal_date(string $d): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
}

// ── Proxys de confiance et adresse du visiteur ──────────────────────────────

/** Vrai si $ip appartient à la plage $plage (adresse seule ou notation CIDR, IPv4 ou IPv6). */
function cal_ip_dans(string $ip, string $plage): bool {
    [$reseau, $bits] = array_pad(explode('/', $plage, 2), 2, null);
    $a = inet_pton($ip); $b = inet_pton((string)$reseau);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = $bits === null ? strlen($a) * 8 : max(0, min(strlen($a) * 8, (int)$bits));
    $octets = intdiv($bits, 8); $reste = $bits % 8;
    if (substr($a, 0, $octets) !== substr($b, 0, $octets)) return false;
    if ($reste === 0) return true;
    $masque = (0xFF << (8 - $reste)) & 0xFF;
    return (ord($a[$octets]) & $masque) === (ord($b[$octets]) & $masque);
}

function cal_proxy_de_confiance(string $ip): bool {
    foreach (cal_install()['proxys_de_confiance'] as $p) if (cal_ip_dans($ip, $p)) return true;
    return false;
}

/** Adresse IP du visiteur : X-Forwarded-For n'est lu que si la requête vient d'un proxy de confiance. */
function cal_ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!cal_proxy_de_confiance($ip) || empty($_SERVER['HTTP_X_FORWARDED_FOR'])) return $ip;
    // On remonte la chaîne depuis la droite et on garde la première adresse qui n'est pas un proxy de confiance
    foreach (array_reverse(array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']))) as $x) {
        if (filter_var($x, FILTER_VALIDATE_IP) === false) break;
        $ip = $x;
        if (!cal_proxy_de_confiance($x)) break;
    }
    return $ip;
}

/** Vrai si la page est servie en HTTPS (directement, ou derrière un proxy de confiance). */
function cal_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    return cal_proxy_de_confiance((string)($_SERVER['REMOTE_ADDR'] ?? ''))
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Chemin web du dossier de l'outil (ex. « /calendrier/ » ou « / »), quel que soit le script appelé. */
function cal_chemin_base(): string {
    $script = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
    $nom    = (string)($_SERVER['SCRIPT_NAME'] ?? '/');
    $rel    = str_replace('\\', '/', substr($script, strlen(realpath(CAL_RACINE) ?: CAL_RACINE)));
    if ($rel !== '' && str_ends_with($nom, $rel)) return rtrim(substr($nom, 0, -strlen($rel)), '/') . '/';
    return rtrim(dirname($nom), '/') . '/';
}

/** Adresse complète du dossier de l'outil (pour les liens imprimés : QR codes, lien de l'écran). */
function cal_url_base(): string {
    $hote = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$|^\[[0-9a-f:]+\](:\d+)?$/i', $hote)) $hote = 'localhost';
    return (cal_https() ? 'https' : 'http') . '://' . $hote . cal_chemin_base();
}

// ── Fichiers envoyés (QR codes, pièces jointes) servis par fichier.php ──────

const CAL_DOSSIERS_PUBLICS = ['qr_speciaux', 'uploads'];

/** Lien (relatif à la racine de l'outil) vers un fichier du dossier de données. */
function cal_lien_fichier(string $rel): string {
    return 'fichier.php?f=' . str_replace('%2F', '/', rawurlencode($rel));
}

/** Chemin réel d'un fichier public des données (qr_speciaux/…, uploads/…), ou '' s'il est refusé. */
function cal_fichier_public(string $rel): string {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (!preg_match('#^(' . implode('|', CAL_DOSSIERS_PUBLICS) . ')/#', $rel) || str_contains($rel, '..')) return '';
    $f = realpath(CAL_DATA . '/' . $rel);
    $base = realpath(CAL_DATA);
    if (!$f || !$base || !is_file($f) || !str_starts_with($f, $base . DIRECTORY_SEPARATOR)) return '';
    return $f;
}

/** Retrouve le fichier derrière un lien enregistré (« fichier.php?f=… »). */
function cal_fichier_depuis_lien(string $lien): string {
    parse_str((string)parse_url($lien, PHP_URL_QUERY), $q);
    return cal_fichier_public((string)($q['f'] ?? ''));
}

// ── Tâches automatiques (sans cron) ─────────────────────────────────────────

/**
 * Envoie la réponse au navigateur, puis lance les tâches de fond si la dernière série date de plus d'une heure
 * (réglage taches_auto). Les tâches ne retardent donc jamais l'écran.
 */
function cal_repondre_puis_taches(string $corps): void {
    $lancer = cal_install()['taches_auto'] && cal_taches_dues();
    if (!$lancer) { echo $corps; return; }
    ignore_user_abort(true);
    header('Content-Length: ' . strlen($corps));
    header('Connection: close');
    echo $corps;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    else { while (ob_get_level()) ob_end_flush(); flush(); }
    cal_lancer_taches();
}

const CAL_TACHES = CAL_DATA . '/taches.json';

function cal_taches_dues(): bool {
    return time() - (int)(cal_json_lire(CAL_TACHES)['derniere'] ?? 0) >= 3600;
}

/** Lance les tâches (récupération des replays), une seule fois à la fois. */
function cal_lancer_taches(string $origine = 'auto'): void {
    $verrou = fopen(CAL_DATA . '/taches.lock', 'c');
    if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) return; // déjà en cours
    if ($origine === 'auto' && !cal_taches_dues()) { flock($verrou, LOCK_UN); return; }
    cal_json_maj(CAL_TACHES, function (&$t) use ($origine) { $t['derniere'] = time(); $t['origine'] = $origine; });
    set_time_limit(300);
    require_once __DIR__ . '/_replays.php';
    cal_recuperer_replays();
    flock($verrou, LOCK_UN);
    fclose($verrou);
}
