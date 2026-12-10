#!/bin/sh
set -e

# Ni composer install ni fixtures en prod : dépendances dans l'image, comptes créés par app:create-admin.
if [ "$1" = frankenphp ]; then
    # clés dans le volume jwt, générées une seule fois (JWT_PASSPHRASE ne doit plus changer ensuite)
    php bin/console lexik:jwt:generate-keypair --skip-if-exists
    chmod 600 config/jwt/private.pem
    chmod 644 config/jwt/public.pem
    php bin/console doctrine:migrations:migrate -n --allow-no-migration
fi

exec "$@"
