<?php
// sync.php
// GET  ?action=checks&date=YYYY-MM-DD        → checks du jour
// POST {action:checks, date, key, checked}   → maj un check
// POST {action:checks, date, clear:true}     → tout décocher

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache");

require_once __DIR__ . '/_config.php';
acces_exiger();

$CHECKS_FILE = CAL_DATA . '/checks_store.json';

/** Garde seulement les 7 derniers jours (et rien d'autre que des dates). */
function cleanup(array &$data): void {
    $cutoff = date('Y-m-d', strtotime('-7 days'));
    foreach (array_keys($data) as $k) { if (!cal_date((string)$k) || $k < $cutoff) unset($data[$k]); }
}

$method = $_SERVER['REQUEST_METHOD'];
$body   = $method === 'POST' ? (json_decode(file_get_contents('php://input'), true) ?: []) : [];
if (!is_array($body)) $body = [];
$s = fn($v) => is_scalar($v) ? trim((string)$v) : '';
$action = $s($_GET['action'] ?? ($body['action'] ?? 'checks'));

if ($action === 'checks') {
    if ($method === 'GET') {
        $date = cal_date($s($_GET['date'] ?? '')) ?: date('Y-m-d');
        echo json_encode(['ok' => true, 'date' => $date, 'checks' => cal_json_lire($CHECKS_FILE)[$date] ?? (object)[]]);
        exit;
    }
    $date = cal_date($s($body['date'] ?? '')) ?: date('Y-m-d');
    if (!empty($body['clear'])) {
        cal_json_maj($CHECKS_FILE, function (&$store) use ($date) { unset($store[$date]); cleanup($store); });
        echo json_encode(['ok' => true, 'date' => $date, 'checks' => (object)[]]);
        exit;
    }
    $key = mb_substr($s($body['key'] ?? ''), 0, 300);
    if ($key === '') { http_response_code(400); echo json_encode(['error' => 'Clé manquante']); exit; }
    $checked = !empty($body['checked']);
    $jour = cal_json_maj($CHECKS_FILE, function (&$store) use ($date, $key, $checked) {
        cleanup($store);
        $store[$date] = (array)($store[$date] ?? []);
        if ($checked) $store[$date][$key] = true;
        else          unset($store[$date][$key]);
        if (!$store[$date]) unset($store[$date]);
        return $store[$date] ?? [];
    });
    echo json_encode(['ok' => true, 'date' => $date, 'checks' => $jour ?: (object)[]]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Action inconnue']);
