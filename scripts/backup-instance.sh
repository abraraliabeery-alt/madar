#!/bin/sh
# Backup of one dedicated instance: full database dump, stored files, and a company export
# (the portable format facility:import reads). Run from the folder with docker-compose.yml:
#   ./scripts/backup-instance.sh            (e.g. daily from cron: 30 2 * * * cd /srv/aqar && ./scripts/backup-instance.sh)
# Settings come from .env.dedicated: BACKUP_DIR, BACKUP_KEEP_DAYS, DB_*, DEDICATED_FACILITY_ID.
set -eu

ENV_FILE="${ENV_FILE:-.env.dedicated}"
[ -f "$ENV_FILE" ] || { echo "Missing $ENV_FILE"; exit 1; }
# shellcheck disable=SC1090
set -a; . "./$ENV_FILE"; set +a

BACKUP_DIR="${BACKUP_DIR:-./backups}"
KEEP="${BACKUP_KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
OUT="$BACKUP_DIR/$STAMP"
mkdir -p "$OUT"
umask 077

echo "1/3 database dump"
docker compose --env-file "$ENV_FILE" exec -T mysql sh -c \
  'exec mysqldump --single-transaction --quick --routines --triggers --no-tablespaces -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
  | gzip > "$OUT/database.sql.gz"

echo "2/3 stored files"
docker compose --env-file "$ENV_FILE" exec -T app tar -C /var/www/html/storage/app -czf - . > "$OUT/storage.tar.gz"

if [ -n "${DEDICATED_FACILITY_ID:-}" ]; then
  echo "3/3 company export"
  docker compose --env-file "$ENV_FILE" exec -T app php artisan facility:export "$DEDICATED_FACILITY_ID" \
    --dir="/var/www/html/storage/app/exports/backup-$STAMP" --zip >/dev/null
  docker compose --env-file "$ENV_FILE" exec -T app cat "/var/www/html/storage/app/exports/backup-$STAMP.zip" > "$OUT/company-export.zip"
  docker compose --env-file "$ENV_FILE" exec -T app sh -c "rm -rf /var/www/html/storage/app/exports/backup-$STAMP /var/www/html/storage/app/exports/backup-$STAMP.zip"
fi

( cd "$OUT" && sha256sum ./* > SHA256SUMS )
echo "Backup written to $OUT"

# keep the last $KEEP days (only folders this script made: names like 20261211-023000)
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20[0-9][0-9][0-1][0-9][0-3][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]' -mtime +"$KEEP" -exec rm -rf {} +
