#!/bin/sh
set -eu

# Persist uploads and the initialization marker independently of the image.
mkdir -p /app/uploads /var/lib/lisna
chmod 0775 /app/uploads /var/lib/lisna
chown -R application:application /app/uploads /var/lib/lisna

if [ ! -f /var/lib/lisna/.installed ]; then
    echo "Menjalankan instalasi awal Lisna (schema, seed, tabel subsistem)..."
    # Installer perlu membuat database, jadi gunakan root hanya untuk bootstrap.
    DB_USER=root DB_PASS="${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD harus disetel}" php /app/tools/install.php
    touch /var/lib/lisna/.installed
    chown application:application /var/lib/lisna/.installed
fi

# The runtime app account only needs DB_USER/DB_PASS, not the MySQL root credential.
unset MYSQL_ROOT_PASSWORD

# Start the standard webdevops supervisor (nginx + PHP-FPM).
exec supervisord
