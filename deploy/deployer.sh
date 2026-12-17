#!/usr/bin/env bash
# Mise à jour du serveur après un push sur GitHub.
# Usage : sudo -u www-data bash /var/www/sportroom/deploy/deployer.sh
set -euo pipefail
cd /var/www/sportroom

git pull --ff-only

cd backend
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan storage:link 2>/dev/null || true

cd ../frontend
npm ci
npm run build

echo "Déploiement terminé."
