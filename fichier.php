<?php
// Sert les fichiers publics du dossier de données : QR codes des événements et pièces jointes des documents.
// fichier.php?f=qr_speciaux/xxx.png  ou  ?f=uploads/<document>/<fichier>
// Les liens sont secrets (identifiants aléatoires) et ouverts par QR code : pas de mot de passe ici, comme events/view.php.
require __DIR__ . '/_config.php';

const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
               'webp' => 'image/webp', 'pdf' => 'application/pdf'];

$f   = cal_fichier_public(is_string($_GET['f'] ?? null) ? $_GET['f'] : '');
$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
if ($f === '' || !isset(TYPES[$ext])) { http_response_code(404); exit('Fichier introuvable'); }

header('Content-Type: ' . TYPES[$ext]);
header('Content-Length: ' . filesize($f));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($f)) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
readfile($f);
