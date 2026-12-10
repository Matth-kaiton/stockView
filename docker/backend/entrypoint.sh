#!/bin/sh
set -e

# Préparation seulement au lancement du serveur : `docker compose run --rm backend <cmd>` ne doit ni migrer ni charger de fixtures.
if [ "$1" = frankenphp ]; then
    composer install --no-interaction
    php bin/console lexik:jwt:generate-keypair --skip-if-exists
    # generate-keypair crée les clés en 0666
    chmod 600 config/jwt/private.pem
    chmod 644 config/jwt/public.pem
    php bin/console doctrine:migrations:migrate -n

    n=$(php bin/console dbal:run-sql 'SELECT count(*) AS n FROM "user"' | grep -oE '^ *[0-9]+ *$' | tr -d ' ')
    case "$n" in
        ''|*[!0-9]*) echo "entrypoint: impossible de compter les utilisateurs (obtenu: '$n')" >&2; exit 1 ;;
    esac
    # Fixtures (admin@test.fr / admin) seulement en dev ; APP_ENV résolu comme le fait Symfony (environnement, .env, .env.local).
    app_env=$(php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); echo $_SERVER["APP_ENV"];')
    # Ne jamais recharger sur une base non vide : fixtures:load purge les tables.
    if [ "$app_env" = dev ] && [ "$n" -eq 0 ]; then
        php bin/console doctrine:fixtures:load -n
    elif [ "$n" -eq 0 ]; then
        echo "entrypoint: base vide et APP_ENV=$app_env : aucune donnée de démo chargée, créez les comptes vous-même" >&2
    fi
fi

exec "$@"
