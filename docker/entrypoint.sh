#!/bin/sh
# Container entrypoint: wait for MySQL, optionally migrate/fixtures, then serve.
set -eu

cd /app

wait_for_db() {
    echo "[entrypoint] waiting for the database..."
    i=0
    until php bin/console doctrine:query:sql "SELECT 1" >/dev/null 2>&1; do
        i=$((i + 1))
        if [ "$i" -gt 60 ]; then
            echo "[entrypoint] database unreachable after 120s" >&2
            return 1
        fi
        sleep 2
    done
    echo "[entrypoint] database ready"
}

if [ -f composer.json ] && [ ! -d vendor ]; then
    echo "[entrypoint] vendor/ missing, installing Composer dependencies..."
    composer install --no-interaction --prefer-dist --no-progress \
        || echo "[entrypoint] composer install failed (see logs above)" >&2
fi

if [ -f bin/console ]; then
    if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
        wait_for_db && php bin/console doctrine:migrations:migrate -n --no-interaction \
            || echo "[entrypoint] migrations skipped (see logs above)" >&2
    fi
    if [ "${LOAD_FIXTURES:-0}" = "1" ]; then
        wait_for_db && php bin/console doctrine:fixtures:load -n --no-interaction \
            || echo "[entrypoint] fixtures skipped (see logs above)" >&2
    fi
fi

exec php -S 0.0.0.0:8000 -t /app/public /usr/local/share/php-router.php
