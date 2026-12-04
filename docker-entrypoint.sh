#!/bin/bash
set -e

if [ -z "${DATABASE_URL:-}" ] && [ -z "${MYSQL_URL:-}" ] && [ -z "${JAWSDB_URL:-}" ] && [ -z "${CLEARDB_DATABASE_URL:-}" ] && [ -z "${DB_HOST:-}" ] && [ -z "${MYSQL_HOST:-}" ] && [ -z "${MYSQLHOST:-}" ]; then
    echo "[HotelMS] Starting built-in ephemeral MariaDB for preview/demo..."
    mkdir -p /var/run/mysqld
    chown -R mysql:mysql /var/run/mysqld /var/lib/mysql

    mysqld --user=mysql --datadir=/var/lib/mysql --bind-address=127.0.0.1 --port=3306 &

    for i in $(seq 1 30); do
        if mysqladmin ping -h 127.0.0.1 --silent 2>/dev/null; then
            break
        fi
        sleep 0.3
    done
fi

exec apache2-foreground
