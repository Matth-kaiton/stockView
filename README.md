# stockView — gestion de stock

## Présentation

Application de gestion de stock : produits rangés par catégorie, stock modifié uniquement par des mouvements (entrée, sortie, ajustement d'inventaire) avec leur historique, alertes de rupture et de stock bas. Deux rôles : un utilisateur qui consulte et saisit des entrées et sorties, un admin qui gère en plus le catalogue et les ajustements.

Le projet est un **environnement de développement local** entièrement dockerisé : une API Symfony/API Platform sécurisée par JWT, un front React et une base PostgreSQL, lancés par une seule commande.

## Stack

| Élément | Choix |
|---|---|
| Base | PostgreSQL 18 (`postgres:18-alpine`), Adminer (`adminer:6.3.1`) |
| Backend | PHP 8.5 sur FrankenPHP (`dunglas/frankenphp:1-php8.5`, Caddy et PHP dans un seul process), Symfony 8.2, API Platform 5, Doctrine ORM 3, LexikJWTAuthenticationBundle, NelmioCorsBundle, PHPUnit 13 |
| Frontend | Node 24 (`node:24-alpine`), Vite, React 19, TypeScript strict, react-router, TanStack Query, `fetch` natif, oxlint |
| Format d'API | JSON-LD (Hydra) |

Choix principaux :

- **Mode dev partout** : le code est monté dans les conteneurs. FrankenPHP tourne en mode classique (sans worker) avec `APP_ENV=dev`, donc une modification PHP est prise en compte à la requête suivante ; Vite recharge le front à chaud (HMR).
- **Fichiers à votre nom** : les conteneurs `backend` et `frontend` tournent avec l'uid/gid de l'hôte (1000 par défaut), donc `vendor/`, `node_modules/`, `var/`, les clés JWT et les fichiers générés n'appartiennent jamais à root.
- **Démarrage automatique** : le backend attend que la base soit prête, installe les dépendances, génère les clés JWT, applique les migrations et charge les données de démo si besoin. Le front lance `npm ci` puis Vite.
- **Base isolée** : PostgreSQL n'est pas publié sur l'hôte et vit sur un réseau Docker interne que seuls le backend et Adminer rejoignent.
- **Stock cohérent** : un mouvement et la mise à jour du stock sont enregistrés dans la même transaction.

## Prérequis

Docker avec Compose v2 (`docker compose`). Rien d'autre : ni PHP, ni Composer, ni Node sur la machine.

## Installation

```sh
git clone https://github.com/Matth-kaiton/stockView.git
cd stockView
docker compose up --build
```

Le premier démarrage prend quelques minutes : le backend installe les dépendances Composer, génère les clés JWT (`backend/config/jwt/*.pem`, non versionnées), crée le schéma et charge les données de démo (2 comptes, 4 catégories, 30 produits avec leurs mouvements) ; le front installe ses dépendances. Les démarrages suivants conservent les données : les fixtures ne sont chargées que si `APP_ENV` vaut `dev` **et** que la base ne contient aucun utilisateur.

Les dépendances sont resynchronisées à chaque `docker compose up` (`composer install`, `npm ci`) : rien à lancer après un `git pull`.

## Configuration (optionnelle)

Aucun `.env` n'est nécessaire : compose a des valeurs de dev par défaut (`POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` à `stock`, `UID`/`GID` à `1000`). Pour les changer, copiez `.env.example` en `.env` et décommentez les lignes voulues. Renseignez `UID`/`GID` (`id -u`, `id -g`) si votre utilisateur n'est pas 1000.

Changer `POSTGRES_*` après la première initialisation de la base exige `docker compose down -v`, qui **supprime les données**.

L'URL de l'API utilisée par le front est dans `frontend/.env` (`VITE_API_URL`).

## URLs

| Service | URL |
|---|---|
| Front | http://localhost:5173 |
| API | http://localhost:8000/api |
| Swagger UI | http://localhost:8000/api (dans un navigateur) |
| Adminer | http://localhost:8081 — système PostgreSQL, serveur `database`, identifiants `POSTGRES_*` (par défaut `stock`/`stock`, base `stock`) |

Les ports ne sont publiés que sur `127.0.0.1`.

## Identifiants de test et droits

Comptes créés par les fixtures (les seuls de l'application) :

| Email | Mot de passe | Rôle |
|---|---|---|
| `admin@test.fr` | `admin` | `ROLE_ADMIN` |
| `user@test.fr` | `user` | `ROLE_USER` |

- **ROLE_USER** : lecture des catégories, produits et mouvements ; création de mouvements `IN` et `OUT`.
- **ROLE_ADMIN** (hérite de ROLE_USER) : en plus, ajustements (`ADJUSTMENT`), création, modification et suppression de produits, création et renommage de catégories, lecture des utilisateurs.

Les droits sont appliqués par l'API ; le front ne fait que masquer ce qui n'est pas autorisé.

## Authentification

L'API est protégée par JWT. Seules la documentation (`/api`, `/api/docs*`) et la connexion sont publiques ; sans token, les autres routes `/api/*` répondent `401`.

```sh
curl -X POST http://localhost:8000/api/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@test.fr","password":"admin"}'
# → {"token":"..."}
```

Le token (valable 1 h) s'envoie dans l'en-tête `Authorization: Bearer <token>`. Dans Swagger UI, bouton **Authorize** : collez le token seul, Swagger ajoute lui-même le préfixe `Bearer`.

Après 5 tentatives de connexion ratées en une minute pour un même email depuis une même IP (25 par IP tous emails confondus), `/api/login` répond `401` avec `"Too many failed login attempts, please try again in 1 minute."`, même avec le bon mot de passe ; en dev, `docker compose exec backend php bin/console cache:pool:clear cache.rate_limiter` lève le blocage.

## API

Format JSON-LD : une collection renvoie ses éléments dans `member` et leur nombre dans `totalItems` (30 éléments par page, paramètre `page`).

| Ressource | Lecture (ROLE_USER) | Écriture |
|---|---|---|
| `/api/categories` | `GET` liste et détail | `POST`, `PATCH` : admin. Pas de suppression |
| `/api/products` | `GET` liste et détail | `POST`, `PATCH`, `DELETE` : admin |
| `/api/stock_movements` | `GET` liste et détail | `POST` : `IN`/`OUT` pour tout utilisateur connecté, `ADJUSTMENT` admin uniquement. Ni modification ni suppression (`405`) |
| `/api/products/{id}/stock_movements` | `GET` : historique d'un produit, du plus récent au plus ancien | — |
| `/api/users` | `GET` liste et détail : admin uniquement | — |

- Une opération réservée à l'admin répond `403` à un simple utilisateur.
- Modification en `PATCH` avec `Content-Type: application/merge-patch+json` ; création en `POST` avec `application/ld+json`.
- La liste des produits se filtre sur l'archivage : `GET /api/products?archived=false` (ou `true`). Sans paramètre, elle renvoie tous les produits.
- Mouvement : `POST /api/stock_movements` avec `product` (IRI, ex. `/api/products/1`), `type`, `quantity`, `reason`. Le serveur renseigne `user` (l'appelant) et `delta` (variation réelle du stock) ; les valeurs envoyées pour ces champs sont ignorées.
- Le prix est une chaîne décimale à deux chiffres après la virgule au plus (`"12.50"`).
- Un identifiant d'URL non numérique ou de plus de 9 chiffres (`/api/products/63abc`) répond `404`.

## Règles métier

- **Stock en lecture seule** : `quantity` d'un produit ne change que par un mouvement ; une valeur envoyée à la création ou en `PATCH` est ignorée.
- **Types de mouvement** :
  - `IN` ajoute `quantity` (delta `+quantity`) ;
  - `OUT` retire `quantity` (delta `-quantity`) ; un stock qui deviendrait négatif est refusé (`422`, « Stock insuffisant ») ;
  - `ADJUSTMENT` fixe le stock à `quantity` (stock réel constaté, 0 accepté) : delta = cible − stock avant. Réservé à l'admin (`403` sinon), motif (`reason`) obligatoire.
- `quantity` doit être > 0 pour `IN`/`OUT`, ≥ 0 pour `ADJUSTMENT` (`422` sinon). Quantité, seuil d'alerte et stock résultant sont bornés à 2147483647 (`422` au-delà).
- La validation passe avant le contrôle de rôle : un ajustement invalide répond `422`, même à un non-admin.
- **Mouvements non modifiables** : ni modification ni suppression.
- **Suppression** : un produit qui a des mouvements ne peut pas être supprimé (`409`) ; on l'archive à la place. Un produit sans mouvement reste supprimable.
- **Archivage** : l'admin archive et désarchive (`PATCH` `{"archived": false}`). Un produit archivé reste visible et modifiable, mais refuse les mouvements (`422`).
- **Catégories** : nom unique, stocké en minuscules et sans espaces autour (`" Informatique "` devient `"informatique"`, un doublon répond `422` « Cette catégorie existe déjà. ») ; pas de suppression.
- **Alertes** : stock à 0 en rouge (rupture), stock sous le seuil d'alerte en orange.

## Utiliser le front

Ouvrir http://localhost:5173 et se connecter avec un compte de test. Sans token, toute page renvoie vers `/login`. Le bouton « Déconnexion », en haut de chaque page, efface le token et ramène au login.

- `/products` : liste des produits (SKU, nom, catégorie, quantité) avec les couleurs d'alerte. Les archivés sont masqués ; la case « Afficher les archivés » les montre.
- `/products/{id}` : détail du produit, historique des 30 derniers mouvements (date, type et variation, motif, utilisateur) et formulaire de mouvement : entrée ou sortie pour tous, ajustement (quantité réelle, motif obligatoire) pour l'admin. Masqué pour un produit archivé.
- L'admin voit en plus les liens « Nouveau produit », « Catégories » et « Modifier ».
- Pages admin (un user est renvoyé vers `/products`) : `/products/new` et `/products/{id}/edit` (formulaire produit, sans quantité ; décocher « Archivé » désarchive), `/categories` (liste, ajout, renommage).

## Commandes de dev

Toujours via les conteneurs, depuis la racine du dépôt.

```sh
# backend
docker compose run --rm backend php bin/console <commande>      # avec la base
docker compose run --rm --no-deps backend composer <commande>   # sans la base
docker compose run --rm backend php bin/console doctrine:fixtures:load -n  # recharge les données de démo : VIDE d'abord toutes les tables

# frontend
docker compose run --rm --no-deps frontend npm <commande>       # ex. npm install <paquet>
docker compose run --rm --no-deps frontend npm run build   # après un premier `docker compose up` (qui installe node_modules)
docker compose run --rm --no-deps frontend npm run lint

# SQL
docker compose exec database sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'

# repartir de zéro (supprime la base)
docker compose down -v
docker compose up --build
```

Si la stack tourne déjà, `docker compose exec backend <commande>` et `docker compose exec frontend <commande>` fonctionnent aussi. `docker compose run --rm backend <commande>` ne lance ni migrations ni fixtures : seul le démarrage du serveur le fait.

## Tests

```sh
docker compose run --rm --no-deps backend vendor/bin/phpunit
```

Tests unitaires du backend (entités, validation, processors). Le front n'a pas de tests automatisés (choix du projet) : il est vérifié par `npm run build` (typage TypeScript) et `npm run lint`.

## Limites connues

- **Mode dev uniquement** : pas d'image ni de configuration de production (voir « Passage en production »).
- Dépôt cloné sous `/mnt/c` (WSL) : le HMR ne voit pas les modifications ; ajouter `server: { watch: { usePolling: true } }` dans `frontend/vite.config.ts`.
- uid/gid autre que 1000 : voir « Configuration ».
- Front sans pagination : la liste des produits, l'historique d'un produit et les catégories n'affichent que les 30 premiers éléments.
- Pas de verrou sur les mouvements concurrents : deux mouvements simultanés sur un même produit peuvent se gêner (stock calculé sur une valeur périmée, ou `500` au-delà de la borne de quantité).
- `GET /api/products/{id}/stock_movements` d'un produit inexistant répond `200` avec une liste vide au lieu de `404` ([S2](docs/securite.md)).
- Mode debug actif : traces, chemins et SQL dans les réponses d'erreur ([S5](docs/securite.md)).
- Secrets de dev versionnés (`JWT_PASSPHRASE` dans `backend/.env`, `APP_SECRET` dans `backend/.env.dev`) ([S6](docs/securite.md)).
- L'application se connecte à PostgreSQL en superutilisateur ([S7](docs/securite.md)).
- Adminer publié avec les identifiants par défaut `stock`/`stock` ([S8](docs/securite.md)).
- Image backend de dev : `php.ini-development`, en-tête `X-Powered-By`, dépendances de dev ([S9](docs/securite.md)).
- Documentation OpenAPI et Swagger UI publiques ([S10](docs/securite.md)).
- Token JWT en `localStorage`, sans révocation avant son expiration (1 h) ([S15](docs/securite.md)).
- CORS : toute origine `localhost` ou `127.0.0.1`, quel que soit le port ([S16](docs/securite.md)).
- Serveur Vite : sources et source maps servies sur le port 5173 ([S18](docs/securite.md)).

## Passage en production

Non réalisé à ce jour. Ce qui empêche la configuration de dev d'atteindre la prod, c'est la configuration et l'image de prod elles-mêmes, pas des fichiers différents selon les branches git.

- [ ] `APP_ENV=prod` et `APP_DEBUG=0` fournis par l'environnement (plus de traces ni de SQL dans les erreurs).
- [ ] Secrets hors git : `APP_SECRET` et `JWT_PASSPHRASE` par variables d'environnement ou `secrets:set`, et une nouvelle paire de clés JWT.
- [ ] Image backend de prod : code copié (pas monté), `composer install --no-dev`, `php.ini-production`, `.dockerignore` (ni `.env.local`, ni `*.pem`, ni `vendor/`, ni `var/`).
- [ ] Fixtures jamais chargées (déjà garanti hors `APP_ENV=dev`).
- [ ] Rôle PostgreSQL applicatif sans `SUPERUSER`, mot de passe non trivial.
- [ ] Ni Adminer ni serveur Vite en prod (`profiles` ou `compose.override.yaml`) ; front construit et servi depuis `dist/`, sans source maps.
- [ ] Documentation OpenAPI et Swagger UI désactivées.
- [ ] CORS limité à l'origine exacte du front.
- [ ] JWT en cookie `HttpOnly`, `Secure`, `SameSite` au lieu du `localStorage`.

## Sécurité

L'audit de sécurité (constats, preuves, correctifs et risques acceptés) est dans [docs/securite.md](docs/securite.md).
