<?php
// GET            → {protege, ok}
// POST {mdp}     → {ok}  (pose le cookie d'accès si le mot de passe ou le lien automatique est bon)
//                → 429 après 10 erreurs en 15 min depuis la même adresse IP
require __DIR__ . '/_config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string)file_get_contents('php://input'), true);
    $mdp  = is_array($body) && is_string($body['mdp'] ?? null) ? $body['mdp'] : '';
    if (acces_trop_d_essais()) { http_response_code(429); echo json_encode(['ok' => false, 'error' => 'trop_essais']); exit; }
    echo json_encode(['ok' => acces_connexion($mdp)]);
    exit;
}
echo json_encode(['protege' => acces_protege(), 'ok' => acces_ok()]);
