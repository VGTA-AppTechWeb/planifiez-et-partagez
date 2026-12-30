<?php
// Protection de l'administration : mot de passe haché (config.php) + session PHP + jeton CSRF + limite d'essais.
// Mode SSO facultatif (désactivé par défaut) : un portail (Authelia, Authentik, oauth2-proxy…) transmet un en-tête.
// Sans mot de passe ni SSO réglé, l'administration reste FERMÉE.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__ . '/_config.php';

const ADMIN_DUREE = 12 * 3600; // une session d'admin inactive expire au bout de 12 h

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function admin_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('calendrier_admin_' . substr(hash('sha256', CAL_RACINE), 0, 8));
    session_set_cookie_params([
        'lifetime' => 0, 'path' => cal_chemin_base(), 'secure' => cal_https(),
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (!empty($_SESSION['admin']) && time() - (int)($_SESSION['vu'] ?? 0) > ADMIN_DUREE) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['vu'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/** Nom de l'utilisateur transmis par le portail SSO, si ce mode est activé et que la requête vient bien du proxy. */
function admin_sso(): string {
    $entete = trim((string)cal_install()['admin_entete']);
    if ($entete === '') return '';
    $proxys = cal_install()['proxys_de_confiance'];
    if ($proxys && !cal_proxy_de_confiance((string)($_SERVER['REMOTE_ADDR'] ?? ''))) return '';
    return trim((string)($_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $entete))] ?? ''));
}

function admin_configuree(): bool {
    $h = (string)cal_install()['admin_mdp_hash'];
    return ($h !== '' && password_get_info($h)['algo'] !== null) || trim((string)cal_install()['admin_entete']) !== '';
}

function admin_connecte(): bool {
    admin_session();
    return !empty($_SESSION['admin']) || admin_sso() !== '';
}

function admin_csrf(): string {
    admin_session();
    return (string)$_SESSION['csrf'];
}

function admin_csrf_champ(): string {
    return '<input type="hidden" name="csrf" value="' . e(admin_csrf()) . '">';
}

/** Vérifie le jeton CSRF (champ « csrf », paramètre d'URL ou en-tête X-CSRF) et l'origine de la requête. */
function admin_csrf_verifier(): void {
    cal_meme_site();
    $jeton = (string)($_POST['csrf'] ?? $_GET['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals(admin_csrf(), $jeton)) { http_response_code(403); exit('Jeton de sécurité invalide : rechargez la page.'); }
}

/** À appeler en tête des pages d'admin (HTML) : affiche la connexion ou la page « fermée » si besoin. */
function admin_exiger(): void {
    admin_session();
    if (isset($_GET['deconnexion'])) {
        admin_csrf_verifier();
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: ' . strtok((string)$_SERVER['REQUEST_URI'], '?'));
        exit;
    }
    if (admin_connecte()) return;
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    if (!admin_configuree()) { http_response_code(503); admin_page_fermee(); exit; }
    if ((string)cal_install()['admin_mdp_hash'] === '') { // SSO seul, et l'en-tête n'est pas arrivé
        http_response_code(403);
        exit('Accès réservé : connectez-vous par votre portail d’authentification.');
    }

    $erreur = ''; $code = 401;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mdp_admin'])) {
        admin_csrf_verifier();
        if (acces_trop_d_essais()) {
            $code = 429;
            $erreur = 'Trop d’essais. Réessayez dans 15 minutes.';
        } elseif (password_verify((string)$_POST['mdp_admin'], (string)cal_install()['admin_mdp_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            acces_echecs('effacer');
            header('Location: ' . $_SERVER['REQUEST_URI'], true, 303);
            exit;
        } else {
            acces_echecs('ajouter');
            usleep(500000);
            $erreur = 'Mot de passe incorrect.';
        }
    }
    http_response_code($code);
    admin_page_connexion($erreur);
    exit;
}

/** Variante pour les API JSON de l'admin : 403 sans session, jeton CSRF obligatoire. */
function admin_exiger_json(): void {
    header('Content-Type: application/json; charset=utf-8');
    if (!admin_connecte()) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Non autorisé']); exit; }
    admin_csrf_verifier();
}

/** Lien de déconnexion (vide en mode SSO : c'est le portail qui gère la session). */
/** $versAdmin : chemin relatif vers le dossier admin/ depuis la page (« », « admin/ » ou « ../admin/ »). */
function admin_lien_deconnexion(string $versAdmin = ''): string {
    if (admin_sso() !== '' && empty($_SESSION['admin'])) return '';
    return $versAdmin . '?deconnexion&csrf=' . rawurlencode(admin_csrf());
}

function admin_style(): string {
    return '<link rel="icon" type="image/png" href="' . e(cal_chemin_base()) . 'assets/icone-32.png">'
         . '<style>:root{color-scheme:dark}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0e1116;color:#e6ebf2;'
         . 'font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;padding:20px;box-sizing:border-box}'
         . '.carte{background:#161b22;border:1px solid #2a313c;border-radius:14px;padding:26px;max-width:560px;width:100%}'
         . 'h1{font-size:1.2rem;margin:0 0 10px}p,li{color:#b6bfcc}code,pre{background:#0e1116;border:1px solid #2a313c;border-radius:6px;padding:1px 5px;font-size:.88rem}'
         . 'pre{padding:10px;white-space:pre-wrap;word-break:break-all}input{font:inherit;width:100%;box-sizing:border-box;padding:10px 12px;border-radius:9px;'
         . 'border:1px solid #2a313c;background:#0e1116;color:#e6ebf2;margin:6px 0 12px}button{font:inherit;font-weight:600;padding:10px 18px;border-radius:10px;'
         . 'border:0;background:#4f9cf9;color:#04101f;cursor:pointer}.err{color:#f85149;margin:0 0 8px}</style>';
}

function admin_page_fermee(): void {
    $config = is_file(CAL_RACINE . '/config.php');
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>Administration fermée — Planifiez &amp; Partagez</title>' . admin_style() . '</head><body><div class="carte">'
       . '<h1>🔒 Administration fermée</h1><p>Aucun mot de passe d’administration n’est réglé : par sécurité, l’administration reste fermée.</p>'
       . '<ol>' . ($config ? '' : '<li>Copiez <code>config.exemple.php</code> en <code>config.php</code> (dans le dossier du calendrier).</li>')
       . '<li>Sur le serveur, lancez <pre>php outils/mot-de-passe.php</pre>(avec Docker : <code>docker compose run --rm calendrier php outils/mot-de-passe.php</code>).</li>'
       . '<li>Collez la ligne obtenue dans <code>config.php</code>, à la place de <code>\'admin_mdp_hash\' =&gt; \'\'</code>.</li>'
       . '<li>Rechargez cette page (avec Docker, relancez d’abord <code>docker compose up -d --build</code>).</li></ol>'
       . '<p>Plus de détails : <a href="https://apptech.fr/outils/planifiez-et-partagez/documentation/installation">documentation, page Installation</a>.</p></div></body></html>';
}

function admin_page_connexion(string $erreur): void {
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>Connexion — Planifiez &amp; Partagez</title>' . admin_style() . '</head><body>'
       . '<form class="carte" method="post"><h1>⚙️ Planifiez &amp; Partagez</h1>'
       . ($erreur !== '' ? '<p class="err">' . e($erreur) . '</p>' : '')
       . '<label for="mdp">Mot de passe</label><input type="password" id="mdp" name="mdp_admin" autocomplete="current-password" required autofocus>'
       . admin_csrf_champ() . '<button>Se connecter</button></form></body></html>';
}
