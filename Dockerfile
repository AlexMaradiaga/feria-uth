FROM node:24-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --include=dev --no-audit --no-fund
COPY vite.config.js ./
COPY resources/ resources/
COPY app/ app/
COPY public/ public/
ARG FERIA_OBFUSCATE_FRONTEND=0
RUN npm run build

FROM php:8.4-apache-trixie
WORKDIR /var/www/html

# PHP 8.4 NTS, Linux x86_64. Keep the release and checksum together.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends ca-certificates curl unzip libonig-dev libsqlite3-dev libzip-dev; \
    for module in mbstring pdo_mysql pdo_sqlite sqlite3 zip; do \
        php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$module" || docker-php-ext-install -j"$(nproc)" "$module"; \
    done; \
    release=turso-php-extension-v1.7.1; \
    asset="libsql_php-${release}-php-8.4-nts-x86_64-unknown-linux-gnu.tar.gz"; \
    curl --fail --silent --show-error --location "https://github.com/tursodatabase/turso-client-php/releases/download/${release}/${asset}" -o /tmp/libsql.tar.gz; \
    echo 'cb7ca6b2d14cc7839f3efb12f0bb048535ea5948e366a12b36590d3b134c8330  /tmp/libsql.tar.gz' | sha256sum -c -; \
    tar -xzf /tmp/libsql.tar.gz -C /tmp; \
    extension="$(find /tmp -name liblibsql_php.so -print -quit)"; \
    test -n "$extension"; \
    install -m 0644 "$extension" "$(php-config --extension-dir)/libsql_php.so"; \
    docker-php-ext-enable libsql_php; \
    php --ri libsql_php; \
    a2enmod rewrite; \
    rm -rf /var/lib/apt/lists/* /tmp/libsql.tar.gz

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY artisan composer.json composer.lock ./
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY resources/ resources/
COPY routes/ routes/
COPY scripts/render-start.sh scripts/render-check.php scripts/fix-libsql-decoder.php scripts/
COPY --from=frontend /app/public/build /var/www/html/public/build
RUN set -eux; \
    chmod a+rx /var/www/html; \
    chmod -R a+rX app bootstrap config database public resources routes scripts; \
    chmod a+r artisan composer.json composer.lock; \
    mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs; \
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --optimize-autoloader; \
    chown -R www-data:www-data bootstrap/cache storage; \
    chmod 0755 scripts/render-start.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    HASH_DRIVER=argon2id \
    DB_CONNECTION=libsql \
    SESSION_DRIVER=database \
    SESSION_ENCRYPT=true \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning

EXPOSE 10000
CMD ["./scripts/render-start.sh"]
