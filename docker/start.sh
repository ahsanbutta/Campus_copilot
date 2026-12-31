#!/usr/bin/env bash
set -euo pipefail

# Configure Apache to listen on the cloud platform's injected PORT (Railway/Render)
PORT="${PORT:-8080}"
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Bootstrap database tables once if DB is empty (safe & idempotent)
php /usr/local/bin/init_db.php || echo "[init_db] Skipped or will retry after DB is ready."

# Start 1-minute background automation scheduler (runs 24/7 inside container)
(
  sleep 15
  while true; do
    php /var/www/html/cron/run_scheduler.php >/proc/1/fd/1 2>&1 || true
    sleep 60
  done
) &

# Start Apache in foreground
exec apache2-foreground
