# Jeu de démonstration

Des données fictives pour essayer le calendrier en deux minutes et faire des captures d'écran.

```sh
php outils/demo.php            # remplit le dossier des données (refuse s'il contient déjà une configuration)
php outils/demo.php --forcer   # remplace la configuration existante (le chat et les événements sont remplacés aussi)
```

Avec Docker : `docker compose exec -u www-data calendrier php outils/demo.php`

Ce que la démo installe :

- `agenda.ics` : un agenda dont les rendez-vous se répètent chaque jour (il est donc toujours « aujourd'hui »),
  avec des tâches `todo:`, une tâche `ok:` et un rendez-vous caché par les « mots à ignorer » ;
- `config.json` : titre, trois émissions suivies par flux RSS (adresses fictives en `example.org`) ;
- des flux RSS du jour pour ces émissions (deux disponibles, une indisponible) ;
- quelques messages de chat signés de prénoms fictifs ;
- un événement spécial avec un QR code (`qr-portes-ouvertes.png`, qui pointe vers `https://example.org/`).

Les flux de démonstration sont datés du jour où la commande est lancée : relancez-la (`--forcer`) un autre jour.
Comme les adresses en `example.org` n'existent pas, la récupération automatique les signale en erreur dans
l'admin, mais l'écran garde les flux de démonstration.

Pour quitter la démo : supprimez `config.json`, `agenda.ics`, `chat_messages.json`, `evenements_speciaux.json` et le
dossier `replays/` du dossier des données, ou réglez simplement votre propre lien .ics et vos émissions dans l'admin.
