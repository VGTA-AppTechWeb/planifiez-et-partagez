<?php
// ══════════════════════════════════════════════════════════════
//  doc_upload.php — Upload de fichiers joints
// ══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../_admin.php';

define('UPLOADS_DIR', CAL_DATA . '/uploads');
define('MAX_SIZE',    10 * 1024 * 1024); // 10 Mo
define('ALLOWED_EXT', ['jpg','jpeg','png','gif','webp','pdf']);
define('ALLOWED_MIME', [
    'image/jpeg','image/png','image/gif','image/webp','application/pdf'
]);

admin_exiger_json(); // admin connecté + jeton CSRF

$doc_id = preg_replace('/[^a-f0-9]/', '', is_string($_POST['doc_id'] ?? null) ? $_POST['doc_id'] : '');
$existe = $doc_id !== '' && in_array($doc_id, array_column(cal_json_lire(CAL_DATA . '/documents.json'), 'id'), true);
if (!$existe) { echo json_encode(['ok'=>false,'error'=>'Document introuvable']); exit; }

if (!isset($_FILES['file']['error']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $codes = [1=>'Fichier trop grand (php.ini)',2=>'Fichier trop grand',3=>'Upload partiel',4=>'Aucun fichier'];
    $e = $_FILES['file']['error'] ?? 4;
    $err = $codes[is_int($e) ? $e : 4] ?? 'Erreur upload';
    echo json_encode(['ok'=>false,'error'=>$err]); exit;
}

$file = $_FILES['file'];

// Taille
if ($file['size'] > MAX_SIZE) {
    echo json_encode(['ok'=>false,'error'=>'Fichier trop lourd (max 10 Mo)']); exit;
}

// Extension
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ALLOWED_EXT)) {
    echo json_encode(['ok'=>false,'error'=>'Extension non autorisée ('.$ext.')']); exit;
}

// MIME réel (via finfo)
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);
if (!in_array($mime, ALLOWED_MIME)) {
    echo json_encode(['ok'=>false,'error'=>'Type de fichier non autorisé']); exit;
}

// Dossier de destination
$dest_dir = UPLOADS_DIR . '/' . $doc_id;
if (!is_dir($dest_dir)) mkdir($dest_dir, 0750, true);

// Nom sécurisé : on garde le nom original mais on nettoie
$safe_name = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $file['name']);
$safe_name = preg_replace('/_+/', '_', $safe_name);

// Éviter les collisions
$dest = $dest_dir . '/' . $safe_name;
if (file_exists($dest)) {
    $base = pathinfo($safe_name, PATHINFO_FILENAME);
    $safe_name = $base . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dest = $dest_dir . '/' . $safe_name;
}

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    echo json_encode(['ok'=>false,'error'=>'Échec de la sauvegarde']); exit;
}

echo json_encode(['ok'=>true,'name'=>$safe_name]);

