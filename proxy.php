<?php
// proxy.php
// ?action=ics                 → l'agenda .ics (lien réglé dans l'admin, ou fichier agenda.ics du dossier de données)
// ?action=replays&date=…      → état des replays du jour ; lance ensuite les tâches automatiques si elles sont dues
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_replays.php';
acces_exiger();
header('Cache-Control: no-store, no-cache');

$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : 'ics';
$CFG    = cal_config();

if ($action === 'ics') {
    header('Content-Type: text/calendar; charset=utf-8');
    $url = (string)$CFG['ics_url'];
    if (!preg_match('#^https?://#i', $url)) {
        // Sans lien : un fichier agenda.ics déposé dans le dossier des données (essai, jeu de démo)
        if (is_file(CAL_DATA . '/agenda.ics')) { readfile(CAL_DATA . '/agenda.ics'); exit; }
        http_response_code(502); echo "Aucun lien .ics configuré (page admin)"; exit;
    }
    // Cache d'une minute : plusieurs écrans ne retéléchargent pas l'agenda chacun de leur côté
    $cache = CAL_DATA . '/ics_cache.ics';
    $cle   = md5($url);
    if (is_file($cache) && time() - filemtime($cache) < 60 && is_file($cache . '.url') && file_get_contents($cache . '.url') === $cle) {
        readfile($cache); exit;
    }
    $res = cal_telecharger($url, 25);
    if (!str_contains($res['data'], 'BEGIN:VCALENDAR')) {
        error_log("calendrier : agenda .ics illisible (HTTP {$res['code']}) {$res['err']}");
        http_response_code(502);
        echo "Agenda indisponible (HTTP {$res['code']})";
        exit;
    }
    file_put_contents($cache, $res['data'], LOCK_EX);
    file_put_contents($cache . '.url', $cle);
    echo $res['data'];
    exit;
}

if ($action === 'replays') {
    header('Content-Type: application/json; charset=utf-8');
    $date = cal_date(is_string($_GET['date'] ?? null) ? $_GET['date'] : '') ?: date('Y-m-d');
    cal_repondre_puis_taches(json_encode(cal_etat_replays($date), JSON_UNESCAPED_UNICODE));
    exit;
}

http_response_code(400);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['error' => 'Action inconnue']);
