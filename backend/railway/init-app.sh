#!/bin/bash
# Runs before each deploy of the web service (Railway "Pre-deploy command").
set -e

php artisan migrate --force

# First deploy only: set RUN_SEED=true to create the admin account and demo data, then remove it.
if [ "$RUN_SEED" = "true" ]; then
    php artisan db:seed --force
fi
php artisan optimize:clear
php artisan config:cache
php artisan event:cache
php artisan route:cache
php artisan view:cache
