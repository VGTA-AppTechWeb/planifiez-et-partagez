<?php
// Réglages publics du calendrier (lus par index.html). Le lien .ics et les données privées restent côté serveur.
require __DIR__ . '/_config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$c  = cal_config();
$ok = acces_ok();
$out = ['titre' => $c['titre'], 'protege' => acces_protege(), 'ok' => $ok];
if ($ok) $out += [
    'rafraichissement' => max(1, (int)$c['rafraichissement']),
    'replays_titre'    => $c['replays_titre'],
    'modules'          => $c['modules'],
    'libelles'         => $c['libelles'],
    'prefixes'         => $c['prefixes'],
    'mots_ignores'     => $c['mots_ignores'],
];
echo json_encode($out, JSON_UNESCAPED_UNICODE);
