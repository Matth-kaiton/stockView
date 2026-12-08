# stockView — gestion de stock

## Prérequis

Docker avec Compose. Rien d'autre : PHP, Composer et la base tournent dans des conteneurs.

## Lancer le projet

```sh
docker compose run --rm --no-deps backend composer install  # disparaît à la tâche 7 (installation automatique au démarrage)
docker compose up --build
```

Aucun `.env` n'est nécessaire : compose a des valeurs de dev par défaut. Pour les surcharger (identifiants Postgres, `UID`/`GID` si votre utilisateur n'est pas 1000), copiez `.env.example` en `.env`. Changer `POSTGRES_*` après la première initialisation de la base exige `docker compose down -v`.

| Service | URL |
|---|---|
| API | http://localhost:8000/api |
| Swagger UI | http://localhost:8000/api (dans un navigateur) |
| Adminer | http://localhost:8081 (serveur `database`) |

Les ports ne sont publiés que sur `127.0.0.1`. PostgreSQL n'est pas publié sur l'hôte et vit sur un réseau Docker interne (`db`) : seuls le backend et Adminer y accèdent.

## Commandes backend

Toujours via le conteneur, depuis la racine du dépôt :

```sh
docker compose run --rm backend php bin/console <commande>   # avec la base
docker compose run --rm --no-deps backend composer <commande>  # sans la base
docker compose run --rm --no-deps backend vendor/bin/phpunit
```

Si la stack tourne déjà, `docker compose exec backend <commande>` fonctionne aussi.
