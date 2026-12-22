#!/bin/sh
# Roles: app (web), queue (background jobs), scheduler (cron-like tasks).
set -e
cd /var/www/html

wait_for_db() {
  i=0
  until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
    i=$((i+1)); [ "$i" -gt 60 ] && echo "Database not reachable" && exit 1
    sleep 2
  done
}

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public
wait_for_db
php artisan config:cache
php artisan view:cache
php artisan route:cache || php artisan route:clear

case "$1" in
  app)
    php artisan storage:link 2>/dev/null || true
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then php artisan migrate --force; fi
    exec apache2-foreground
    ;;
  queue)
    exec php artisan queue:work --sleep=1 --tries=3 --timeout=3500 --max-time=3600
    ;;
  scheduler)
    exec php artisan schedule:work
    ;;
  *)
    exec "$@"
    ;;
esac
