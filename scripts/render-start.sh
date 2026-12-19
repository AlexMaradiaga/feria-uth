#!/bin/sh
set -eu

APP_URL=${APP_URL:-${RENDER_EXTERNAL_URL:-}}
export APP_URL
case "$APP_URL" in
    https://?*) ;;
    *) echo 'Configura APP_URL con la URL HTTPS del servicio.' >&2; exit 1 ;;
esac

if [ "${RENDER:-}" = true ]; then
    # Render termina TLS en el balanceador. Solo se confía en el esquema reenviado.
    export FERIA_PROXIES_HTTPS="${FERIA_PROXIES_HTTPS:-*}"
fi

: "${APP_KEY:?Configura APP_KEY en Render.}"
: "${FERIA_FINGERPRINT_KEY:?Configura FERIA_FINGERPRINT_KEY en Render.}"
case "${DB_CONNECTION:-}" in
    libsql)
        : "${DB_AUTH_TOKEN:?Configura el token de Turso.}"
        case "${DB_SYNC_URL:-}" in
            libsql://?*) ;;
            *) echo 'Configura DB_SYNC_URL con la URL libsql:// de Turso.' >&2; exit 1 ;;
        esac
        if [ -n "${DB_DATABASE:-}" ]; then
            echo 'Omite DB_DATABASE para conectar directamente a Turso.' >&2
            exit 1
        fi ;;
    mysql)
        : "${DB_HOST:?Configura el host MySQL.}"
        : "${DB_DATABASE:?Configura la base MySQL.}"
        : "${DB_USERNAME:?Configura la cuenta MySQL.}"
        : "${DB_PASSWORD:?Configura la contraseña de la cuenta MySQL.}" ;;
    *) echo 'DB_CONNECTION debe ser libsql o mysql.' >&2; exit 1 ;;
esac

php scripts/render-check.php

port=${PORT:-10000}
case "$port" in
    ''|*[!0-9]*) echo 'PORT debe ser numérico.' >&2; exit 1 ;;
esac
printf 'Listen %s\n' "$port" > /etc/apache2/ports.conf
cat > /etc/apache2/sites-available/000-default.conf <<EOF
<VirtualHost *:$port>
    DocumentRoot /var/www/html/public
    <Directory /var/www/html/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    AddType application/manifest+json .webmanifest
    ErrorLog /dev/stderr
    LogFormat "%h %l %u %t \"%r\" %>s %b \"%{Referer}i\" \"%{User-Agent}i\" duration_us=%D" timed
    CustomLog /dev/stdout timed
</VirtualHost>
EOF

exec apache2-foreground
