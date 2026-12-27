#!/bin/sh
# Prépare la démo avant de lancer la commande du conteneur.
set -e

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY est vide : renseignez-la dans .env.demo (voir le README)." >&2
    exit 1
fi

php artisan optimize

# Seul le conteneur web prépare la base modèle. Les copies des visiteurs sont
# effacées : elles peuvent dater d'une version précédente du code.
if [ "$1" = "php-fpm" ]; then
    rm -f storage/app/demo/sandboxes/*.sqlite
    php artisan demo:refresh
fi

exec "$@"
