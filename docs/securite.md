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
| S5 | Mode debug : traces, chemins et SQL dans les réponses d'erreur | Critique en prod | Accepté en dev |
| S6 | Secrets de dev versionnés (`JWT_PASSPHRASE`, `APP_SECRET` de `.env.dev`) | Important en prod | Accepté en dev |
| S7 | Base : l'application se connecte en superutilisateur Postgres | Important en prod | Accepté en dev |
| S8 | Adminer : `latest`, identifiants par défaut `stock`/`stock` sans `.env` | Important en prod | Accepté en dev |
| S9 | Image backend dev : `php.ini-development`, `X-Powered-By`, dépendances dev | Important en prod | Accepté en dev |
| S10 | Documentation OpenAPI/Swagger publique | Mineur | Accepté en dev |
| S11 | SKU ou nom composé uniquement d'espaces accepté | Mineur | Corrigé |
| S12 | Regex du prix : `$` accepte un retour à la ligne final | Mineur | Corrigé |
| S13 | Front : `id` de l'URL inséré tel quel dans le chemin de l'API | Mineur | Corrigé |
| S14 | Reproductibilité : images non épinglées, `npm install` au lieu de `npm ci` | Mineur | Corrigé (Adminer, `npm ci`) |
| S15 | Jeton en `localStorage`, pas de révocation (TTL 1 h) | Mineur | Accepté |
| S16 | CORS : tout port de `localhost`/`127.0.0.1` autorisé | Mineur | Accepté en dev |
| S17 | L'email de l'auteur d'un mouvement est visible de tout utilisateur connecté | Info | Accepté (voulu) |
| S18 | Serveur de dev Vite : sources et source maps servies sur 5173 | Info | Accepté en dev |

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

### S5 — Mode debug actif (critique en prod, accepté en dev)

- **Preuve** : `backend/.env:18` `APP_ENV=dev` ; `bin/console about` → `Debug true`. Les réponses 400, 403, 404, 409, 415, 500 contiennent `"trace":[{"file":"/app/vendor/..."}]` ; les 500 contiennent la requête SQL ; en-têtes `X-Debug-Exception` et `X-Debug-Exception-File`.
- **Correctif prod** : `APP_ENV=prod`, `APP_DEBUG=0`, `composer dump-env prod`.

### S6 — Secrets de dev versionnés (important en prod, accepté en dev)

- **Preuve** : `backend/.env:46` `JWT_PASSPHRASE=…` et `backend/.env.dev:3` `APP_SECRET=…`, versionnés depuis `07401bf`. `backend/.env:19` `APP_SECRET=` vide. Les clés `.pem` n'ont jamais été commitées (ignorées, générées au démarrage, `600`/`644`).
- **Impact** : la passphrase ne protège plus la clé privée ; quiconque obtient `private.pem` peut signer un jeton pour n'importe quel compte.
- **Correctif prod** : passphrase et `APP_SECRET` fournis par l'environnement ou `secrets:set`, nouvelle paire de clés.

### S7 — Connexion à la base en superutilisateur (important en prod, accepté en dev)

- **Preuve** : `select rolname, rolsuper from pg_roles where rolname = current_user` → `stock|t` ; `DATABASE_URL` utilise ce compte (`compose.yaml`).
- **Impact** : une injection SQL (aucune trouvée) ou un accès Adminer donnerait le contrôle total de Postgres.
- **Correctif prod** : un rôle applicatif sans `SUPERUSER`, propriétaire du seul schéma.

### S8 — Adminer (important en prod, accepté en dev)

- **Preuve** : image `adminer` sans tag (`latest`) ; sans `.env`, identifiants `stock`/`stock` (`compose.yaml`, `.env.example`) ; publié sur `127.0.0.1:8081` ; `X-Powered-By: PHP/…`.
- **Impact** : un processus local qui devine `stock`/`stock` obtient un superutilisateur sur la base.
- **Correctif prod** : pas d'Adminer (ex. `profiles: [dev]`), mot de passe non trivial ; en dev, épingler une version.

### S9 — Image backend de dev (important en prod, accepté en dev)

- **Preuve** : `docker/backend/Dockerfile` copie `php.ini-development` (`display_errors=1`, `expose_php=1` → `X-Powered-By: PHP/8.5.13`) ; `entrypoint.sh` lance `composer install` sans `--no-dev` ; le code est monté (`./backend:/app`).
- **Correctif prod** : image dédiée (code copié, `composer install --no-dev`, `php.ini-production`, `APP_ENV=prod`).

### S10 — Documentation API publique (mineur)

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

### S15 — Jeton en `localStorage`, pas de révocation (mineur, accepté)

- Jeton RS256, TTL 3600 s ; un jeton reste valable jusqu'à expiration. Lisible par une éventuelle XSS : aucune trouvée (pas de `dangerouslySetInnerHTML`, `innerHTML`, `eval` ; tout passe par JSX). Choix du plan, conservé.

### S16 — CORS (mineur, accepté en dev)

- `CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$'` : regex ancrée, origines hostiles refusées (`evil.com`, `localhost.evil.com`, `127.0.0.1.evil.com:5173`, `null`, `evil.localhost`). Pas de `allow_credentials` (jeton Bearer, pas de cookie). En prod : l'origine exacte du front.

### S17 — Email des auteurs visible (info, voulu)

- `GET /api/stock_movements` en `ROLE_USER` renvoie `user.email` de chaque auteur (groupe `movement:read`), alors que `/api/users` est réservé à l'admin. Nécessaire pour l'historique.

### S18 — Serveur de dev Vite (info, accepté en dev)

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

Limites restantes notées : `NotBlank(normalizer: 'trim')` valide sans nettoyer (`" ABC-1 "` est stocké tel quel) ; deux entrées concurrentes peuvent encore dépasser la borne de S1 et donner un 500 (pas de verrou, raccourci déjà documenté) ; ids de 1 000 000 000 à 2 147 483 647 injoignables (sans portée réelle).

## Contrôles conformes

- **Contrôle d'accès** : 30 opérations testées en anonyme, user et admin, aucun écart. Anonyme → `401` partout sauf `/api` et `/api/docs*`. Écriture produit et catégorie → admin seul. `ADJUSTMENT` → admin seul (stock inchangé après le `403`). `PUT`/`DELETE` sur mouvement et catégorie, toute écriture sur `User` → `405`. `/api/users` → admin seul.
- **Mass assignment** : `quantity`, `delta`, `user`, `id`, `createdAt`, `updatedAt`, `@id` ignorés ; objets imbriqués refusés (`422`) ; `user` d'un mouvement = l'appelant.
- **JWT** : jeton expiré, signature altérée, `alg: none`, payload modifié, confusion RS256/HS256, jeton sans `exp`, utilisateur inexistant → tous `401`. Les rôles sont relus en base : un jeton valide annonçant `ROLE_ADMIN` pour `user@test.fr` → `403`.
- **Validation** : bornes, longueurs (10 000 caractères → `422`), types, IRI d'une autre ressource (`422`), filtres de requête (`itemsPerPage`/`pagination` ignorés, `page` invalide → `400`), formats (`415` sur un mauvais `Content-Type`).
- **Login** : pas d'énumération d'emails (même message, même temps de réponse).
- **Docker** : ports sur `127.0.0.1` uniquement, Postgres non publié, réseau `db` interne (backend et Adminer seuls), aucun processus applicatif en root, API d'admin Caddy (2019) non joignable hors du conteneur.
- **Dépendances** : `composer audit` → aucune vulnérabilité ; `npm audit` → 0 vulnérabilité.
- **Front** : aucun vecteur XSS ; l'UI admin est masquée côté front mais toutes les décisions de droits sont prises par l'API ; un `401` vide le jeton et renvoie au login ; `frontend/.env` ne contient que l'URL publique de l'API.

## Non vérifié

- Comportement réel en `APP_ENV=prod` (disparition des traces et du SQL) : non lancé, pour ne pas écrire de cache prod.
- S13 dans un vrai navigateur.
- Limitation de tentatives propre à Adminer.
