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
- `config.json` : titre et mots à ignorer ;
- quelques messages de chat signés de prénoms fictifs ;
- un événement spécial avec un QR code (`qr-portes-ouvertes.png`, qui pointe vers `https://example.org/`).

Pour quitter la démo : supprimez `config.json`, `agenda.ics`, `chat_messages.json` et `evenements_speciaux.json` du
dossier des données, ou réglez simplement votre propre lien .ics dans l'admin.
