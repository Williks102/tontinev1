#!/bin/sh
set -e

# Refuse de démarrer si une variable obligatoire manque (aucune valeur par défaut en production)
for var in APP_KEY DB_URL; do
    eval "value=\${$var:-}"
    if [ -z "$value" ]; then
        echo "Variable d'environnement obligatoire manquante : $var" >&2
        exit 1
    fi
done

# Render fournit le port dans $PORT (10000 par défaut)
PORT="${PORT:-10000}"
sed -ri "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Migrations automatiques à chaque déploiement
php artisan migrate --force

# Compte administrateur (créé seulement si ADMIN_PHONE et ADMIN_PASSWORD sont définis ; mot de passe jamais affiché)
php artisan db:seed --class=AdminSeeder --force

# Caches de production
php artisan config:cache
php artisan route:cache

exec apache2-foreground
