# Image de production : docker compose -f compose.prod.yaml build (contexte = racine du dépôt)

FROM node:24-alpine AS front
WORKDIR /front
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
# vite build ne produit pas de source maps par défaut (build.sourcemap: false)
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
# extensions (pdo_pgsql, intl...) présentes dans l'image finale, pas dans celle de Composer
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY backend/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction

FROM dunglas/frankenphp:1-php8.5
RUN install-php-extensions pdo_pgsql intl \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && echo "expose_php = Off" > "$PHP_INI_DIR/conf.d/zz-prod.ini" \
 && useradd -m app
ENV APP_ENV=prod APP_DEBUG=0
WORKDIR /app
COPY --from=vendor /app ./
COPY --from=front /front/dist ./dist
COPY docker/prod/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/prod/entrypoint.sh /usr/local/bin/app-entrypoint
# code en lecture seule pour app : seuls var/ (cache, logs), config/jwt (clés) et les données Caddy lui appartiennent
RUN php bin/console cache:warmup \
 && mkdir -p config/jwt \
 && chown -R app:app var config/jwt /data/caddy /config/caddy
# ports 80/443 sans root : Docker autorise les ports < 1024 dans le conteneur (net.ipv4.ip_unprivileged_port_start=0)
USER app
ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
