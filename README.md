# Calendrier écran

**⬇️ [Télécharger la dernière version](https://github.com/VGTA-AppTechWeb/calendrier-ecran/releases/latest)** (fichier `.zip` prêt à installer)

Un écran d'équipe qui affiche **les rendez-vous du jour** d'un agenda partagé (lien `.ics` : Outlook, Google Agenda,
Nextcloud…), avec les **tâches à faire**, l'état des **replays / podcasts** du jour, un **chat local** et des
**événements mis en avant avec un QR code**. Pensé pour un écran vertical piloté par un Raspberry Pi, il marche
aussi sur ordinateur et sur téléphone.

Logiciel libre sous licence **AGPL-3.0** (voir [LICENSE](LICENSE)). En PHP, sans base de données, sans service
tiers ni CDN : tout est dans ce dépôt.

| Écran vertical (`?affichage`) | Ordinateur | Téléphone |
| --- | --- | --- |
| ![Écran vertical](docs/captures/ecran-portrait.png) | ![Écran sur ordinateur](docs/captures/ecran-ordinateur.png) | ![Écran sur téléphone](docs/captures/ecran-mobile.png) |

| Administration | Administration sur téléphone |
| --- | --- |
| ![Administration, section replays](docs/captures/admin-replays.png) | ![Administration sur téléphone](docs/captures/admin-mobile.png) |

*Captures faites avec le jeu de démonstration (données fictives).*

## Sommaire

- [Ce que fait l'outil](#ce-que-fait-loutil)
- [Prérequis](#prérequis)
- [Installation](#installation) : [hébergement PHP](#a-hébergement-php-classique) ou [Docker](#b-docker-compose)
- [Premier lancement](#premier-lancement)
- [Utilisation au quotidien](#utilisation-au-quotidien)
- [Replays et podcasts](#replays-et-podcasts)
- [Raspberry Pi](#raspberry-pi)
- [Mise à jour](#mise-à-jour) · [Sauvegarde](#sauvegarde) · [Sécurité](#sécurité) · [FAQ](#faq)

## Ce que fait l'outil

- **Agenda du jour** : lu depuis un lien `.ics` (événements récurrents, journées entières, heures UTC). Il se
  recharge toutes les 2 minutes (réglable) et reste affiché hors connexion grâce à un cache.
- **Tâches** : un rendez-vous dont le titre commence par `todo:` va dans « À faire », par `ok:` dans « Faits ».
  Un titre qui commence par `!` fait apparaître une alerte en haut de l'écran quand il est ajouté.
- **Cases à cocher** synchronisées entre tous les écrans (un rendez-vous fait est barré partout).
- **Replays / podcasts** : pour chaque émission suivie, l'écran indique si l'épisode du jour est en ligne.
- **Chat d'équipe** : messages courts, visibles sur tous les écrans, sans compte.
- **Événements spéciaux** : un bandeau avec un QR code (document public, programme, page web).
- **Écran vertical** (`?affichage`, 1080 × 1920) : tout tient sur une hauteur, sans défilement ni animation lourde.
- **Administration** protégée par mot de passe : agenda, accès de l'écran, rubriques, émissions, textes, chat,
  documents et QR codes.

Tous les textes propres à une équipe (titres des rubriques, mots-clés, rendez-vous à cacher) se règlent dans
l'administration. L'interface est en français.

## Prérequis

- **PHP 8.1 ou plus** avec les extensions `curl`, `mbstring`, `iconv`, `fileinfo` et `simplexml` (présentes chez
  la plupart des hébergeurs), et un dossier où PHP peut écrire.
- Un serveur web : Apache, Nginx + PHP-FPM, Caddy… **ou** Docker avec `docker compose`.
- Un agenda accessible par un lien `.ics` (voir la [FAQ](#faq) pour Outlook, Google et Nextcloud).
- **HTTPS conseillé** dès que l'écran est joignable depuis Internet (mots de passe et cookies passent par là).

## Installation

### A. Hébergement PHP classique

1. **Copiez le dossier** du calendrier sur votre hébergement, par exemple `calendrier-ecran/`
   (fichier `.zip` de la [dernière version](https://github.com/VGTA-AppTechWeb/calendrier-ecran/releases/latest), ou `git clone`).

   Le plus sûr est que l'adresse du calendrier pointe **directement** sur ce dossier (un sous-domaine comme
   `ecran.votre-site.fr` dont la racine est `calendrier-ecran/`) : le dossier des données, créé **à côté**, est
   alors hors de la racine web. S'il est installé dans un sous-dossier de votre site, réglez `dossier_donnees`
   (étape 2) vers un dossier hors de la racine web, par exemple `/home/moncompte/calendrier-donnees`.

2. **Créez le fichier de réglages** :

   ```sh
   cd calendrier-ecran
   cp config.exemple.php config.php
   ```

   Ouvrez `config.php` : chaque réglage est expliqué (dossier des données, fuseau horaire, proxys de confiance…).

3. **Choisissez le mot de passe de l'administration** :

   ```sh
   php outils/mot-de-passe.php
   ```

   La commande demande le mot de passe deux fois et affiche une ligne `'admin_mdp_hash' => '$2y$…',` à coller
   dans `config.php`. Le mot de passe n'est jamais enregistré en clair.
   Sans accès en ligne de commande : sur votre ordinateur, `php -r "echo password_hash('votre mot de passe', PASSWORD_DEFAULT);"`
   donne le même résultat.

4. **Ouvrez** `https://votre-adresse/admin/` et suivez le [premier lancement](#premier-lancement).

Avec **Nginx**, ajoutez les règles de la section [Sécurité](#nginx). Avec Apache, le fichier `.htaccess` fourni
suffit (il faut `AllowOverride All` ou au moins `AuthConfig FileInfo Options`).

### B. Docker compose

L'image s'appuie sur `php:8.3-apache`. Les données sont dans un volume Docker, hors de la racine web.

```sh
git clone <adresse de ce dépôt> calendrier-ecran
cd calendrier-ecran
cp config.exemple.php config.php
docker compose run --rm calendrier php outils/mot-de-passe.php   # puis collez la ligne dans config.php
docker compose up -d --build
```

Le calendrier répond sur `http://localhost:8080/` (port réglable dans `docker-compose.yml`).
Après chaque modification de `config.php` : `docker compose up -d --build`.

**HTTPS** : placez le conteneur derrière votre proxy habituel. Exemple avec Caddy (certificat automatique) :

```
ecran.votre-site.fr {
    reverse_proxy localhost:8080
}
```

Derrière un proxy (Caddy, Traefik, Nginx Proxy Manager…), indiquez-le dans `config.php` pour que la limite
d'essais voie l'adresse réelle des visiteurs et que les cookies soient marqués `Secure` :

```php
'proxys_de_confiance' => ['172.16.0.0/12'],   // réseaux Docker ; ou l'adresse IP de votre proxy
```

## Premier lancement

1. Ouvrez `/admin/` et connectez-vous. Tant qu'aucun mot de passe n'est réglé, l'administration reste **fermée**
   et explique quoi faire :

   ![Administration fermée](docs/captures/admin-fermee.png)

2. **Réglages** : collez le lien `.ics` de votre agenda, donnez un titre à la page.
3. **Accès de l'écran** : choisissez un mot de passe pour l'écran (sinon toute personne qui connaît l'adresse le
   voit), et créez le **lien automatique** pour le Raspberry Pi (il connecte l'écran sans taper le mot de passe).
4. **Affichage** : choisissez les rubriques (replays, chat, événements spéciaux).
5. **Replays** et **Textes** : voir plus bas.
6. Ouvrez l'écran : `https://votre-adresse/` (ordinateur, téléphone) ou `https://votre-adresse/?affichage`
   (écran vertical).

L'admin affiche aussi des pastilles de contrôle : données hors de la racine web (ou protégées), fuseau horaire,
connexion HTTPS.

### Essayer avec le jeu de démonstration

```sh
php outils/demo.php                                       # hébergement PHP
docker compose exec -u www-data calendrier php outils/demo.php   # Docker
```

La démo installe un agenda fictif qui se répète chaque jour, trois podcasts, quelques messages et un événement
avec QR code (détails dans [exemple/README.md](exemple/README.md)). Elle refuse de remplacer une configuration
existante sans `--forcer`.

## Utilisation au quotidien

**Conventions de l'agenda** (mots-clés réglables dans *Admin › Textes*) :

| Titre du rendez-vous | Effet sur l'écran |
| --- | --- |
| `todo: Appeler l'imprimeur` | rubrique « À faire » |
| `ok: Envoyer le programme` | rubrique « Faits » (barré) |
| `! Réunion déplacée à 15 h` | alerte en haut de l'écran quand le rendez-vous apparaît |
| rendez-vous sur la journée entière | en tête de liste |
| titre contenant un « mot à ignorer » | caché (ex. `congés`) |

**Événements spéciaux et documents** (*Admin › Événements*) : écrivez un document (texte + pièces jointes
images ou PDF), cochez « afficher sur le calendrier » avec des dates : l'écran montre un bandeau avec un QR code
qui ouvre le document. Le QR code est dessiné dans votre navigateur, rien n'est envoyé à un service extérieur.
Les documents publiés sont lisibles par toute personne qui a leur lien (identifiant aléatoire).

**Chat** : chacun écrit son prénom une fois (retenu par le navigateur). Les 100 derniers messages sont gardés ;
l'admin peut vider le chat.

## Replays et podcasts

Dans *Admin › Replays*, ajoutez chaque émission : un nom, une adresse, un **type de source** et les jours où elle
passe. Les jours concernés, l'écran indique si l'épisode du jour est disponible.

| Type | Adresse à donner | Règle |
| --- | --- | --- |
| **Flux RSS / podcast** (conseillé) | le flux RSS ou Atom du podcast | un épisode publié aujourd'hui avec un fichier audio joint = disponible |
| **Page ici.fr** (exemple) | la page de l'émission sur ici.fr | l'épisode du jour a un bouton de lecture actif |

Si une adresse est lue mais qu'aucun épisode n'y est reconnu, l'admin affiche « ⚠ format » : le site a changé ou
le type ne convient pas.

**Ajouter un type de source** pour un autre site : copiez `sources/ici.php` en `sources/monsite.php`, renommez la
fonction (`source_monsite_episodes`) qui renvoie la liste des épisodes (`date`, `ecoutable`), puis ajoutez
`'monsite' => 'Mon site'` dans `CAL_SOURCES` (`_config.php`).

**Quand les pages sont-elles lues ?** Sans rien installer, l'outil lance lui-même la récupération **au plus une
fois par heure**, après avoir répondu à un écran ouvert (il ne ralentit jamais l'affichage). Le bouton
« Récupérer maintenant » de l'admin la lance tout de suite. Pour un suivi plus fréquent, utilisez un **cron**
(facultatif) et mettez `'taches_auto' => false` dans `config.php` :

```
*/15 * * * * php /chemin/vers/calendrier-ecran/_replays.php
```

Avec Docker, décommentez le service `replays` de `docker-compose.yml`.

Les requêtes envoyées aux sites portent un **User-Agent honnête** (`calendrier-ecran/1.0 …`), réglable dans
`config.php` : ajoutez-y une adresse de contact si vous suivez beaucoup d'émissions. Respectez les conditions
d'utilisation des sites que vous interrogez.

## Raspberry Pi

Le dossier [`pi/`](pi/) contient deux scripts : `ecran.sh` lance le navigateur en plein écran et le surveille
(relance s'il s'arrête, rechargement si la page est figée ou une fois par jour, attente si le serveur ne répond
pas) ; `recharger.sh` recharge la page.

```sh
sudo apt install xdotool curl
git clone <adresse de ce dépôt> ~/calendrier-ecran        # ou copiez seulement le dossier pi/
cp ~/calendrier-ecran/pi/calendrier-ecran.conf.exemple ~/calendrier-ecran.conf
nano ~/calendrier-ecran.conf      # URL = le lien automatique créé dans l'admin, NAVIGATEUR = chromium ou midori
crontab -e                        # ajoutez :  @reboot sleep 30 && $HOME/calendrier-ecran/pi/ecran.sh
```

Le lien automatique ressemble à `https://votre-adresse/?affichage&ecran=…` : il connecte l'écran sans mot de
passe puis disparaît de la barre d'adresse. Régénérez-le dans l'admin s'il a fuité, l'ancien ne marchera plus.

Conseils : écran en mode portrait (`display_rotate` ou l'outil d'écran de Raspberry Pi OS), mise en veille
désactivée. La page se recharge seule toutes les 2 heures, **seulement si le serveur répond**, pour ne jamais
rester bloquée sur une page d'erreur.

## Mise à jour

1. Notez les nouveautés de la version (page des versions du dépôt).
2. Remplacez **tous les fichiers** du calendrier par ceux de la nouvelle version, **sauf `config.php`**
   (ou `git pull`). Le dossier des données n'est pas touché.
3. Comparez `config.exemple.php` avec votre `config.php` : ajoutez les nouveaux réglages s'il y en a.
4. Docker : `git pull && docker compose up -d --build`.

## Sauvegarde

Tout est dans **le dossier des données** (par défaut `calendrier-donnees/` à côté du calendrier ; avec Docker,
le volume `donnees`) et dans **`config.php`**. Copiez-les régulièrement.

```sh
# Docker : archive du volume dans le dossier courant
docker run --rm -v calendrier-ecran_donnees:/d -v "$PWD":/sauve alpine tar czf /sauve/calendrier-donnees.tgz -C /d .
```

(Le nom du volume dépend du nom du dossier : `docker volume ls` le donne.)
Pour restaurer, remettez les fichiers à leur place avec les mêmes droits (propriétaire `www-data` sous Docker).

## Sécurité

- **Administration** : mot de passe haché (bcrypt/argon2 selon PHP), session PHP (cookie `HttpOnly`,
  `SameSite=Strict`, `Secure` en HTTPS, identifiant renouvelé à la connexion, expiration après 12 h
  d'inactivité), jeton CSRF sur chaque action, **10 erreurs en 15 minutes par adresse IP, puis refus**.
  Sans mot de passe réglé, l'administration reste fermée. Aucun en-tête n'est cru par défaut.
- **Écran** : mot de passe et lien automatique hachés ; cookie signé valable un an, invalidé dès que le mot de
  passe ou le lien change ; même limite d'essais.
- **Données** : par défaut hors de la racine web. Si elles sont placées dedans, l'outil y écrit un `.htaccess`
  (refus total) et un `index.html` vide, et **l'admin vérifie par une vraie requête HTTP** qu'elles ne sont pas
  lisibles (alerte rouge sinon). Les QR codes et pièces jointes sont servis par `fichier.php`, qui n'ouvre que
  ces deux dossiers et une liste fermée de types de fichiers.
- **HTTPS** : conseillé dès que l'écran sort de votre réseau local (Let's Encrypt via votre hébergeur, Caddy,
  Traefik…). L'admin signale une connexion non chiffrée.
- **Proxys de confiance** : `X-Forwarded-For` et `X-Forwarded-Proto` ne sont lus que pour les adresses listées
  dans `proxys_de_confiance`. Sans cela, derrière Docker ou Traefik, tous les visiteurs auraient la même
  adresse et 10 erreurs bloqueraient tout le monde.

### Mode SSO (facultatif, désactivé par défaut)

Si l'admin est déjà derrière un portail d'authentification (Authelia, Authentik, oauth2-proxy…), vous pouvez
lui confier la connexion :

```php
'admin_entete'        => 'Remote-User',      // en-tête transmis par le portail
'proxys_de_confiance' => ['172.16.0.0/12'],  // l'en-tête n'est accepté que s'il vient de ces adresses
```

⚠️ N'activez ce mode **que si votre proxy supprime cet en-tête des requêtes entrantes** : sinon n'importe qui
peut l'envoyer lui-même et entrer. Le mot de passe d'admin peut rester réglé en secours.

### Nginx

Apache lit le `.htaccess` fourni. Avec Nginx, ajoutez dans le bloc `server` (adaptez `/calendrier/` au chemin
de votre installation, ou retirez-le si le calendrier est à la racine) :

```nginx
# Fichiers et dossiers internes du calendrier : jamais servis
location ~ ^/calendrier/(config\.php|config\.exemple\.php|_[^/]*\.php|outils/|sources/|exemple/|pi/|docs/|calendrier-donnees/|donnees/) {
    deny all;
}
location ~ ^/calendrier/.*\.(md|json|log|sh|lock|key|conf)$ {
    deny all;
}
# Si le dossier des données est dans la racine web (déconseillé)
location ^~ /calendrier-donnees/ {
    deny all;
}
```

Vérifiez ensuite dans l'admin que la pastille « Données » est verte.

## FAQ

**Où trouver le lien `.ics` de mon agenda ?**
- *Outlook / Microsoft 365* : Paramètres › Calendrier › Calendriers partagés › Publier un calendrier, choisir
  « Peut afficher tous les détails », puis copier le lien ICS.
- *Google Agenda* : Paramètres de l'agenda › Intégrer l'agenda › « Adresse secrète au format iCal ».
- *Nextcloud* : Agenda › ⋯ à côté de l'agenda › Partager › Lien public › Copier le lien d'abonnement.

Ce lien donne accès à tout l'agenda : gardez-le secret (il reste côté serveur, l'écran ne le voit jamais).

**Les heures sont décalées.** Réglez `fuseau` dans `config.php` (et `TZ` dans `docker-compose.yml`). Les heures
`.ics` en UTC (finissant par `Z`) sont converties ; les autres fuseaux nommés (`TZID`) sont lus comme heure locale.

**L'écran redemande le mot de passe sans arrêt.** Le cookie n'est pas gardé : en HTTP simple, vérifiez que vous
n'avez pas forcé HTTPS ailleurs ; derrière un proxy HTTPS, remplissez `proxys_de_confiance`. Un navigateur en
navigation privée oublie aussi le cookie : utilisez le lien automatique.

**« Trop d'essais »** : 10 erreurs en 15 minutes depuis la même adresse. Attendez 15 minutes. Derrière un proxy,
réglez `proxys_de_confiance`, sinon tout le monde partage l'adresse du proxy.

**Les replays restent « ? INCONNU ».** Aucun épisode n'est daté d'aujourd'hui dans le flux ou la page. « ⚠
FORMAT » : la page est lue mais rien n'y est reconnu (mauvais type de source, ou le site a changé).
« ⚠ MANQUANT » : la page n'a pas encore été récupérée (bouton « Récupérer maintenant »).

**Puis-je installer plusieurs calendriers sur le même serveur ?** Oui : un dossier par calendrier, chacun avec
son `config.php` et son propre `dossier_donnees`. Les cookies ne se mélangent pas.

**Et sans Raspberry Pi ?** N'importe quel navigateur en plein écran fait l'affaire (mini-PC, télévision
connectée, vieille tablette) : ouvrez le lien automatique.

## Licence

Calendrier écran est un logiciel libre distribué sous licence **GNU Affero General Public License v3.0**
([LICENSE](LICENSE)) : vous pouvez l'utiliser, le modifier et le redistribuer ; si vous proposez une version
modifiée en ligne à d'autres personnes, vous devez publier vos modifications sous la même licence.
Les éléments tiers inclus (bibliothèque QR code sous licence MIT) sont listés dans [NOTICE](NOTICE).

## Soutenir le projet

Cet outil vous est utile ? Vous pouvez soutenir son développement sur [Ko-fi](https://ko-fi.com/vgta1).

---

<sub>Projet publié par [AppTech](https://apptech.fr).</sub>
