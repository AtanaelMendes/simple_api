#!/bin/sh
set -eu

chown www-data:www-data logs
composer install --no-interaction --prefer-dist
php migrate.php migrate

exec apache2-foreground
