<?php
// ══════════════════════════════════════════════════════════════
//  doc_save.php — Sauvegarde JSON des documents (admin connecté + jeton CSRF)
// ══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../_admin.php';
admin_exiger_json();

define('DOCS_FILE', CAL_DATA . '/documents.json');

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { echo json_encode(['ok'=>false,'error'=>'Données invalides']); exit; }
$s = fn($v) => is_scalar($v) ? trim((string)$v) : '';

$titre   = mb_substr($s($input['titre'] ?? ''), 0, 200);
$contenu = mb_substr($s($input['contenu'] ?? ''), 0, 50000);
$id      = preg_replace('/[^a-f0-9]/', '', $s($input['id'] ?? ''));

if ($titre === '') { echo json_encode(['ok'=>false,'error'=>'Titre obligatoire']); exit; }

$now = date('d/m/Y H:i');
$res = cal_json_maj(DOCS_FILE, function (&$docs) use (&$id, $titre, $contenu, $now) {
    if ($id) {
        foreach ($docs as &$d) {
            if (($d['id'] ?? '') === $id) {
                $d['titre'] = $titre; $d['contenu'] = $contenu; $d['updated_at'] = $now;
                return true;
            }
        }
        return false;
    }
    $id = bin2hex(random_bytes(8));
    $docs[] = ['id'=>$id,'titre'=>$titre,'contenu'=>$contenu,'created_at'=>$now,'updated_at'=>''];
    return true;
});
if (!$res) { echo json_encode(['ok'=>false,'error'=>'Document introuvable']); exit; }
echo json_encode(['ok'=>true,'id'=>$id]);
