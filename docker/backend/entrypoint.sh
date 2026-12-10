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
    # Ne jamais recharger sur une base non vide : fixtures:load purge les tables.
    if [ "$n" -eq 0 ]; then
        php bin/console doctrine:fixtures:load -n
    fi
fi

exec "$@"
