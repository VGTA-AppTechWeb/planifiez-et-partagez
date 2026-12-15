<?php
// Installe le jeu de démonstration (dossier exemple/) dans le dossier des données.
// Usage :  php outils/demo.php [--forcer]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/_config.php';

$ex     = dirname(__DIR__) . '/exemple';
$forcer = in_array('--forcer', $argv, true);
if (!cal_preparer_donnees()) { fwrite(STDERR, "Impossible d'écrire dans " . CAL_DATA . "\n"); exit(1); }
if (is_file(CAL_CONFIG) && !$forcer) {
    fwrite(STDERR, "Une configuration existe déjà dans " . CAL_DATA . ".\nRelancez avec --forcer pour la remplacer par la démo.\n");
    exit(1);
}

// Réglages et agenda
$config = array_merge(cal_defaults(), json_decode((string)file_get_contents("$ex/config.json"), true));
cal_config_save($config);
copy("$ex/agenda.ics", CAL_DATA . '/agenda.ics');

// Flux RSS des émissions, datés d'aujourd'hui : deux disponibles, une sans fichier audio (indisponible)
if (!is_dir(CAL_REPLAYS)) mkdir(CAL_REPLAYS, 0750, true);
$detail = [];
foreach ($config['emissions'] as $i => $em) {
    $date = date(DATE_RSS, strtotime('today 07:00') + $i * 3600);
    $audio = $i === 2 ? '' : '<enclosure url="https://podcasts.example.org/episode-' . $i . '.mp3" length="1000" type="audio/mpeg"/>';
    file_put_contents(cal_fichier_emission($em['nom']), '<?xml version="1.0" encoding="UTF-8"?>'
        . '<rss version="2.0"><channel><title>' . htmlspecialchars($em['nom']) . '</title>'
        . '<item><title>Épisode du jour</title><pubDate>' . $date . '</pubDate>' . $audio . '</item>'
        . '<item><title>Épisode de la veille</title><pubDate>' . date(DATE_RSS, strtotime('yesterday 07:00')) . '</pubDate>'
        . '<enclosure url="https://podcasts.example.org/veille.mp3" length="1000" type="audio/mpeg"/></item>'
        . '</channel></rss>');
    $detail[$em['nom']] = 'ok';
}
file_put_contents(CAL_REPLAYS . '/last_fetch.json', json_encode(['timestamp' => gmdate('Y-m-d\TH:i:s'), 'ok' => count($detail),
    'total' => count($detail), 'detail' => $detail], JSON_UNESCAPED_UNICODE));
cal_json_maj(CAL_TACHES, function (&$t) { $t['derniere'] = time(); $t['origine'] = 'démo'; });

// Chat
$messages = [];
foreach (json_decode((string)file_get_contents("$ex/chat.json"), true) as $m) {
    $ts = time() - 60 * (int)$m['il_y_a_minutes'];
    $messages[] = ['id' => uniqid(), 'ts' => $ts, 'date' => date('d/m/Y', $ts), 'heure' => date('H:i', $ts),
                   'author' => $m['auteur'], 'message' => $m['message']];
    usleep(1000);
}
file_put_contents(CAL_DATA . '/chat_messages.json', json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
file_put_contents(CAL_DATA . '/chat_seen.json', '{}', LOCK_EX);

// Événement spécial avec QR code, pendant une semaine
if (!is_dir(CAL_DATA . '/qr_speciaux')) mkdir(CAL_DATA . '/qr_speciaux', 0750, true);
copy("$ex/qr-portes-ouvertes.png", CAL_DATA . '/qr_speciaux/sp_demo.png');
file_put_contents(CAL_DATA . '/evenements_speciaux.json', json_encode([[
    'id' => 'sp_demo', 'titre' => 'Portes ouvertes du studio', 'description' => 'Samedi de 10 h à 17 h — visites toutes les heures',
    'debut' => date('Y-m-d'), 'fin' => date('Y-m-d', strtotime('+7 days')),
    'image' => cal_lien_fichier('qr_speciaux/sp_demo.png'),
]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);

echo "Démo installée dans " . CAL_DATA . ".\nOuvrez l'écran (index.html), ou l'écran portrait avec ?affichage.\n";
