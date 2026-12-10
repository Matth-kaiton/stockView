# stockView — gestion de stock

## Prérequis

Docker avec Compose. Rien d'autre : PHP, Composer, Node et la base tournent dans des conteneurs.

## Lancer le projet

```sh
docker compose up --build
```

Au démarrage, le backend installe les dépendances Composer, génère les clés JWT si elles manquent, applique les migrations et charge les données de démo (2 comptes, 4 catégories, 30 produits avec leurs mouvements) **seulement si `APP_ENV` vaut `dev` et que la base ne contient aucun utilisateur** : un redémarrage ne touche pas aux données, et une base hors dev ne reçoit jamais les comptes de test. Pour repartir de zéro : `docker compose down -v` (supprime la base), puis `docker compose up --build`.

Aucun `.env` n'est nécessaire : compose a des valeurs de dev par défaut. Pour les surcharger (identifiants Postgres, `UID`/`GID` si votre utilisateur n'est pas 1000), copiez `.env.example` en `.env`. Changer `POSTGRES_*` après la première initialisation de la base exige `docker compose down -v`.

| Service | URL |
|---|---|
| API | http://localhost:8000/api |
| Swagger UI | http://localhost:8000/api (dans un navigateur) |
| Adminer | http://localhost:8081 (serveur `database`) |
| Front (Vite, React) | http://localhost:5173 |

Les ports ne sont publiés que sur `127.0.0.1`. PostgreSQL n'est pas publié sur l'hôte et vit sur un réseau Docker interne (`db`) : seuls le backend et Adminer y accèdent.

## Authentification

L'API est protégée par JWT. Seules la documentation (`/api`, `/api/docs*`) et la connexion sont publiques ; sans token, les autres routes `/api/*` répondent `401`.

```sh
curl -X POST http://localhost:8000/api/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"<email>","password":"<mot de passe>"}'
# → {"token":"..."}
```

Comptes de test, créés par les fixtures :

| Email | Mot de passe | Rôle |
|---|---|---|
| `admin@test.fr` | `admin` | `ROLE_ADMIN` |
| `user@test.fr` | `user` | `ROLE_USER` |

Après 5 tentatives de connexion ratées en une minute pour un même email depuis une même IP (25 par IP tous emails confondus), `/api/login` répond `401` avec `"Too many failed login attempts, please try again in 1 minute."`, même avec le bon mot de passe ; en dev, `docker compose exec backend php bin/console cache:pool:clear cache.rate_limiter` lève le blocage.

Le token s'envoie dans l'en-tête `Authorization: Bearer <token>`. Dans Swagger UI, bouton **Authorize** : collez le token seul, Swagger ajoute lui-même le préfixe `Bearer`.

Les clés de signature (`backend/config/jwt/*.pem`) ne sont pas versionnées ; le démarrage du backend les génère si elles manquent.

## Ressources de l'API

Format JSON-LD : une collection renvoie ses éléments dans `member` et leur nombre dans `totalItems`. Toutes ces routes exigent un token (`401` sinon) ; une opération réservée à l'admin répond `403` à un simple utilisateur.

| Ressource | Lecture (ROLE_USER) | Écriture |
|---|---|---|
| `/api/categories` | `GET` liste et détail | `POST`, `PATCH` : admin. Pas de suppression |
| `/api/products` | `GET` liste et détail | `POST`, `PATCH`, `DELETE` : admin |
| `/api/stock_movements` | `GET` liste et détail | `POST` : `IN`/`OUT` pour tout utilisateur connecté, `ADJUSTMENT` admin uniquement. Ni modification ni suppression |
| `/api/products/{id}/stock_movements` | `GET` : historique d'un produit, du plus récent au plus ancien | — |
| `/api/users` | `GET` liste et détail : admin uniquement | — |

- Le nom d'une catégorie est unique et stocké en minuscules, sans espaces autour (`" Informatique "` devient `"informatique"`).
- La liste des produits se filtre sur l'archivage : `GET /api/products?archived=false` (ou `true`). Sans paramètre, elle renvoie tous les produits.
- Le stock d'un produit (`quantity`) est en lecture seule : il ne change que par un mouvement.
- Mouvement (`POST /api/stock_movements` avec `product`, `type`, `quantity`, `reason`) : `IN` ajoute, `OUT` retire, `ADJUSTMENT` fixe le stock à `quantity`. Le serveur renseigne `user` (l'appelant) et `delta` (variation réelle du stock).
- Réponses `422` : stock insuffisant pour une sortie, quantité négative (ou nulle pour `IN`/`OUT`), motif manquant pour un ajustement, produit archivé. `403` : ajustement par un non-admin (la validation passe avant : un ajustement invalide répond `422` même à un non-admin).
- Réponse `422` aussi pour une quantité ou un seuil d'alerte au-delà de 2147483647, ou un mouvement qui porterait le stock au-delà de cette limite.
- Réponse `409` : suppression d'un produit qui a des mouvements de stock (l'archiver à la place). Un produit sans mouvement reste supprimable par un admin.
- Le prix est une chaîne décimale à deux chiffres après la virgule au plus (`"12.50"`).
- Un identifiant d'URL non numérique ou de plus de 9 chiffres (`/api/products/63abc`) répond `404`.

## Utiliser le front

Ouvrir http://localhost:5173 et se connecter avec un compte de test (`admin@test.fr`/`admin` ou `user@test.fr`/`user`). Sans token, toute page renvoie vers `/login`. Le bouton « Déconnexion », en haut de chaque page, efface le token et ramène au login.

- `/products` : liste des produits (SKU, nom, catégorie, quantité). Stock à 0 en rouge, sous le seuil d'alerte en orange. Les archivés sont masqués ; la case « Afficher les archivés » les montre. Seule la 1re page (30 produits) est chargée.
- `/products/{id}` : détail du produit, historique des 30 derniers mouvements (date, type et variation, motif, utilisateur) et formulaire de mouvement : entrée ou sortie pour tous, ajustement (quantité réelle, motif obligatoire) pour l'admin. Masqué pour un produit archivé.
- L'admin voit en plus les liens « Nouveau produit », « Catégories » et « Modifier ».
- Pages admin (un user est renvoyé vers `/products`) : `/products/new` et `/products/{id}/edit` (formulaire produit, sans quantité : le stock ne change que par mouvement ; décocher « Archivé » désarchive), `/categories` (liste, ajout, renommage ; pas de suppression). Les 30 premières catégories seulement sont chargées.

## Commandes backend

Toujours via le conteneur, depuis la racine du dépôt :

```sh
docker compose run --rm backend php bin/console <commande>   # avec la base
docker compose run --rm --no-deps backend composer <commande>  # sans la base
docker compose run --rm --no-deps backend vendor/bin/phpunit
docker compose run --rm backend php bin/console doctrine:fixtures:load -n  # recharge les données de démo : VIDE d'abord toutes les tables
```

Si la stack tourne déjà, `docker compose exec backend <commande>` fonctionne aussi.

## Commandes frontend

Le front (`frontend/`, Vite + React + TypeScript) tourne dans le conteneur `frontend` : à chaque démarrage il lance `npm ci` (installation exacte selon `package-lock.json`) puis le serveur Vite avec rechargement à chaud. L'URL de l'API est dans `frontend/.env` (`VITE_API_URL`).

```sh
docker compose run --rm --no-deps frontend npm <commande>   # ex. npm install <paquet>
docker compose run --rm --no-deps frontend npm run build
docker compose run --rm --no-deps frontend npm run lint
```

Si la stack tourne déjà, `docker compose exec frontend <commande>` fonctionne aussi.
