# Planifiez & Partagez

**L'agenda d'équipe affiché sur un écran ou une télé.** L'outil lit votre agenda en ligne (Google Agenda, Outlook,
Nextcloud… par un lien `.ics`) et montre le planning du jour, les tâches, un chat local et des événements avec QR code.
Logiciel libre en PHP, sans base de données ni service tiers, pensé aussi pour un Raspberry Pi et un écran vertical.

### 📖 [Documentation complète : https://apptech.fr/outils/planifiez-et-partagez/documentation](https://apptech.fr/outils/planifiez-et-partagez/documentation)

| Écran vertical | Ordinateur | Administration |
| --- | --- | --- |
| ![Planning du jour sur un écran vertical](docs/captures/ecran-portrait.png) | ![Planning du jour sur un ordinateur](docs/captures/ecran-ordinateur.png) | ![Page d'administration](docs/captures/admin.png) |

*Données fictives, issues du jeu de démonstration.*

## Essayer sans rien installer

Une version en ligne gratuite réunit jusqu'à 5 agendas, sans le chat ni les événements avec QR code :
**https://app.apptech.fr/planifiez-et-partagez/**

## Installation rapide

Avec Docker :

```sh
git clone https://github.com/VGTA-AppTechWeb/planifiez-et-partagez.git
cd planifiez-et-partagez
cp config.exemple.php config.php
docker compose run --rm calendrier php outils/mot-de-passe.php   # collez la ligne obtenue dans config.php
docker compose up -d --build                                     # → http://localhost:8080/admin/
```

Sans Docker : PHP 8.1 ou plus (extensions `curl`, `mbstring`, `fileinfo`). Copiez le dossier sur votre hébergement, créez
`config.php` de la même façon, puis ouvrez `/admin/`.

⚠️ **Avec Nginx**, ajoutez les règles de protection données dans la documentation : le fichier `.htaccess` ne sert qu'à Apache.

Nginx, HTTPS, Raspberry Pi, mise à jour et sauvegarde :
[Installation](https://apptech.fr/outils/planifiez-et-partagez/documentation/installation).

## Licence

AGPL-3.0 (voir [LICENSE](LICENSE) et [NOTICE](NOTICE)). Si vous proposez une version modifiée en ligne, publiez-en le code.

## Soutenir le projet

L'outil est gratuit. S'il vous aide, vous pouvez soutenir son développement sur **[Ko-fi](https://ko-fi.com/vgta1)** ☕

---

<sub>Projet publié par [AppTech](https://apptech.fr).</sub>
