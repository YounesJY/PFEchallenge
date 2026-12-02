#!/bin/bash
# Exécuté une seule fois, à l'initialisation du volume MySQL.
# Crée la base des tests fonctionnels et donne les droits à l'utilisateur
# applicatif (voir .env.test : `mediatheque_test`).
set -eu

TEST_DATABASE="${MYSQL_DATABASE:-mediatheque}_test"

mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${TEST_DATABASE}\`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${TEST_DATABASE}\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL

echo "[mysql-init] base de test ${TEST_DATABASE} prête pour ${MYSQL_USER}"
