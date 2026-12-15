<?php
// Réglages d'installation du calendrier.
// Copiez ce fichier en config.php (il n'est jamais publié : voir .gitignore), puis adaptez-le.
// Tout le reste (agenda, émissions, textes, accès de l'écran) se règle dans l'admin : <adresse du calendrier>/admin/
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

return [
    // Dossier des données (créé automatiquement). Par défaut : « calendrier-donnees » à côté du dossier du calendrier.
    // Il doit être HORS de la racine web si possible ; sinon l'outil le protège (.htaccess) et vérifie dans l'admin
    // qu'il n'est pas lisible depuis le web. Exemple : '/home/moncompte/calendrier-donnees'
    'dossier_donnees' => dirname(__DIR__) . '/calendrier-donnees',

    // Fuseau horaire de l'agenda et de l'écran (liste : https://www.php.net/manual/fr/timezones.php)
    'fuseau' => 'Europe/Paris',

    // Mot de passe de l'administration, HACHÉ. Vide = administration fermée.
    // Pour le créer :  php outils/mot-de-passe.php   (puis collez la ligne obtenue ici)
    'admin_mdp_hash' => '',

    // Facultatif, désactivé par défaut : confier l'admin à un portail d'authentification (Authelia, Authentik,
    // oauth2-proxy…) qui transmet le nom de l'utilisateur dans un en-tête, par exemple 'Remote-User'.
    // ⚠️ À n'activer QUE si votre proxy supprime cet en-tête des requêtes entrantes : sinon n'importe qui peut
    // l'envoyer lui-même et entrer. Si 'proxys_de_confiance' est rempli, l'en-tête n'est accepté que de ces adresses.
    'admin_entete' => '',

    // Adresses (ou plages CIDR) des proxys placés devant le calendrier : Docker, Traefik, Caddy, Nginx…
    // Seulement pour eux, l'outil lit l'adresse réelle du visiteur dans X-Forwarded-For (limite d'essais) et le
    // protocole dans X-Forwarded-Proto (cookies « Secure » en HTTPS). Vide = connexion directe, en-têtes ignorés.
    // Exemples : ['127.0.0.1'], ['172.16.0.0/12'] (réseaux Docker), ['10.0.0.0/8', '192.168.0.0/16']
    'proxys_de_confiance' => [],

    // Tâches automatiques (récupération des replays) lancées par l'outil lui-même, au plus une fois par heure,
    // quand un écran est ouvert. Mettez false si vous utilisez un cron (voir le README).
    'taches_auto' => true,

    // User-Agent envoyé aux sites des émissions et à l'agenda. Restez honnête : nom du logiciel, et si possible
    // une adresse de contact, par exemple 'calendrier-ecran/1.0 (+https://www.exemple.org/contact)'.
    'user_agent' => 'calendrier-ecran/1.0 (logiciel libre, AGPL-3.0)',
];
