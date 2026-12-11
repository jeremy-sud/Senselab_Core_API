#!/bin/sh
# Otorga privilegios al usuario configurado vía MYSQL_USER sin credenciales literales en Git.
set -eu

if [ -n "${MYSQL_USER:-}" ] && [ -n "${MYSQL_ROOT_PASSWORD:-}" ]; then
    mysql -u root -p"${MYSQL_ROOT_PASSWORD}" <<-EOSQL
        GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE:-api_db}\`.* TO '${MYSQL_USER}'@'%';
        GRANT ALL PRIVILEGES ON \`senselab_landlord_testing\`.* TO '${MYSQL_USER}'@'%';
        FLUSH PRIVILEGES;
EOSQL
fi
