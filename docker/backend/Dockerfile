FROM dunglas/frankenphp:1-php8.5
ARG UID=1000
ARG GID=1000
RUN install-php-extensions pdo_pgsql intl zip \
 && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
 && groupadd -o -g "$GID" app && useradd -o -m -u "$UID" -g "$GID" app \
 && chown -R app:app /app /data/caddy /config/caddy
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
USER app
COPY --chmod=755 entrypoint.sh /usr/local/bin/app-entrypoint
ENTRYPOINT ["app-entrypoint"]
# Redéclarer ENTRYPOINT efface le CMD hérité de l'image de base
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
