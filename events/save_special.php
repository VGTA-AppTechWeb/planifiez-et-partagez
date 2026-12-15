<?php
// ══════════════════════════════════════════════════════════════
//  events/save_special.php
//  POST JSON → crée ou met à jour l'événement spécial lié à un doc
//  + enregistre le QR code PNG, dessiné dans le navigateur (assets/qrcode.min.js)
// ══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../_admin.php';
admin_exiger_json(); // admin connecté + jeton CSRF

define('EVENTS_FILE', CAL_DATA . '/evenements_speciaux.json');
define('QR_DIR',      CAL_DATA . '/qr_speciaux');
if (!is_dir(QR_DIR)) mkdir(QR_DIR, 0750, true);

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    echo json_encode(['ok' => false, 'error' => 'Données JSON invalides']);
    exit;
}
$s = fn($v) => is_scalar($v) ? trim((string)$v) : '';

$doc_id   = preg_replace('/[^a-f0-9]/', '', $s($input['doc_id'] ?? ''));
$titre    = mb_substr($s($input['titre'] ?? ''), 0, 200);
$desc     = mb_substr($s($input['description'] ?? ''), 0, 500);
$debut    = cal_date($s($input['debut'] ?? ''));
$fin      = cal_date($s($input['fin'] ?? ''));
$qr_png   = $s($input['qr_png'] ?? '');

if (!$doc_id || !$titre || !$debut || !$fin) {
    echo json_encode(['ok' => false, 'error' => 'Champs manquants ou invalides (doc_id, titre, debut, fin)']);
    exit;
}

// ── QR code : image PNG dessinée par le navigateur (aucun service extérieur) ──
$qr_file     = QR_DIR . '/' . $doc_id . '.png';
$qr_path_rel = '';
if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $qr_png, $m)) {
    $png = base64_decode($m[1], true);
    // Vraie image PNG, taille raisonnable
    if ($png && strlen($png) < 300000 && str_starts_with($png, "\x89PNG\r\n\x1a\n")) file_put_contents($qr_file, $png);
}
if (is_file($qr_file)) $qr_path_rel = cal_lien_fichier('qr_speciaux/' . $doc_id . '.png'); // sinon pas d'image

// ── Créer ou mettre à jour l'événement lié à ce doc ───────────
cal_json_maj(EVENTS_FILE, function (&$evs) use ($doc_id, $titre, $desc, $debut, $fin, $qr_path_rel) {
    foreach ($evs as &$e) {
        if (($e['doc_id'] ?? '') === $doc_id) {
            $e['titre'] = $titre; $e['description'] = $desc; $e['debut'] = $debut; $e['fin'] = $fin;
            if ($qr_path_rel) $e['image'] = $qr_path_rel;
            return;
        }
    }
    unset($e);
    $evs[] = ['id' => 'sp_' . $doc_id, 'doc_id' => $doc_id, 'titre' => $titre, 'description' => $desc,
              'debut' => $debut, 'fin' => $fin, 'image' => $qr_path_rel];
});

echo json_encode(['ok' => true, 'qr_ok' => (bool)$qr_path_rel, 'qr_path' => $qr_path_rel]);
