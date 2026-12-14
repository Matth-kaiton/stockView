# Audit de sécurité — stockView

Date : 2026-12-10 · Branche : `feat/audit` · Base auditée : commit `71c4fb0` (tâches 1 à 10).

Périmètre : application entière (API, authentification JWT, front React, Docker, configuration, dépendances, historique git). Méthode : lecture du code et de la configuration, tests HTTP avec `curl` en anonyme, `ROLE_USER` et `ROLE_ADMIN`, jetons JWT forgés, `composer audit`, `npm audit`. Les données de test créées pendant l'audit ont été supprimées (comptes identiques avant et après).

Contexte : le projet est un **environnement de développement local** (ports publiés sur `127.0.0.1` uniquement). Chaque constat précise s'il compte en dev ou seulement pour une mise en production.

## Synthèse

| # | Constat | Gravité | Statut |
|---|---|---|---|
| S1 | Entier trop grand (quantité, seuil) → erreur 500 avec SQL, déclenchable par un `ROLE_USER` | Important | Corrigé |
| S2 | Id hors limites ou non numérique dans l'URL / un IRI → 500 ou 200 au lieu de 404 | Important | Corrigé (sauf sous-ressource d'un produit inexistant : 200 vide) |
| S3 | Fixtures (compte `admin@test.fr` / `admin`) chargées sur toute base vide, quel que soit l'environnement | Critique en prod | Corrigé |
| S4 | Aucune limitation des tentatives sur `/api/login` (force brute) | Important en prod | Corrigé |
| S5 | Mode debug : traces, chemins et SQL dans les réponses d'erreur | Critique en prod | Corrigé en prod (reste en dev) |
| S6 | Secrets de dev versionnés (`JWT_PASSPHRASE`, `APP_SECRET` de `.env.dev`) | Important en prod | Corrigé en prod (reste en dev) |
| S7 | Base : l'application se connecte en superutilisateur Postgres | Important en prod | Corrigé en prod (reste en dev) |
| S8 | Adminer : `latest`, identifiants par défaut `stock`/`stock` sans `.env` | Important en prod | Corrigé en prod (reste en dev) |
| S9 | Image backend dev : `php.ini-development`, `X-Powered-By`, dépendances dev | Important en prod | Corrigé en prod (reste en dev) |
| S10 | Documentation OpenAPI/Swagger publique | Mineur | Corrigé en prod (reste en dev) |
| S11 | SKU ou nom composé uniquement d'espaces accepté | Mineur | Corrigé |
| S12 | Regex du prix : `$` accepte un retour à la ligne final | Mineur | Corrigé |
| S13 | Front : `id` de l'URL inséré tel quel dans le chemin de l'API | Mineur | Corrigé |
| S14 | Reproductibilité : images non épinglées, `npm install` au lieu de `npm ci` | Mineur | Corrigé (Adminer, `npm ci`) |
| S15 | Jeton en `localStorage`, pas de révocation (TTL 1 h) | Mineur | Corrigé (cookie `HttpOnly` ; révocation au logout, voir O1) |
| S16 | CORS : tout port de `localhost`/`127.0.0.1` autorisé | Mineur | Corrigé (plus de CORS) |
| S17 | L'email de l'auteur d'un mouvement est visible de tout utilisateur connecté | Info | Accepté (voulu) |
| S18 | Serveur de dev Vite : sources et source maps servies sur 5173 | Info | Corrigé en prod (reste en dev) |

## Constats

### S1 — Entier trop grand → erreur 500 (important)

- **Preuve** : avec un jeton `ROLE_USER`, `POST /api/stock_movements {"product":"/api/products/<id>","type":"IN","quantity":2147483648}` → `500`, `SQLSTATE[22003] ... value "2147483648" is out of range for type integer`. Même chose avec `quantity: 2147483647` quand le total dépasse la limite, et en admin avec `alertThreshold: 2147483648` sur `POST /api/products` ou un `ADJUSTMENT`.
- **Cause** : aucune borne haute sur `StockMovement::$quantity` (`backend/src/Entity/StockMovement.php:57`), `Product::$alertThreshold` (`backend/src/Entity/Product.php:86`), ni sur le résultat de `Product::applyMovement()`. Les colonnes sont des `integer` Postgres (max 2 147 483 647).
- **Impact** : tout utilisateur connecté provoque des 500 à volonté, avec le SQL dans la réponse en dev. La transaction est annulée : aucune donnée corrompue.
- **Correctif** : `#[Assert\LessThanOrEqual(2147483647)]` sur `quantity` et `alertThreshold` ; dans `applyMovement()`, refuser un stock final au-delà de cette limite (422). Tests unitaires.

### S2 — Id hors limites ou non numérique → 500 ou 200 (important)

- **Preuve** : `GET /api/products/2147483648` → `500` (`out of range for type integer`) ; même chose sur `/api/categories/…`, `/api/stock_movements/…`, `/api/products/…/stock_movements`, et dans un IRI (`"product":"/api/products/2147483648"`). `GET /api/products/63abc` → `200` (produit 63, l'id est casté en entier, pas d'injection). `GET /api/products/999999/stock_movements` → `200` collection vide au lieu de `404`.
- **Impact** : 500 déclenchables par tout connecté ; réponses incohérentes. Pas de risque pour les données.
- **Correctif** : `requirements: ['id' => '\d{1,9}']` (et `productId` pour la sous-ressource) sur les opérations ; un id hors format donne alors `404`.

### S3 — Fixtures chargées sur toute base vide (critique en prod)

- **Preuve** : `docker/backend/entrypoint.sh` lance `doctrine:fixtures:load` dès que la table `user` est vide, sans regarder `APP_ENV`.
- **Impact** : une base neuve hors dev recevrait un compte `admin@test.fr` / `admin` connu de tous.
- **Correctif** : ne charger les fixtures que si `APP_ENV=dev`.

### S4 — Pas de limitation des tentatives de connexion (important en prod)

- **Preuve** : 50 `POST /api/login` rapides avec un mauvais mot de passe → 50 × `401`, puis le bon mot de passe → `200`. Ni `login_throttling` dans `backend/config/packages/security.yaml`, ni `symfony/rate-limiter`.
- **Impact** : force brute en ligne possible (environ 3 essais/s par connexion, limité seulement par le hachage). Pas d'énumération : même message et même temps de réponse pour un email existant ou non.
- **Correctif** : `symfony/rate-limiter` (paquet officiel Symfony) + `login_throttling: { max_attempts: 5, interval: '1 minute' }` sur le firewall `login`.

### S5 — Mode debug actif (critique en prod, corrigé en prod, reste en dev)

- **Preuve** : `backend/.env:18` `APP_ENV=dev` ; `bin/console about` → `Debug true`. Les réponses 400, 403, 404, 409, 415, 500 contiennent `"trace":[{"file":"/app/vendor/..."}]` ; les 500 contiennent la requête SQL ; en-têtes `X-Debug-Exception` et `X-Debug-Exception-File`.
- **Correctif prod** : `APP_ENV=prod`, `APP_DEBUG=0` dans l'image de prod (voir « Corrections de production »).

### S6 — Secrets de dev versionnés (important en prod, corrigé en prod, reste en dev)

- **Preuve** : `backend/.env:46` `JWT_PASSPHRASE=…` et `backend/.env.dev:3` `APP_SECRET=…`, versionnés depuis `07401bf`. `backend/.env:19` `APP_SECRET=` vide. Les clés `.pem` n'ont jamais été commitées (ignorées, générées au démarrage, `600`/`644`).
- **Impact** : la passphrase ne protège plus la clé privée ; quiconque obtient `private.pem` peut signer un jeton pour n'importe quel compte.
- **Correctif prod** : passphrase et `APP_SECRET` fournis par l'environnement ou `secrets:set`, nouvelle paire de clés.

### S7 — Connexion à la base en superutilisateur (important en prod, corrigé en prod, reste en dev)

- **Preuve** : `select rolname, rolsuper from pg_roles where rolname = current_user` → `stock|t` ; `DATABASE_URL` utilise ce compte (`compose.yaml`).
- **Impact** : une injection SQL (aucune trouvée) ou un accès Adminer donnerait le contrôle total de Postgres.
- **Correctif prod** : un rôle applicatif sans `SUPERUSER`, propriétaire du seul schéma.

### S8 — Adminer (important en prod, corrigé en prod, reste en dev)

- **Preuve** : image `adminer` sans tag (`latest`) ; sans `.env`, identifiants `stock`/`stock` (`compose.yaml`, `.env.example`) ; publié sur `127.0.0.1:8081` ; `X-Powered-By: PHP/…`.
- **Impact** : un processus local qui devine `stock`/`stock` obtient un superutilisateur sur la base.
- **Correctif prod** : pas d'Adminer (ex. `profiles: [dev]`), mot de passe non trivial ; en dev, épingler une version.

### S9 — Image backend de dev (important en prod, corrigé en prod, reste en dev)

- **Preuve** : `docker/backend/Dockerfile` copie `php.ini-development` (`display_errors=1`, `expose_php=1` → `X-Powered-By: PHP/8.5.13`) ; `entrypoint.sh` lance `composer install` sans `--no-dev` ; le code est monté (`./backend:/app`).
- **Correctif prod** : image dédiée (code copié, `composer install --no-dev`, `php.ini-production`, `APP_ENV=prod`).

### S10 — Documentation API publique (mineur, corrigé en prod, reste en dev)

- **Preuve** : `security.yaml` met `^/api$` et `^/api/docs` en `PUBLIC_ACCESS` ; la spec OpenAPI liste toutes les routes sans jeton. Aucune donnée n'est lisible sans jeton.
- **Correctif prod** : `enable_docs: false`, `enable_swagger_ui: false`.

### S11 — SKU ou nom fait d'espaces (mineur)

- **Preuve** : `POST /api/products {"sku":"   ",…}` en admin → `201`. `#[Assert\NotBlank]` sans `normalizer` (`backend/src/Entity/Product.php:55-58`).
- **Correctif** : `#[Assert\NotBlank(normalizer: 'trim')]` sur `sku` et `name`.

### S12 — Regex du prix (mineur)

- **Preuve** : `"price":"12.50\n"` → `201` (stocké `12.50`, sans conséquence). Le `$` de la regex (`backend/src/Entity/Product.php:73`) accepte un `\n` final.
- **Correctif** : `\z` à la place de `$` (ou le modificateur `D`).

### S13 — Front : `id` de l'URL dans le chemin de l'API (mineur)

- **Preuve** : `frontend/src/pages/ProductDetailPage.tsx` et `ProductFormPage.tsx` appellent `` apiFetch(`/products/${id}`) `` avec l'`id` brut de l'URL.
- **Impact** : un lien piégé (`/products/..%2Fusers`) pourrait faire appeler une autre route de l'API avec le jeton de la victime ; l'API applique toujours les droits, donc rien au-delà de ce que la victime peut déjà faire. Non testé en navigateur.
- **Correctif** : `encodeURIComponent(id)`.

### S14 — Reproductibilité (mineur)

- **Preuve** : `adminer` en `latest` ; `postgres:18-alpine`, `node:24-alpine`, `dunglas/frankenphp:1-php8.5`, `composer:2` en tags majeurs ; `compose.yaml` lance `npm install` (le lock est respecté s'il satisfait `package.json`, mais `npm ci` échoue au lieu de résoudre autrement en cas d'écart).
- **Correctif** : tag précis pour Adminer ; `npm ci` dans la commande du service `frontend`.

### S15 — Jeton en `localStorage`, pas de révocation (mineur, corrigé)

- Constat initial : jeton RS256 (TTL 3600 s) stocké en `localStorage`, donc lisible par une éventuelle XSS (aucune trouvée).
- Corrigé : le front ne stocke plus le jeton ; il circule dans le cookie `BEARER` `HttpOnly; Secure; SameSite=Strict` (voir « Corrections appliquées »). Limites résiduelles : le token figure aussi dans le corps de la réponse de login (voulu, pour curl et Swagger). La révocation au logout a été ajoutée ensuite (O1).

### S16 — CORS (mineur, corrigé)

- Constat initial : `CORS_ALLOW_ORIGIN` acceptait tout port de `localhost`/`127.0.0.1`.
- Corrigé : plus de CORS du tout. NelmioCorsBundle est supprimé ; en dev, le front appelle l'API par le proxy Vite (même origine, `server.cors: false` depuis l'audit n°2, N6) ; en prod, Caddy sert front et API sur la même origine.

### S17 — Email des auteurs visible (info, voulu)

- `GET /api/stock_movements` en `ROLE_USER` renvoie `user.email` de chaque auteur (groupe `movement:read`), alors que `/api/users` est réservé à l'admin. Nécessaire pour l'historique.

### S18 — Serveur de dev Vite (info, corrigé en prod, reste en dev)

- `http://127.0.0.1:5173/src/…` sert les sources avec source maps. `/.env`, `/@fs/…` et un `Host` étranger sont refusés (`403`). En prod : servir `dist/` (sans source maps).

## Corrections appliquées (2026-12-10)

| # | Correctif | Vérification |
|---|---|---|
| S1 | `StockLimitExceededException` (422) dans `Product::applyMovement()` si le stock final dépasse 2147483647 ; `LessThanOrEqual(2147483647)` sur `StockMovement::$quantity` et `Product::$alertThreshold` | tests unitaires ; `quantity: 2147483648` → `422`, stock et mouvements inchangés |
| S2 | `requirements: ['id' => '\d{1,9}']` sur toutes les opérations avec `{id}`, et `productId` sur la sous-ressource | `/api/products/2147483648`, `/63abc`, `/api/categories/99999999999`, `/api/stock_movements/2147483648`, `/api/users/2147483648` → `404` ; IRI hors limites dans un body → `400`. Reste : `/api/products/999999/stock_movements` (produit inexistant) → `200` collection vide, sans risque |
| S3 | `entrypoint.sh` : fixtures seulement si `APP_ENV` (résolu par Dotenv : environnement, `.env`, `.env.local`) vaut `dev` ; message sur stderr sinon | `dev` sans variable, `prod` avec `APP_ENV=prod` |
| S4 | `symfony/rate-limiter` + `login_throttling: { max_attempts: 5, interval: '1 minute' }` ; la page de login affiche « Trop de tentatives » | 6e essai → `401` « Too many failed login attempts » (Lexik répond 401, pas 429), y compris avec le bon mot de passe |
| S11 | `NotBlank(normalizer: 'trim')` sur `sku` et `name` | tests unitaires ; `422` par l'API |
| S12 | `\z` dans la regex du prix | tests unitaires ; `"1.00\n"` → `422` |
| S13 | `encodeURIComponent(id)` dans les appels du front | build et lint |
| S14 | `adminer:6.3.1`, `npm ci` au démarrage du front | conteneurs relancés, `200` |
| S15 | Lexik `set_cookies` : cookie `BEARER` `HttpOnly; Secure; SameSite=Strict`, durée du token ; extracteurs cookie et en-tête `Authorization` ; `GET /api/me` et `POST /api/logout` (`AuthController`) ; le front ne stocke plus rien (`localStorage` retiré) | tests unitaires ; via `http://localhost:5173/api` : login → `set-cookie: BEARER=…; expires=…; Max-Age=3600; path=/; secure; httponly; samesite=strict` ; `/api/me` et `/api/products` avec le seul cookie → `200` ; logout → `204`, `set-cookie: BEARER=deleted; …; Max-Age=0; path=/; secure; httponly; samesite=strict` ; puis `/api/me` → `401` ; `Authorization: Bearer` sur `:8000` → `200`. Révocation ajoutée ensuite (O1) |
| S16 | NelmioCorsBundle supprimé (paquet, config, `CORS_ALLOW_ORIGIN`) ; proxy Vite `/api` → `backend:8000`, `VITE_API_URL=/api` : front et API sur la même origine | preflight `OPTIONS` avec `Origin: http://evil.com` → `405` sans `Access-Control-Allow-Origin` ; `GET` avec `Origin: http://localhost:5173` → `200` sans en-tête `Access-Control-*` |

Limites restantes notées : `NotBlank(normalizer: 'trim')` valide sans nettoyer (`" ABC-1 "` est stocké tel quel) ; deux entrées concurrentes peuvent encore dépasser la borne de S1 et donner un 500 (pas de verrou, raccourci déjà documenté) ; ids de 1 000 000 000 à 2 147 483 647 injoignables (sans portée réelle).

## Corrections de production (2026-12-10)

`compose.prod.yaml` + `docker/prod/` ; la stack de dev est inchangée (ces constats y restent, acceptés). Vérifié en local : `.env.prod` de test (`SERVER_NAME=localhost`, secrets `openssl rand -hex 32`), `docker compose -f compose.prod.yaml --env-file .env.prod up -d --build`, contrôles par `curl -k https://localhost`, puis `down -v`.

| # | Correctif | Vérification |
|---|---|---|
| S5 | `ENV APP_ENV=prod APP_DEBUG=0` dans l'image ; `php.ini-production` (`display_errors=Off`) | `bin/console about` → `Environment prod`, `Debug false` ; `GET /api/products/abc` → `404` `{"title":"An error occurred","status":404,"detail":"Not Found"}` (page HTML générique sans `Accept` JSON), sans trace ni chemin ; base arrêtée → `500` `{"detail":"Internal Server Error"}` sans SQL ni DSN, le détail n'étant que dans les logs ; aucun en-tête `X-Debug-*` |
| S6 | `APP_SECRET`, `JWT_PASSPHRASE` et mots de passe Postgres dans `.env.prod` (non versionné, `${VAR:?}` dans compose, modèle `.env.prod.example` aux valeurs factices) ; paire de clés générée au premier démarrage dans le volume `jwt` ; `.dockerignore` exclut `.env.dev`, `.env.test`, `.env.local`, `*.pem` | image : ni `.env.dev` ni `.env.test` ni `tests/` ; `config/jwt` : `private.pem` `-rw-------`, `public.pem` `-rw-r--r--`, propriétaire `app`. Reste : `backend/.env` (passphrase de dev) est copié dans l'image mais surchargé par la variable d'environnement |
| S7 | `docker/prod/postgres/init-app-role.sh` (`docker-entrypoint-initdb.d`) : rôle `APP_DB_USER` `NOSUPERUSER NOCREATEDB NOCREATEROLE`, propriétaire de la base ; `DATABASE_URL` de l'app utilise ce rôle | via l'app : `current_user=stock_app`, `rolsuper=false`, `rolcreatedb=false`, propriétaire de la base `stock_app` ; migrations appliquées par ce rôle |
| S8 | pas d'Adminer dans `compose.prod.yaml` ; base sur un réseau interne, non publiée | `docker ps` : seul `app` publie des ports (80, 443/tcp+udp) ; `database` : `5432/tcp` non publié |
| S9 | `docker/prod/Dockerfile` multi-stage : `composer install --no-dev --classmap-authoritative`, code copié, `php.ini-production` + `expose_php=Off`, cache chauffé au build, utilisateur `app` (uid 1000), pas de Composer ; Caddy `header -Server` | `id` → `uid=1000(app)` ; `command -v composer` → rien ; `expose_php => Off`, `display_errors => Off` ; aucun `Server`, `X-Powered-By` ni `X-Debug-*` sur `/`, `/products`, `/api/login`, `/api/me`, `/api/products/abc`, `/api/docs` |
| S10 | `when@prod` dans `api_platform.yaml` : `enable_docs`, `enable_swagger_ui`, `enable_entrypoint` à `false` | `/api`, `/api/docs`, `/api/docs.jsonld` → `404` ; en dev, `/api/docs` → `200` |
| S18 | front construit dans l'image (`npm run build`, `build.sourcemap` à `false` par défaut) et servi depuis `dist/` par Caddy, repli `index.html` ; pas de service Vite en prod | `dist/` : `index.html`, `favicon.svg`, `assets/*.js|css`, 0 fichier `.map` ; `/` et `/products` → `200 text/html` |

Autres contrôles : login → `set-cookie: BEARER=…; Max-Age=3600; path=/; secure; httponly; samesite=strict` ; `/api/me` avec le seul cookie → `200` ; HTTP → `308` vers HTTPS ; après `restart` et après reconstruction de l'image, le compte et les clés JWT sont conservés (ancien cookie toujours accepté) ; `pg_dump` puis restauration → login `200`. Limites : secrets en variables d'environnement (visibles par `docker inspect` sur l'hôte) ; l'en-tête `Link` des erreurs API pointe encore vers `/api/docs.jsonld` (qui répond `404`) ; HTTPS réel (Let's Encrypt) non testé, faute de mise en ligne.

## Contrôles conformes

- **Contrôle d'accès** : 30 opérations testées en anonyme, user et admin, aucun écart. Anonyme → `401` partout sauf `/api` et `/api/docs*`. Écriture produit et catégorie → admin seul. `ADJUSTMENT` → admin seul (stock inchangé après le `403`). `PUT`/`DELETE` sur mouvement et catégorie, toute écriture sur `User` → `405`. `/api/users` → admin seul.
- **Mass assignment** : `quantity`, `delta`, `user`, `id`, `createdAt`, `updatedAt`, `@id` ignorés ; objets imbriqués refusés (`422`) ; `user` d'un mouvement = l'appelant.
- **JWT** : jeton expiré, signature altérée, `alg: none`, payload modifié, confusion RS256/HS256, jeton sans `exp`, utilisateur inexistant → tous `401`. Les rôles sont relus en base : un jeton valide annonçant `ROLE_ADMIN` pour `user@test.fr` → `403`.
- **Validation** : bornes, longueurs (10 000 caractères → `422`), types, IRI d'une autre ressource (`422`), filtres de requête (`itemsPerPage`/`pagination` ignorés, `page` invalide → `400`), formats (`415` sur un mauvais `Content-Type`).
- **Login** : pas d'énumération d'emails (même message, même temps de réponse).
- **Docker** : ports sur `127.0.0.1` uniquement, Postgres non publié, réseau `db` interne (backend et Adminer seuls), aucun processus applicatif en root, API d'admin Caddy (2019) non joignable hors du conteneur.
- **Dépendances** : `composer audit` → aucune vulnérabilité ; `npm audit` → 0 vulnérabilité.
- **Front** : aucun vecteur XSS ; l'UI admin est masquée côté front mais toutes les décisions de droits sont prises par l'API ; un `401` renvoie au login ; `frontend/.env` ne contient que l'URL publique de l'API.

## Non vérifié

- Certificat Let's Encrypt sur un vrai domaine (prod testée sur `localhost` seulement, CA interne de Caddy).
- S13 dans un vrai navigateur.
- Limitation de tentatives propre à Adminer.

## Audit n°2 (après tâche 12)

Date : 2026-12-10. Périmètre : stack de dev et prod locale (`compose.prod.yaml`, `SERVER_NAME=localhost`) après le passage du JWT en cookie et l'image de prod. Méthode : lecture du code et de la configuration, `curl` sur les deux stacks.

| # | Constat | Gravité | Statut |
|---|---|---|---|
| N1 | Prod : aucun en-tête de sécurité (HSTS, `nosniff`, anti-iframe, `Referrer-Policy`, CSP) | Mineur | Corrigé |
| N2 | Prod : la redirection HTTP → HTTPS automatique de Caddy (port 80) renvoie `Server: Caddy` | Info | Corrigé |
| N3 | `app:create-admin` : aucune règle sur le mot de passe (un caractère suffit) | Mineur | Corrigé |
| N4 | `app:create-admin` : `Admin@x.fr` et `admin@x.fr` créent deux comptes distincts | Mineur | Corrigé |
| N5 | API d'admin Caddy sur `localhost:2019` dans le conteneur | Info | Accepté |
| N6 | Dev : le proxy Vite renvoie `Access-Control-Allow-Origin` pour toute origine `localhost` | Mineur | Corrigé |
| N7 | Derrière un reverse proxy, le throttling du login voit une seule IP | Mineur | Documenté |
| O1 | Pas de révocation du JWT après logout (copie valable jusqu'à expiration, 1 h) | Info | Corrigé |
| O2 | Secrets en variables d'environnement visibles par `docker inspect` ; `backend/.env` de dev copié dans l'image mais surchargé | Info | Accepté |

- **N1** : `docker/prod/Caddyfile` ajoute sur tout le site `Strict-Transport-Security "max-age=31536000"`, `X-Content-Type-Options nosniff`, `X-Frame-Options DENY`, `Referrer-Policy same-origin` et `Content-Security-Policy "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'"`. Pour se passer de `unsafe-inline`, les 4 `style={{ whiteSpace: 'pre-line' }}` du front deviennent la classe `.error` ; `dist/index.html` et les assets ne contiennent ni script ni style inline. Vérifié : les 5 en-têtes sur `https://localhost/` et `/api/me`.
- **N2** : bloc `http://{$SERVER_NAME}` explicite (`header -Server`, `redir … 308`), qui remplace la redirection automatique pour ce nom (pas de doublon). Vérifié : `http://localhost/products` → `308`, `Location: https://localhost/products`, sans `Server`.
- **N3** : mot de passe `trim` puis 12 caractères minimum, sinon « Mot de passe trop court : 12 caractères minimum. ». Tests unitaires ; en prod, mot de passe court refusé, valide accepté.
- **N4** : email `mb_strtolower(trim())` avant la recherche de doublon et l'enregistrement. Tests unitaires ; en prod, `BOSS@prod.test` refusé après ` Boss@Prod.Test ` (enregistré `boss@prod.test`).
- **N5** : non joignable hors du conteneur (`curl localhost:2019` depuis l'hôte échoue) ; `admin off` casserait le healthcheck de l'image FrankenPHP (`curl http://localhost:2019/metrics`).
- **N6** : `server.cors: false` dans `frontend/vite.config.ts`. Vérifié : preflight `OPTIONS :5173/api/categories` avec `Origin: http://localhost:3000` → sans `Access-Control-Allow-Origin`.
- **N7** : README (« Déploiement ») : définir `SYMFONY_TRUSTED_PROXIES` derrière un reverse proxy ou un load balancer.
- **O1** : `blocklist_token` de Lexik (claim `jti`, liste dans `cache.app`) ; `POST /api/logout` y ajoute le token présenté (`AuthController`). Tests unitaires ; via `http://localhost:5173/api` : `/api/me` avec `Authorization: Bearer` → `200`, logout → `204`, même token → `401` ; logout sans token ou avec un token bidon → `204` ; nouveau login → `200`. Limite : liste sur le disque du conteneur, perdue si le conteneur est recréé ou le pool vidé (README, « Limites connues »).
- **Logout** (constaté au passage) : `POST /api/logout` avec un cookie `BEARER` invalide ou expiré répondait `401` sans effacer le cookie. Firewall `logout` (`^/api/logout$`, `security: false`) avant `api` : toujours `204` et `Set-Cookie: BEARER=deleted`, en dev comme en prod.
- **Image** : extension `zip` retirée (inutile sans Composer) ; `backend/src/DataFixtures` exclu par `.dockerignore` (identifiants de dev en dur, bundle absent en prod). `cache:warmup` au build et démarrage du conteneur vérifiés.

Conclusion : aucun constat critique ni important ; correctifs du premier audit confirmés.

## CSP et Ant Design (tâche 13)

Date : 2026-12-10. Le front passe à Ant Design 6, dont le CSS-in-JS (`@ant-design/cssinjs`) crée des éléments `<style>` à l'exécution. La CSP `default-src 'self'` les bloque : sans changement, l'interface s'afficherait sans styles.

| # | Constat | Gravité | Statut |
|---|---|---|---|
| N8 | CSP de prod : `style-src 'self' 'unsafe-inline'` pour les styles injectés par Ant Design | Info | Accepté (limite) |

- **Pistes officielles examinées** (antd 6.7.3) : le mode `theme.zeroRuntime` avec `antd/dist/antd.css` (ou un CSS généré au build par `@ant-design/static-style-extract`) supprime les styles des composants à l'exécution, mais pas tout : `useCacheToken` de `@ant-design/cssinjs` injecte toujours un `<style>` avec les variables CSS du thème (`theme.ts`), et `@ant-design/icons` le sien. La CSP serait donc encore violée, et `antd.css` pèse 1 Mo. Autoriser ces `<style>` par empreinte (`'sha256-…'`) casserait à chaque changement de thème ou mise à jour d'antd ; un `nonce` demande un rendu serveur de `index.html` (servi ici en fichier statique).
- **Choix** : `style-src 'self' 'unsafe-inline'` dans `docker/prod/Caddyfile`, le reste de la CSP inchangé. Les **scripts restent sans inline** (`script-src` hérite de `default-src 'self'`) : une injection HTML ne peut toujours pas exécuter de JavaScript. Le risque restant est l'injection de CSS (mise en forme trompeuse, fuite de données par sélecteurs CSS), faible ici : React échappe tout texte affiché et aucune donnée n'est rendue en HTML brut.
- **Pour s'en passer** : rendre `index.html` côté serveur avec un `nonce` par requête (`ConfigProvider csp={{ nonce }}`), ou quitter le CSS-in-JS.
