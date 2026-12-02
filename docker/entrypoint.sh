#!/bin/sh
# Container entrypoint: wait for MySQL, optionally migrate/fixtures, then serve.
set -eu

cd /app

wait_for_db() {
    echo "[entrypoint] waiting for the database..."
    i=0
    until php bin/console dbal:run-sql "SELECT 1" >/dev/null 2>&1; do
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

        # Base dédiée aux tests fonctionnels (voir INSTALL.md).
        php bin/console doctrine:database:create --env=test --if-not-exists --no-interaction >/dev/null 2>&1 || true
        php bin/console doctrine:migrations:migrate -n --env=test --no-interaction \
            || echo "[entrypoint] test database migration skipped" >&2
    fi
    if [ "${LOAD_FIXTURES:-0}" = "1" ]; then
        # Les fixtures ne sont chargées que sur une base vide : un redémarrage ne
        # doit pas effacer les données saisies dans le back-office.
        count_rows() {
            php bin/console dbal:run-sql "SELECT COUNT(*) FROM site" --no-interaction 2>/dev/null \
                | grep -oE '[0-9]+' | head -1 || echo 0
        }

        wait_for_db
        rows=$(count_rows)
        if [ "${rows:-0}" = "0" ]; then
            # Les fixtures viennent d'un bundle dev : on charge avec le noyau dev
            # (même DATABASE_URL), sans quoi la commande n'existe pas en prod.
            php bin/console doctrine:fixtures:load -n --env=dev --no-interaction \
                || echo "[entrypoint] fixtures skipped (see logs above)" >&2
        else
            echo "[entrypoint] fixtures déjà chargées ($rows site(s)), rien à faire"
        fi

        test_rows=$(php bin/console dbal:run-sql "SELECT COUNT(*) FROM site" --env=test --no-interaction 2>/dev/null | grep -oE '[0-9]+' | head -1 || echo 0)
        if [ "${test_rows:-0}" = "0" ]; then
            php bin/console doctrine:fixtures:load -n --env=test --no-interaction \
                || echo "[entrypoint] test fixtures skipped" >&2
        fi
    fi
fi

# En production, on compile une fois pour toutes : caches Twig/Doctrine et
# assets AssetMapper (servis ensuite comme fichiers statiques par le routeur).
if [ "${APP_ENV:-dev}" = "prod" ]; then
    echo "[entrypoint] compilation de la production..."
    php bin/console cache:clear --no-warmup --no-interaction >/dev/null 2>&1 || true
    php bin/console cache:warmup --no-interaction || echo "[entrypoint] warmup skipped" >&2
    php bin/console asset-map:compile --no-interaction || echo "[entrypoint] asset-map skipped" >&2
fi

# variables_order=EGPCS : le serveur intégré n'expose pas les variables
# d'environnement dans $_SERVER, or le runtime Symfony y lit APP_DEBUG.
exec php -d variables_order=EGPCS -S 0.0.0.0:8000 -t /app/public /usr/local/share/php-router.php
