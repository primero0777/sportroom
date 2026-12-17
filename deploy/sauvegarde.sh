#!/usr/bin/env bash
# Sauvegarde quotidienne de la base et des photos (garde 14 jours).
# Cron : 0 2 * * * bash /var/www/sportroom/deploy/sauvegarde.sh
set -euo pipefail
DEST=/var/backups/sportroom
mkdir -p "$DEST"
JOUR=$(date +%F)
source <(grep -E '^DB_(DATABASE|USERNAME|PASSWORD)=' /var/www/sportroom/backend/.env)
mysqldump -u"$DB_USERNAME" -p"$DB_PASSWORD" --single-transaction "$DB_DATABASE" | gzip > "$DEST/base-$JOUR.sql.gz"
tar czf "$DEST/photos-$JOUR.tar.gz" -C /var/www/sportroom/backend/storage/app public
find "$DEST" -type f -mtime +14 -delete
