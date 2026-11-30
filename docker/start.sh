#!/usr/bin/env bash
set -e

PORT_TO_USE="${PORT:-10000}"

# Sesuaikan port Apache secara dinamis dengan variabel PORT dari Render
sed -i "s/Listen 80/Listen ${PORT_TO_USE}/g" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT_TO_USE}>/g" /etc/apache2/sites-available/000-default.conf

mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

php artisan config:clear || true
php artisan route:clear || true
php artisan view:clear || true

# Jalankan migrasi otomatis (berguna di Render Free Tier yang tidak menyediakan Shell)
php artisan migrate --force

# Jalankan seeder 12 kendaraan otomatis hanya jika tabel vehicles masih kosong
VEHICLE_COUNT=$(php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo App\Models\Vehicle::count();
' 2>/dev/null || echo "1")

if [ "$VEHICLE_COUNT" = "0" ]; then
    echo "Tabel vehicles kosong — menjalankan DatabaseSeeder..."
    php artisan db:seed --force
fi

exec apache2-foreground
