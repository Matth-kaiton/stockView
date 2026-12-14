# stockView — gestion de stock

## Présentation

Application de gestion de stock : produits rangés par catégorie, stock modifié uniquement par des mouvements (entrée, sortie, ajustement d'inventaire) avec leur historique, alertes de rupture et de stock bas. Deux rôles : un utilisateur qui consulte et saisit des entrées et sorties, un admin qui gère en plus le catalogue et les ajustements.

Le projet est un **environnement de développement local** entièrement dockerisé : une API Symfony/API Platform sécurisée par JWT, un front React et une base PostgreSQL, lancés par une seule commande. Une image et un compose de **production** sont aussi fournis et testés en local (voir « Déploiement ») ; l'application n'est pas mise en ligne.

## Aperçu

Liste des produits (recherche par SKU et par nom, filtre par catégorie, niveau de stock, pagination) :

![Liste des produits](docs/screenshots/produits.png)

Détail d'un produit (mouvement de stock et historique) et formulaire d'édition (admin) :

![Détail d'un produit](docs/screenshots/detail-produit.png)

![Formulaire produit](docs/screenshots/formulaire-produit.png)

## Stack

| Élément | Choix |
|---|---|
| Base | PostgreSQL 18 (`postgres:18-alpine`), Adminer (`adminer:6.3.1`) |
| Backend | PHP 8.5 sur FrankenPHP (`dunglas/frankenphp:1-php8.5`, Caddy et PHP dans un seul process), Symfony 8.2, API Platform 5, Doctrine ORM 3, LexikJWTAuthenticationBundle, PHPUnit 13 |
| Frontend | Node 24 (`node:24-alpine`), Vite, React 19, TypeScript strict, Ant Design 6 (`antd`, `@ant-design/icons`), react-router, TanStack Query, `fetch` natif, oxlint |
| Format d'API | JSON-LD (Hydra) |

Choix principaux :

- **Mode dev partout** : le code est monté dans les conteneurs. FrankenPHP tourne en mode classique (sans worker) avec `APP_ENV=dev`, donc une modification PHP est prise en compte à la requête suivante ; Vite recharge le front à chaud (HMR).
- **Fichiers à votre nom** : les conteneurs `backend` et `frontend` tournent avec l'uid/gid de l'hôte (1000 par défaut), donc `vendor/`, `node_modules/`, `var/`, les clés JWT et les fichiers générés n'appartiennent jamais à root.
- **Démarrage automatique** : le backend attend que la base soit prête, installe les dépendances, génère les clés JWT, applique les migrations et charge les données de démo si besoin. Le front lance `npm ci` puis Vite.
- **Base isolée** : PostgreSQL n'est pas publié sur l'hôte et vit sur un réseau Docker interne que seuls le backend et Adminer rejoignent.
- **Front et back dans le même dépôt, par simplicité** : un `git clone` puis `docker compose up` suffisent pour tout tester (notamment pour un recruteur). En contexte réel, ils seraient dans deux dépôts séparés, avec des cycles de version et de déploiement indépendants ; l'image de prod récupérerait alors le build du front comme artefact au lieu de le construire elle-même.
- **Front en Ant Design, organisé en Atomic Design** : la bibliothèque de composants [Ant Design 6](https://ant.design) fournit les atomes (boutons, champs, tableaux, tags), importés tels quels ; l'application compose par-dessus ses propres molécules, organismes et templates, et les pages ne gardent que les données et la navigation. Le thème (couleurs, contraste WCAG AA) tient dans un seul fichier de tokens. Détail dans « Organisation du front ».
- **Stock cohérent** : un mouvement et la mise à jour du stock sont enregistrés dans la même transaction.

## Prérequis

Docker avec Compose v2 (`docker compose`). Rien d'autre : ni PHP, ni Composer, ni Node sur la machine.

## Installation

```sh
git clone https://github.com/Matth-kaiton/stockView.git
cd stockView
docker compose up --build
```

Le premier démarrage prend quelques minutes : le backend installe les dépendances Composer, génère les clés JWT (`backend/config/jwt/*.pem`, non versionnées), crée le schéma et charge les données de démo (2 comptes, 4 catégories, 30 fournitures de bureau réalistes avec leurs mouvements) ; le front installe ses dépendances. Les démarrages suivants conservent les données : les fixtures ne sont chargées que si `APP_ENV` vaut `dev` **et** que la base ne contient aucun utilisateur.

Les dépendances sont resynchronisées à chaque `docker compose up` (`composer install`, `npm ci`) : rien à lancer après un `git pull`.

## Configuration (optionnelle)

Aucun `.env` n'est nécessaire : compose a des valeurs de dev par défaut (`POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` à `stock`, `UID`/`GID` à `1000`). Pour les changer, copiez `.env.example` en `.env` et décommentez les lignes voulues. Renseignez `UID`/`GID` (`id -u`, `id -g`) si votre utilisateur n'est pas 1000.

Changer `POSTGRES_*` après la première initialisation de la base exige `docker compose down -v`, qui **supprime les données**.

Le front appelle l'API en relatif (`VITE_API_URL=/api` dans `frontend/.env`) : le serveur Vite relaie `/api` vers le conteneur `backend` (`server.proxy` dans `frontend/vite.config.ts`). Le navigateur ne parle qu'à `localhost:5173` : pas de CORS (le backend n'en envoie aucun en-tête), et le cookie JWT peut être `SameSite=Strict`.

## URLs

| Service | URL |
|---|---|
| Front | http://localhost:5173 |
| API | http://localhost:8000/api |
| Swagger UI | http://localhost:8000/api (dans un navigateur) |
| Adminer | http://localhost:8081 — système PostgreSQL, serveur `database`, identifiants `POSTGRES_*` (par défaut `stock`/`stock`, base `stock`) |

Les ports ne sont publiés que sur `127.0.0.1`.

## Identifiants de test et droits

Comptes créés par les fixtures, en dev uniquement (en prod, aucun compte n'existe : voir `app:create-admin` dans « Déploiement ») :

| Email | Mot de passe | Rôle |
|---|---|---|
| `admin@test.fr` | `admin` | `ROLE_ADMIN` |
| `user@test.fr` | `user` | `ROLE_USER` |

- **ROLE_USER** : lecture des catégories, produits et mouvements ; création de mouvements `IN` et `OUT`.
- **ROLE_ADMIN** (hérite de ROLE_USER) : en plus, ajustements (`ADJUSTMENT`), création, modification et suppression de produits, création et renommage de catégories, lecture des utilisateurs.

Les droits sont appliqués par l'API ; le front ne fait que masquer ce qui n'est pas autorisé.

## Authentification

L'API est protégée par JWT. Seules la documentation (`/api`, `/api/docs*`, en dev uniquement : désactivée en prod) et la connexion sont publiques ; sans token, les autres routes `/api/*` répondent `401`.

```sh
curl -X POST http://localhost:8000/api/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@test.fr","password":"admin"}'
# → {"token":"..."}
```

Le token (valable 1 h) s'envoie dans l'en-tête `Authorization: Bearer <token>` (curl, scripts). Dans Swagger UI, bouton **Authorize** : collez le token seul, Swagger ajoute lui-même le préfixe `Bearer`.

Après 5 tentatives de connexion ratées en une minute pour un même email depuis une même IP (25 par IP tous emails confondus), `/api/login` répond `401` avec `"Too many failed login attempts, please try again in 1 minute."`, même avec le bon mot de passe ; en dev, `docker compose exec backend php bin/console cache:pool:clear cache.rate_limiter` lève le blocage.

La connexion pose aussi le token dans un cookie `BEARER` (`HttpOnly; Secure; SameSite=Strict`, 1 h), accepté par l'API au même titre que l'en-tête : c'est ce qu'utilise le front, qui ne stocke ni ne lit le token. En dev, les cookies ne dépendent pas du port : un login dans Swagger sur `:8000` connecte aussi le front sur `:5173` (même cookie `BEARER` pour `localhost`).

- `GET /api/me` (authentifié) → `{"email": "...", "roles": [...]}` de l'utilisateur courant, lu en base.
- `POST /api/logout` → `204` et cookie `BEARER` expiré. Le token présenté (cookie ou en-tête `Authorization`) est révoqué côté serveur : toute copie est ensuite refusée avec `401`. Sans token, ou avec un token invalide ou expiré, la réponse reste `204`.

```sh
curl -c jar -H 'Content-Type: application/json' -d '{"email":"admin@test.fr","password":"admin"}' http://localhost:5173/api/login
curl -b jar http://localhost:5173/api/me
curl -b jar -c jar -X POST http://localhost:5173/api/logout
```

## API

Format JSON-LD : une collection renvoie ses éléments dans `member` et leur nombre dans `totalItems` (30 éléments par page, 20 pour les produits, paramètre `page` à partir de 1).

| Ressource | Lecture (ROLE_USER) | Écriture |
|---|---|---|
| `/api/categories` | `GET` liste et détail | `POST`, `PATCH` : admin. Pas de suppression |
| `/api/products` | `GET` liste et détail | `POST`, `PATCH`, `DELETE` : admin |
| `/api/stock_movements` | `GET` liste et détail | `POST` : `IN`/`OUT` pour tout utilisateur connecté, `ADJUSTMENT` admin uniquement. Ni modification ni suppression (`405`) |
| `/api/products/{id}/stock_movements` | `GET` : historique d'un produit, du plus récent au plus ancien | — |
| `/api/users` | `GET` liste et détail : admin uniquement | — |

- Une opération réservée à l'admin répond `403` à un simple utilisateur.
- Modification en `PATCH` avec `Content-Type: application/merge-patch+json` ; création en `POST` avec `application/ld+json`.
- La liste des produits est triée par SKU croissant (ordre imposé) et paginée par 20. Filtres combinables :
  - `archived=false` (ou `true`) ; sans paramètre, tous les produits ;
  - `name` et `sku` : texte contenu dans le nom ou le SKU, insensible à la casse (`?name=logi` trouve « Logitech MX Master 3S », `?sku=sku-01` trouve SKU-010 à SKU-019) ;
  - `category` : identifiant(s) numérique(s) de catégorie, une ou plusieurs (`?category=2`, `?category[]=2&category[]=3`) ;
  - `page` : numéro de page (`400` si inférieur à 1). Un identifiant de `category` vide, non entier ou hors de 1 à 999999999, ou une valeur non booléenne pour `archived`, répond `422`.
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

Ouvrir http://localhost:5173 et se connecter avec un compte de test. La session tient dans le cookie `BEARER` (voir « Authentification ») ; le front connaît l'utilisateur et ses rôles par `GET /api/me`. Sans session valide, toute page renvoie vers `/login`, et une réponse `401` de l'API aussi. Le bouton « Déconnexion », dans l'en-tête de chaque page (avec le menu et l'email de l'utilisateur), appelle `POST /api/logout` (cookie supprimé, token révoqué) et ramène au login.

Safari peut refuser le cookie `Secure` sur `http://localhost` : en dev, utiliser Chrome ou Firefox.

- `/products` : liste des produits triée par SKU, paginée côté serveur (20 par page). Colonne Quantité : niveau (« rupture », « stock bas », « en stock ») à gauche, nombre à droite. Carte Filtres : deux champs de recherche, SKU puis Nom, appliqués à la validation (Entrée ou loupe) et qui gardent tous les produits dont le nom ou le SKU contient le texte (« logi » trouve les trois articles Logitech). Filtre Catégorie dans l'en-tête de colonne (plusieurs cases possibles), appliqué à la fermeture du menu, sans bouton de validation. Un filtre qui change ramène à la page 1. Les archivés sont masqués ; la case « Afficher les archivés » les montre. « Réinitialiser les filtres », dans la carte Filtres, retire tous les filtres d'un coup.
- `/products/{id}` : détail du produit, historique des 30 derniers mouvements (date, type et variation, motif, utilisateur) et formulaire de mouvement : entrée ou sortie pour tous, ajustement (quantité réelle, motif obligatoire) pour l'admin. Masqué pour un produit archivé.
- L'admin voit en plus « Catégories » dans le menu et les boutons « Nouveau produit » et « Modifier ».
- Formulaires : une erreur de validation de l'API (`422`) s'affiche sous le champ concerné, les autres erreurs dans un bandeau.
- Pages admin (un user est renvoyé vers `/products`) : `/products/new` et `/products/{id}/edit` (formulaire produit, sans quantité ; décocher « Archivé » désarchive), `/categories` (liste, ajout, renommage).

### Organisation du front (Atomic Design adapté)

Interface en [Ant Design 6](https://ant.design), rangée par niveaux dans `frontend/src/` :

| Niveau | Où | Rôle |
|---|---|---|
| Atomes | `antd`, `@ant-design/icons` | `Button`, `Input`, `Tag`, `Table`… importés tels quels, jamais enveloppés |
| Tokens | `theme.ts` | couleurs (primaire, `colorError` = rupture, `colorWarning` = sous le seuil), rayons, police ; couleurs choisies pour le contraste WCAG AA (texte ≥ 4.5:1, bordures de champ ≥ 3:1) ; passés au `ConfigProvider` (locale `fr_FR`) dans `main.tsx` |
| Molécules | `components/molecules/` | petits assemblages propres à l'appli : `StockBadge` (niveau de stock libellé et coloré, puis la quantité) |
| Organismes | `components/organisms/` | blocs d'écran : `LoginForm`, `ProductTable`, `ProductForm`, `MovementForm`, `MovementHistory`, `CategoryCreateForm`, `CategoryList`. Ils reçoivent données et callbacks en props, **sans appel API** |
| Template | `components/templates/AppLayout.tsx` | mise en page des pages connectées : en-tête avec menu (Produits ; Catégories pour l'admin), utilisateur courant et « Déconnexion » |
| Pages | `pages/` | chargement des données (TanStack Query), mutations, navigation ; assemblent les organismes |

`formErrors.ts` place les violations `422` (`violations[].propertyPath`) sous le champ du même nom (`form.setFields`). `index.css` ne garde que la mise en page qu'antd ne couvre pas.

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

Tests unitaires du backend (entités, validation, processors, contrôleur `/api/me` et `/api/logout`, commande `app:create-admin`). Le front n'a pas de tests automatisés (choix du projet) : il est vérifié par `npm run build` (typage TypeScript) et `npm run lint`.

## Limites connues

- **Prod testée en local seulement** : jamais mise en ligne ; ni CI/CD, ni registre d'images, ni supervision (voir « Déploiement »).
- Dépôt cloné sous `/mnt/c` (WSL) : le HMR ne voit pas les modifications ; ajouter `server: { watch: { usePolling: true } }` dans `frontend/vite.config.ts`.
- uid/gid autre que 1000 : voir « Configuration ».
- Front sans pagination pour l'historique d'un produit et les catégories (page Catégories, filtre Catégorie des produits) : seuls les 30 premiers éléments s'affichent (la liste des produits, elle, est paginée).
- Pas de verrou sur les mouvements concurrents : deux mouvements simultanés sur un même produit peuvent se gêner (stock calculé sur une valeur périmée, ou `500` au-delà de la borne de quantité).
- `GET /api/products/{id}/stock_movements` d'un produit inexistant répond `200` avec une liste vide au lieu de `404` ([S2](docs/securite.md)).
- En dev seulement (corrigé dans l'image de prod) : mode debug avec traces et SQL dans les erreurs, secrets de dev versionnés, connexion à PostgreSQL en superutilisateur, Adminer `stock`/`stock`, `php.ini-development` et `X-Powered-By`, Swagger public, sources Vite sur 5173 ([S5-S10, S18](docs/securite.md)).
- Révocation des JWT : la liste des tokens révoqués est dans le cache `cache.app`, sur le disque du conteneur (`var/share/<env>/pools/app`, sans volume en prod). Elle survit à un redémarrage, mais un conteneur recréé (`up -d --build`) ou un `cache:pool:clear cache.app` rend à nouveau valides les tokens révoqués non expirés (1 h au plus) ; plusieurs instances devraient partager ce cache.
- Prod : secrets passés en variables d'environnement (lisibles par `docker inspect` sur l'hôte) ; pas de Docker secrets ni de coffre.
- Prod : `JWT_PASSPHRASE` ne doit plus changer une fois les clés générées (sinon supprimer le volume `jwt` : tous les tokens en cours deviennent invalides).

## Passage en production

Préparé et testé en local (voir « Déploiement »), pas mis en ligne. Ce qui empêche la configuration de dev d'atteindre la prod, c'est la configuration et l'image de prod elles-mêmes, pas des fichiers différents selon les branches git.

- [x] `APP_ENV=prod` et `APP_DEBUG=0` fournis par l'environnement (plus de traces ni de SQL dans les erreurs).
- [x] Secrets hors git : `APP_SECRET` et `JWT_PASSPHRASE` par variables d'environnement ou `secrets:set`, et une nouvelle paire de clés JWT.
- [x] Image backend de prod : code copié (pas monté), `composer install --no-dev`, `php.ini-production`, `.dockerignore` (ni `.env.local`, ni `*.pem`, ni `vendor/`, ni `var/`).
- [x] Fixtures jamais chargées (déjà garanti hors `APP_ENV=dev`).
- [x] Rôle PostgreSQL applicatif sans `SUPERUSER`, mot de passe non trivial.
- [x] Ni Adminer ni serveur Vite en prod (`compose.prod.yaml` séparé) ; front construit et servi depuis `dist/`, sans source maps.
- [x] Documentation OpenAPI et Swagger UI désactivées.
- [x] CORS limité à l'origine exacte du front (plus de CORS : front et API sur la même origine).
- [x] JWT en cookie `HttpOnly`, `Secure`, `SameSite` au lieu du `localStorage`.

## Déploiement

Production générique pour tout hôte Linux avec Docker (VPS OVH, Scaleway, AWS EC2…) : `compose.prod.yaml` (projet `stockview-prod`, séparé de la stack de dev) et l'image `docker/prod/Dockerfile`.

```
https://<SERVER_NAME>
  FrankenPHP (Caddy, HTTPS automatique : Let's Encrypt en ligne, CA interne sur localhost)
  ├── /api/*  → Symfony (APP_ENV=prod, APP_DEBUG=0)
  └── /*      → front buildé (dist/), repli sur index.html pour les routes React
  PostgreSQL : réseau interne, rôle applicatif non superutilisateur, volume nommé
```

- **Image** (multi-stage) : front construit par Node (sans source maps), dépendances par Composer (`--no-dev --classmap-authoritative`), image finale FrankenPHP avec `php.ini-production` (`expose_php=Off`), code copié, cache Symfony chauffé, utilisateur `app` non root ; ni Composer, ni tests, ni fixtures, ni `.env.dev` dans l'image (`.dockerignore`).
- **Caddy** (`docker/prod/Caddyfile`) : `/api*` vers Symfony, le reste vers `dist/` ; en-tête `Server` retiré ; HTTP redirigé vers HTTPS (`308`) ; en-têtes de sécurité sur tout le site (`Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`, `Content-Security-Policy` : scripts `'self'` seulement, sans inline ; styles `'self' 'unsafe-inline'`, car Ant Design injecte ses styles à l'exécution, voir `docs/securite.md`).
- **Démarrage** (`docker/prod/entrypoint.sh`) : clés JWT générées si absentes (volume `jwt`, `600`/`644`) puis migrations ; ni `composer install` ni fixtures.
- **Base** : à la création du volume, `docker/prod/postgres/init-app-role.sh` crée le rôle `APP_DB_USER` (sans `SUPERUSER`), propriétaire de la base ; l'application se connecte avec ce rôle. Le superutilisateur `POSTGRES_USER` ne sert qu'à l'administration. `APP_DB_USER`/`APP_DB_PASSWORD` sont figés à la création du volume : pour changer le mot de passe, `ALTER ROLE <rôle> PASSWORD '…'` dans la base (en `POSTGRES_USER`), puis mettre à jour `.env.prod` et relancer.
- **Secrets** : dans `.env.prod` (non versionné), modèle `.env.prod.example`. Aucune valeur par défaut : compose refuse de démarrer si une variable manque. Chaque commande passe donc `--env-file .env.prod`.
- Pas d'Adminer, pas de Vite, pas de documentation OpenAPI ni de Swagger UI (`/api`, `/api/docs` → `404`).
- **Reverse proxy** : derrière un reverse proxy ou un load balancer, définir `SYMFONY_TRUSTED_PROXIES` (IP du proxy) dans l'`environment` du service `app` de `compose.prod.yaml`, sinon le throttling du login voit toutes les requêtes venir d'une seule IP.

### Tester la prod en local

Les ports 80 et 443 de la machine doivent être libres ; la stack de dev peut tourner en même temps.

```sh
cp .env.prod.example .env.prod
# SERVER_NAME=localhost, et chaque secret remplacé par la sortie de : openssl rand -hex 32
docker compose -f compose.prod.yaml --env-file .env.prod up -d --build
printf '%s\n' 'MotDePasseAdmin' | docker compose -f compose.prod.yaml --env-file .env.prod exec -T app php bin/console app:create-admin admin@prod.test --password-stdin
curl -k https://localhost/                     # front (certificat de la CA interne de Caddy : -k)
curl -k -c jar -H 'Content-Type: application/json' -d '{"email":"admin@prod.test","password":"MotDePasseAdmin"}' https://localhost/api/login
curl -k -b jar https://localhost/api/me
docker compose -f compose.prod.yaml --env-file .env.prod down -v   # supprime la base de test
```

Le navigateur affiche un avertissement de certificat sur `https://localhost` (CA interne non installée) : l'accepter pour tester.

### Sur un VPS

1. Serveur Linux avec Docker et Compose v2 ; ports 80 et 443 (TCP, et UDP pour HTTP/3) ouverts ; un enregistrement DNS du domaine vers l'IP du serveur.
2. `git clone` du dépôt, puis déposer `.env.prod` (`SERVER_NAME=` le domaine, secrets générés par `openssl rand -hex 32`, droits `600`).
3. `docker compose -f compose.prod.yaml --env-file .env.prod up -d --build` : Caddy obtient le certificat Let's Encrypt au premier démarrage.
4. Créer le premier administrateur (mot de passe demandé sans écho) :
   `docker compose -f compose.prod.yaml --env-file .env.prod exec app php bin/console app:create-admin admin@exemple.fr`
   La commande met l'email en minuscules, refuse un email déjà utilisé (quelle que soit la casse) et un mot de passe de moins de 12 caractères (espaces de début et de fin retirés). Les autres comptes n'ont pas d'interface de création (hors périmètre).

```sh
# logs
docker compose -f compose.prod.yaml --env-file .env.prod logs -f app
# mise à jour : migrations appliquées au redémarrage
git pull && docker compose -f compose.prod.yaml --env-file .env.prod up -d --build
# retour arrière : revenir au commit précédent puis reconstruire
git checkout <commit> && docker compose -f compose.prod.yaml --env-file .env.prod up -d --build
```

Le retour arrière ne défait pas une migration déjà appliquée : faire une sauvegarde avant chaque mise à jour, et la restaurer si la nouvelle version a modifié le schéma.

### Sauvegarde et restauration

```sh
# sauvegarde (à faire avant chaque mise à jour, et régulièrement par cron)
docker compose -f compose.prod.yaml --env-file .env.prod exec -T database sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists' > backup.sql
# restauration (remplace les tables existantes)
docker compose -f compose.prod.yaml --env-file .env.prod exec -T database sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < backup.sql
```

`backup.sql` contient les hash des mots de passe : le stocker hors du serveur, avec des droits restreints. Les volumes `jwt` (clés) et `caddy_data` (certificats) se recréent seuls.

## Sécurité

L'audit de sécurité (constats, preuves, correctifs et risques acceptés) est dans [docs/securite.md](docs/securite.md).
