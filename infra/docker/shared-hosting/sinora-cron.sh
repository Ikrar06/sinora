#!/bin/sh
# Meniru cron shared hosting: php artisan schedule:run setiap menit.
cd /var/www/html || exit 1
while true; do
  if [ -f artisan ]; then
    php artisan schedule:run --no-interaction || echo "schedule:run gagal"
  else
    echo "apps/web belum berisi aplikasi Laravel; menunggu."
  fi
  sleep 60
done
