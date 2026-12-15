<?php
// Génère le hachage du mot de passe de l'administration, à coller dans config.php.
// Usage :  php outils/mot-de-passe.php
// (Docker : docker compose run --rm calendrier php outils/mot-de-passe.php)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function lire_secret(string $invite): string {
    fwrite(STDERR, $invite);
    $tty = function_exists('stream_isatty') && stream_isatty(STDIN);
    if ($tty && DIRECTORY_SEPARATOR === '/') shell_exec('stty -echo');
    $s = rtrim((string)fgets(STDIN), "\r\n");
    if ($tty && DIRECTORY_SEPARATOR === '/') { shell_exec('stty echo'); fwrite(STDERR, "\n"); }
    return $s;
}

$mdp = lire_secret('Mot de passe de l’administration (12 caractères minimum conseillés) : ');
if (mb_strlen($mdp) < 8) { fwrite(STDERR, "Trop court : 8 caractères minimum.\n"); exit(1); }
if (lire_secret('Encore une fois : ') !== $mdp) { fwrite(STDERR, "Les deux saisies ne correspondent pas.\n"); exit(1); }

$hash = password_hash($mdp, PASSWORD_DEFAULT);
fwrite(STDERR, "\nCollez cette ligne dans config.php, à la place de la ligne 'admin_mdp_hash' :\n\n");
echo "    'admin_mdp_hash' => '" . $hash . "',\n";
