<?php
// Administration du calendrier : réglages, accès de l'écran, replays, textes, chat, événements.
// Protégée par le mot de passe d'admin (config.php) ou, en option, par un portail SSO (voir _admin.php).
require __DIR__ . '/../_admin.php';
require __DIR__ . '/../_replays.php';
admin_exiger();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

const JOURS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'];
const CHAT_FILE = CAL_DATA . '/chat_messages.json';
const SEEN_FILE = CAL_DATA . '/chat_seen.json';
const SPECIAUX  = CAL_DATA . '/evenements_speciaux.json';
const TEXTES = [
    'chat' => 'Titre du chat', 'speciaux' => 'Titre des événements spéciaux', 'programme' => 'Titre du programme du jour',
    'a_faire' => 'Titre des tâches à faire', 'faits' => 'Titre des tâches faites', 'cocher' => 'Bulle de la case à cocher',
    'coche' => 'Bulle de la case cochée', 'dispo' => 'Replay disponible', 'indispo' => 'Replay indisponible',
    'compteur' => 'Compteur des replays ({n} et {total})', 'agenda_vide' => 'Agenda vide',
];

/**
 * Vérifie que le dossier des données n'est pas lisible depuis le web.
 * Hors de la racine web : rien à craindre. Dedans : on essaie de lire un fichier témoin par HTTP.
 */
function verifier_donnees_web(): array {
    $data = realpath(CAL_DATA) ?: CAL_DATA;
    $racine = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
    if ($racine === '' || !str_starts_with($data . '/', rtrim($racine, '/') . '/')) return ['ok', 'hors de la racine web'];
    $temoin = CAL_DATA . '/verification-web.txt';
    $jeton  = bin2hex(random_bytes(8));
    file_put_contents($temoin, $jeton);
    $chemin = str_replace('%2F', '/', rawurlencode(substr($data, strlen(rtrim($racine, '/'))))) . '/verification-web.txt';
    // 1) le serveur web local, sous le nom du site (marche aussi dans un conteneur) ; 2) l'adresse publique
    $hote  = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $r = ['code' => 0];
    foreach (array_unique([(int)($_SERVER['SERVER_PORT'] ?? 0), $https ? 443 : 80]) as $port) {
        if ($port <= 0) continue;
        $url = ($https ? 'https' : 'http') . "://$hote:$port$chemin";
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_RESOLVE => ["$hote:$port:127.0.0.1"],
                                CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*']);
        $corps = curl_exec($ch);
        $r = ['data' => is_string($corps) ? $corps : '', 'code' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), 'err' => curl_error($ch)];
        curl_close($ch);
        if ($r['code'] !== 0) break;
    }
    if ($r['code'] === 0) {
        $url = (cal_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $chemin;
        $r = cal_telecharger($url, 4);
    }
    unlink($temoin);
    if ($r['code'] === 200 && trim($r['data']) === $jeton) return ['danger', $url];
    if ($r['code'] === 0) return ['inconnu', 'dans la racine web, vérification impossible (' . $r['err'] . ')'];
    return ['protege', 'dans la racine web, mais protégé (HTTP ' . $r['code'] . ')'];
}

$c = cal_config();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_csrf_verifier();
    $p = fn($k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $msg = ''; $ancre = ''; $sauver = true;

    switch ($p('action')) {
        case 'general':
            $ics = $p('ics_url');
            if ($ics !== '' && !preg_match('#^https?://#i', $ics)) { $msg = 'Le lien .ics doit commencer par http:// ou https://'; $sauver = false; break; }
            $c['titre']            = mb_substr($p('titre'), 0, 80) ?: 'Calendrier du jour';
            $c['replays_titre']    = mb_substr($p('replays_titre'), 0, 80) ?: '🎧 Replays';
            $c['ics_url']          = $ics;
            $c['rafraichissement'] = max(1, min(60, (int)$p('rafraichissement')));
            $msg = 'Réglages enregistrés.'; $ancre = '#general';
            break;

        case 'acces':
            $sauver = false; $ancre = '#acces';
            if ($p('quoi') === 'mdp') {
                $mdp = $p('mdp_ecran');
                if ($mdp !== '' && mb_strlen($mdp) < 6) { $msg = 'Mot de passe trop court (6 caractères minimum).'; break; }
                acces_definir('mdp', $mdp);
                $msg = $mdp === '' ? "Mot de passe de l'écran retiré." : "Mot de passe de l'écran enregistré.";
            } elseif ($p('quoi') === 'lien') {
                $jeton = bin2hex(random_bytes(16));
                acces_definir('lien', $jeton);
                $_SESSION['lien_neuf'] = cal_url_base() . '?affichage&ecran=' . $jeton;
                $msg = 'Nouveau lien créé. Copiez-le maintenant : il ne sera plus affiché.';
            } elseif ($p('quoi') === 'retirer_lien') {
                acces_definir('lien', null);
                $msg = 'Lien automatique supprimé.';
            }
            break;

        case 'modules':
            foreach (array_keys($c['modules']) as $m) $c['modules'][$m] = isset($_POST['modules'][$m]);
            $msg = 'Affichage mis à jour.'; $ancre = '#affichage';
            break;

        case 'textes':
            foreach (array_keys(TEXTES) as $k) $c['libelles'][$k] = mb_substr($p('lib_' . $k), 0, 80) ?: cal_libelles_defaut()[$k];
            foreach (['a_faire' => 'todo:', 'fait' => 'ok:', 'alerte' => '!'] as $k => $defaut) {
                $c['prefixes'][$k] = mb_substr(mb_strtolower($p('pre_' . $k)), 0, 20) ?: $defaut;
            }
            $c['mots_ignores'] = array_values(array_filter(array_map(fn($m) => mb_substr(trim($m), 0, 60), explode("\n", $p('mots_ignores')))));
            $msg = 'Textes enregistrés.'; $ancre = '#textes';
            break;

        case 'emissions':
            $liste = [];
            foreach ((array)($_POST['em'] ?? []) as $em) {
                $nom = trim((string)($em['nom'] ?? '')); $url = trim((string)($em['url'] ?? ''));
                if ($nom === '' || isset($em['supprimer'])) continue;
                if (!preg_match('#^https?://#i', $url)) { $msg = "Lien invalide pour « $nom »."; $sauver = false; break 2; }
                $jours = array_values(array_intersect(array_map('intval', (array)($em['jours'] ?? [])), array_keys(JOURS)));
                $liste[] = ['nom' => mb_substr($nom, 0, 80), 'url' => $url, 'source' => cal_source_valide((string)($em['source'] ?? ''), $url), 'jours' => $jours];
            }
            $c['emissions'] = $liste;
            $msg = count($liste) . ' émission(s) enregistrée(s). Pensez à « Récupérer maintenant » pour les nouvelles.'; $ancre = '#replays';
            break;

        case 'recuperer':
            $sauver = false;
            cal_json_maj(CAL_TACHES, function (&$t) { $t['derniere'] = time(); $t['origine'] = 'admin'; });
            $r = cal_recuperer_replays();
            $ok = count(array_filter($r, fn($x) => $x === 'ok'));
            $msg = "Replays récupérés : $ok/" . count($r) . '.'; $ancre = '#replays';
            break;

        case 'vider_chat':
            $sauver = false;
            file_put_contents(CHAT_FILE, '[]', LOCK_EX);
            file_put_contents(SEEN_FILE, '{}', LOCK_EX);
            $msg = 'Chat vidé.'; $ancre = '#chat';
            break;
    }
    if ($sauver && !cal_config_save($c)) $msg = "Erreur : impossible d'écrire la configuration.";
    $_SESSION['msg'] = $msg;
    header('Location: ./' . $ancre, true, 303);
    exit;
}

$msg      = (string)($_SESSION['msg'] ?? '');
$lienNeuf = (string)($_SESSION['lien_neuf'] ?? '');
unset($_SESSION['msg'], $_SESSION['lien_neuf']);
$chat     = cal_json_lire(CHAT_FILE);
$last     = cal_json_lire(CAL_REPLAYS . '/last_fetch.json');
$speciaux = array_values(array_filter(cal_json_lire(SPECIAUX), fn($ev) => ($ev['fin'] ?? '') >= date('Y-m-d')));
$dernier  = !empty($last['timestamp']) ? (new DateTime($last['timestamp'] . 'Z'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d/m/Y à H:i') : 'jamais';
$hashes   = acces_hashes();
$verif    = verifier_donnees_web();
$ecriture = is_writable(CAL_DATA);
$taches   = cal_json_lire(CAL_TACHES);
$deco     = admin_lien_deconnexion();
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Gestion — <?= e($c['titre']) ?></title>
<link rel="icon" type="image/png" href="../assets/icone-32.png">
<style>
  :root{color-scheme:dark;--fond:#0e1116;--carte:#161b22;--carte2:#1c222c;--ligne:#2a313c;--texte:#e6ebf2;--doux:#8d97a6;--bleu:#4f9cf9;--vert:#3fb950;--rouge:#f85149;--orange:#d29922}
  *{box-sizing:border-box}
  body{margin:0;background:var(--fond);color:var(--texte);font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
  header{position:sticky;top:0;z-index:5;background:rgba(14,17,22,.9);backdrop-filter:blur(10px);border-bottom:1px solid var(--ligne)}
  .tete{max-width:980px;margin:0 auto;padding:12px 20px;display:flex;align-items:center;gap:16px;flex-wrap:wrap}
  .tete h1{font-size:1.1rem;margin:0;flex:1}
  nav{display:flex;gap:4px;flex-wrap:wrap}
  nav a{color:var(--doux);text-decoration:none;padding:6px 10px;border-radius:8px;font-size:.9rem}
  nav a:hover{background:var(--carte);color:var(--texte)}
  main{max-width:980px;margin:0 auto;padding:20px 20px 60px}
  section{background:var(--carte);border:1px solid var(--ligne);border-radius:14px;padding:20px;margin-top:18px;scroll-margin-top:70px}
  h2{font-size:1.15rem;margin:0 0 4px}
  .aide{color:var(--doux);margin:0 0 16px;font-size:.9rem}
  label{display:flex;flex-direction:column;gap:5px;font-size:.85rem;color:var(--doux);flex:1;min-width:200px}
  input[type=text],input[type=url],input[type=number]{font:inherit;color:var(--texte);background:var(--fond);border:1px solid var(--ligne);border-radius:9px;padding:9px 11px;width:100%}
  input:focus{outline:none;border-color:var(--bleu)}
  .ligne{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px}
  .btn{display:inline-flex;align-items:center;gap:6px;font:inherit;font-weight:600;padding:9px 16px;border-radius:10px;border:1px solid var(--ligne);background:var(--carte2);color:var(--texte);cursor:pointer;text-decoration:none}
  .btn:hover{border-color:var(--bleu)}
  .btn.plein{background:var(--bleu);border-color:var(--bleu);color:#04101f}
  .btn.danger{border-color:#6e2a2f;color:#ff9b95}
  .actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:6px}
  .message{background:#12261a;border:1px solid #2b5a38;padding:10px 14px;border-radius:10px;margin:0}
  .interrupteurs{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:12px}
  .inter{display:flex;align-items:center;gap:10px;background:var(--carte2);border:1px solid var(--ligne);border-radius:10px;padding:12px;color:var(--texte);font-size:.95rem;flex-direction:row;min-width:0}
  .inter input{width:18px;height:18px}
  table{width:100%;border-collapse:collapse;font-size:.9rem}
  th{text-align:left;color:var(--doux);font-weight:500;padding:6px;border-bottom:1px solid var(--ligne)}
  td{padding:6px;border-bottom:1px solid var(--ligne);vertical-align:middle}
  td.jours{white-space:nowrap}
  .jour{display:inline-flex;flex:none;min-width:0;flex-direction:column;align-items:center;gap:2px;font-size:.7rem;color:var(--doux);margin-right:4px}
  th.c-nom{width:26%} th.c-jours{width:230px} th.c-etat{width:70px} th.c-sup{width:50px}
  .etat{font-size:.8rem;white-space:nowrap}
  .ok{color:var(--vert)} .ko{color:var(--rouge)}
  .nouveau td{background:rgba(79,156,249,.05)}
  .copie{display:flex;gap:8px}
  .copie input{font-family:ui-monospace,monospace;font-size:.82rem}
  ul.evs{list-style:none;padding:0;margin:0 0 14px}
  ul.evs li{padding:8px 0;border-bottom:1px solid var(--ligne)}
  ul.evs small{color:var(--doux)}
  select,textarea{font:inherit;color:var(--texte);background:var(--fond);border:1px solid var(--ligne);border-radius:9px;padding:9px 11px;width:100%}
  textarea{min-height:70px}
  input[type=password]{font:inherit;color:var(--texte);background:var(--fond);border:1px solid var(--ligne);border-radius:9px;padding:9px 11px;width:100%}
  .alerte{background:#2d1517;border:1px solid #6e2a2f;padding:12px 14px;border-radius:10px;margin:18px 0 0;color:#ffb3ad}
  .alerte strong{color:#fff}
  .note{background:#2a2312;border:1px solid #5c4a1c;padding:10px 14px;border-radius:10px;margin:12px 0 0;color:#e8d29a;font-size:.9rem}
  .etats{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
  .puce{font-size:.82rem;padding:3px 10px;border-radius:99px;background:var(--carte2);border:1px solid var(--ligne)}
  th.c-src{width:150px}
  .grille{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-bottom:12px}
  .grille label{min-width:0}
  code{background:var(--fond);border:1px solid var(--ligne);border-radius:6px;padding:1px 5px;font-size:.85rem}
  @media (max-width:760px){table,tbody,tr,td{display:block;width:100%} thead{display:none} tr{border:1px solid var(--ligne);border-radius:10px;padding:8px;margin-bottom:10px} td{border:none}}
</style>
<body>
<header>
  <div class="tete">
    <h1>⚙️ Gestion du calendrier</h1>
    <nav>
      <a href="#general">Réglages</a><a href="#acces">Accès</a><a href="#affichage">Affichage</a><a href="#replays">Replays</a>
      <a href="#textes">Textes</a><a href="#chat">Chat</a><a href="#evenements">Événements</a><a href="../" target="_blank">Voir ↗</a>
      <?php if ($deco): ?><a href="<?= e($deco) ?>">Se déconnecter</a><?php endif; ?>
    </nav>
  </div>
</header>
<main>
  <?php if ($verif[0] === 'danger'): ?>
    <div class="alerte">⚠️ <strong>Vos données sont lisibles depuis le web</strong> (<?= e($verif[1]) ?>). Lien de l'agenda, chat, mots de passe hachés :
      tout le monde peut les lire. Déplacez le dossier des données hors de la racine web (réglage <code>dossier_donnees</code> de
      <code>config.php</code>) ou protégez-le (voir « Sécurité » dans le README).</div>
  <?php endif; ?>
  <?php if (!$ecriture): ?>
    <div class="alerte">⚠️ <strong>Le dossier des données n'est pas accessible en écriture</strong> : <code><?= e(CAL_DATA) ?></code>.</div>
  <?php endif; ?>
  <?php if ($msg): ?><p class="message" style="margin-top:18px"><?= e($msg) ?></p><?php endif; ?>

  <section id="general">
    <h2>Réglages</h2>
    <p class="aide">Le calendrier affiche les rendez-vous du jour d'un agenda partagé (lien .ics : Outlook, Google Agenda, Nextcloud…).</p>
    <form method="post">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="general">
      <div class="ligne">
        <label>Titre de la page<input type="text" name="titre" value="<?= e($c['titre']) ?>"></label>
        <label>Titre de la rubrique replays<input type="text" name="replays_titre" value="<?= e($c['replays_titre']) ?>"></label>
      </div>
      <div class="ligne">
        <label>Lien de l'agenda (.ics)<input type="url" name="ics_url" value="<?= e($c['ics_url']) ?>" placeholder="https://…/calendar.ics"></label>
      </div>
      <div class="ligne">
        <label>Rechargement de l'agenda (minutes)<input type="number" name="rafraichissement" min="1" max="60" value="<?= (int)$c['rafraichissement'] ?>"></label>
      </div>
      <div class="actions"><button class="btn plein">Enregistrer</button></div>
    </form>
    <div class="etats" style="margin-top:16px">
      <span class="puce">Données : <?= $verif[0] === 'ok' ? '✅ hors de la racine web' : ($verif[0] === 'protege' ? '✅ protégées' : ($verif[0] === 'danger' ? '⚠️ lisibles depuis le web' : '❔ ' . e($verif[1]))) ?></span>
      <span class="puce">Fuseau : <?= e(date_default_timezone_get()) ?></span>
      <span class="puce">Connexion : <?= cal_https() ? '🔒 HTTPS' : '⚠️ HTTP sans chiffrement' ?></span>
      <span class="puce">Version <?= e(CAL_VERSION) ?></span>
    </div>
  </section>

  <section id="acces">
    <h2>Accès de l'écran</h2>
    <p class="aide">Sans mot de passe ni lien, toute personne qui connaît l'adresse voit l'écran. Le lien automatique sert à l'écran
      d'affichage (Raspberry Pi) : il connecte sans taper le mot de passe. Régénérez-le s'il a fuité, l'ancien ne marchera plus.
      État : <strong><?= $hashes ? 'protégé' : 'non protégé' ?></strong>.</p>
    <?php if ($lienNeuf): ?>
      <div class="copie" style="margin-bottom:14px"><input type="text" readonly value="<?= e($lienNeuf) ?>" id="lienNeuf">
        <button class="btn" type="button" onclick="navigator.clipboard.writeText(document.getElementById('lienNeuf').value);this.textContent='Copié ✓'">Copier</button></div>
    <?php endif; ?>
    <form method="post" class="ligne" style="align-items:flex-end">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="acces"><input type="hidden" name="quoi" value="mdp">
      <label>Mot de passe de l'écran <?= isset($hashes['mdp']) ? '(réglé — laisser vide pour le retirer)' : '(aucun)' ?>
        <input type="password" name="mdp_ecran" autocomplete="new-password" placeholder="6 caractères minimum"></label>
      <button class="btn plein">Enregistrer</button>
    </form>
    <div class="actions">
      <form method="post"><?= admin_csrf_champ() ?><input type="hidden" name="action" value="acces"><input type="hidden" name="quoi" value="lien">
        <button class="btn"><?= isset($hashes['lien']) ? '🔄 Régénérer' : '🔗 Créer' ?> le lien automatique</button></form>
      <?php if (isset($hashes['lien'])): ?>
      <form method="post"><?= admin_csrf_champ() ?><input type="hidden" name="action" value="acces"><input type="hidden" name="quoi" value="retirer_lien">
        <button class="btn danger">Supprimer le lien</button></form>
      <?php endif; ?>
    </div>
  </section>

  <section id="affichage">
    <h2>Affichage</h2>
    <p class="aide">Choisissez les rubriques visibles sur l'écran. Adresse de l'écran d'affichage (portrait) : <code><?= e(cal_url_base()) ?>?affichage</code></p>
    <form method="post">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="modules">
      <div class="interrupteurs">
        <label class="inter"><input type="checkbox" name="modules[replays]" <?= $c['modules']['replays'] ? 'checked' : '' ?>> 🎧 Replays</label>
        <label class="inter"><input type="checkbox" name="modules[chat]" <?= $c['modules']['chat'] ? 'checked' : '' ?>> 💬 Chat de l'équipe</label>
        <label class="inter"><input type="checkbox" name="modules[evenements]" <?= $c['modules']['evenements'] ? 'checked' : '' ?>> ⭐ Événements spéciaux</label>
      </div>
      <div class="actions"><button class="btn plein">Enregistrer</button></div>
    </form>
  </section>

  <section id="replays">
    <h2>Replays</h2>
    <p class="aide">Pour chaque émission (ou podcast) : le nom affiché, l'adresse à vérifier, son type et les jours où elle passe.
      <strong>Flux RSS / podcast</strong> : un épisode publié le jour même avec un fichier audio = disponible.
      <strong>Page ici.fr</strong> : exemple d'adaptateur pour une page web (voir <code>sources/</code> pour en écrire un).
      Dernière récupération : <strong><?= e($dernier) ?></strong>
      (<?= cal_install()['taches_auto'] ? 'automatique, au plus une fois par heure' : 'par cron uniquement' ?><?= !empty($taches['origine']) ? ', dernière lancée par : ' . e($taches['origine']) : '' ?>).</p>
    <form method="post">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="emissions">
      <table>
        <thead><tr><th class="c-nom">Émission</th><th>Adresse (flux ou page)</th><th class="c-src">Type</th><th class="c-jours">Jours</th><th class="c-etat">État</th><th class="c-sup">Suppr.</th></tr></thead>
        <tbody>
        <?php foreach (array_merge($c['emissions'], [['nom' => '', 'url' => '', 'source' => 'rss', 'jours' => [1, 2, 3, 4, 5]]]) as $i => $em):
            $nouveau = $em['nom'] === ''; $etat = $last['detail'][$em['nom']] ?? null; ?>
          <tr class="<?= $nouveau ? 'nouveau' : '' ?>">
            <td><input type="text" name="em[<?= $i ?>][nom]" value="<?= e($em['nom']) ?>" placeholder="<?= $nouveau ? '＋ Nouvelle émission' : '' ?>" aria-label="Nom"></td>
            <td><input type="url" name="em[<?= $i ?>][url]" value="<?= e($em['url']) ?>" placeholder="https://…" aria-label="Adresse"></td>
            <td><select name="em[<?= $i ?>][source]" aria-label="Type de source"><?php foreach (CAL_SOURCES as $k => $lib): ?><option value="<?= $k ?>" <?= $em['source'] === $k ? 'selected' : '' ?>><?= e($lib) ?></option><?php endforeach; ?></select></td>
            <td class="jours"><?php foreach (JOURS as $n => $j): ?><label class="jour"><?= $j ?><input type="checkbox" name="em[<?= $i ?>][jours][]" value="<?= $n ?>" <?= in_array($n, (array)$em['jours']) ? 'checked' : '' ?>></label><?php endforeach; ?></td>
            <td class="etat"><?= $nouveau ? '' : ($etat === 'ok' ? '<span class="ok">✓ lu</span>' : ($etat === 'format non reconnu' ? '<span class="ko" title="La page a été lue mais aucun épisode n\'a été reconnu : vérifiez le type ou l\'adresse">⚠ format</span>' : ($etat ? '<span class="ko" title="' . e($etat) . '">✗ erreur</span>' : '—'))) ?></td>
            <td><?php if (!$nouveau): ?><input type="checkbox" name="em[<?= $i ?>][supprimer]" title="Supprimer" aria-label="Supprimer"><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="actions"><button class="btn plein">Enregistrer les émissions</button></div>
    </form>
    <form method="post" class="actions" style="margin-top:12px">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="recuperer">
      <button class="btn">🔄 Récupérer maintenant</button>
    </form>
  </section>

  <section id="textes">
    <h2>Textes de l'écran</h2>
    <p class="aide">Adaptez les titres et les mots-clés à votre équipe. Un champ vide reprend le texte par défaut.</p>
    <form method="post">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="textes">
      <div class="grille">
        <?php foreach (TEXTES as $k => $lib): ?>
          <label><?= e($lib) ?><input type="text" name="lib_<?= $k ?>" value="<?= e($c['libelles'][$k]) ?>"></label>
        <?php endforeach; ?>
      </div>
      <p class="aide">Mots-clés en début de titre d'un rendez-vous de l'agenda :</p>
      <div class="grille">
        <label>« À faire » (ex. <code>todo: Appeler l'imprimeur</code>)<input type="text" name="pre_a_faire" value="<?= e($c['prefixes']['a_faire']) ?>"></label>
        <label>« Fait » (ex. <code>ok: Envoyer le programme</code>)<input type="text" name="pre_fait" value="<?= e($c['prefixes']['fait']) ?>"></label>
        <label>Alerte à l'écran quand il apparaît (ex. <code>! Réunion déplacée</code>)<input type="text" name="pre_alerte" value="<?= e($c['prefixes']['alerte']) ?>"></label>
      </div>
      <label>Rendez-vous à cacher : un mot par ligne (un titre qui contient ce mot n'est pas affiché)
        <textarea name="mots_ignores" placeholder="ex. congés"><?= e(implode("\n", $c['mots_ignores'])) ?></textarea></label>
      <div class="actions" style="margin-top:12px"><button class="btn plein">Enregistrer</button></div>
    </form>
  </section>

  <section id="chat">
    <h2>Chat de l'équipe</h2>
    <p class="aide"><?= count($chat) ?> message(s) enregistré(s).<?php if ($chat): $m = end($chat); ?> Dernier : <strong><?= e($m['author'] ?? '') ?></strong> — <?= e(mb_substr($m['message'] ?? '', 0, 80)) ?><?php endif; ?></p>
    <form method="post" class="actions" onsubmit="return confirm('Supprimer tous les messages du chat ?')">
      <?= admin_csrf_champ() ?><input type="hidden" name="action" value="vider_chat">
      <button class="btn danger" <?= $chat ? '' : 'disabled' ?>>🗑️ Vider le chat</button>
    </form>
  </section>

  <section id="evenements">
    <h2>Événements spéciaux et QR codes</h2>
    <p class="aide">Mettez un événement en avant sur l'écran, avec un QR code vers un document ou une page.</p>
    <?php if ($speciaux): ?>
      <ul class="evs"><?php foreach ($speciaux as $ev): ?>
        <li>⭐ <strong><?= e($ev['titre'] ?? 'Sans titre') ?></strong> <small>du <?= e($ev['debut'] ?? '') ?> au <?= e($ev['fin'] ?? '') ?></small></li>
      <?php endforeach; ?></ul>
    <?php else: ?><p class="aide">Aucun événement en cours ou à venir.</p><?php endif; ?>
    <div class="actions">
      <a class="btn plein" href="../events/">📄 Documents et QR codes</a>
      <a class="btn" href="../evenements_speciaux.php?admin">⭐ Événements spéciaux</a>
    </div>
  </section>
</main>
</body>
</html>
