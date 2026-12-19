#!/bin/bash
set -e

cd /var/www/html

# Ensure storage and cache directories exist and are writable
mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Wait for database connection (useful when DB & app start together in Dokploy)
if [ -n "$DB_CONNECTION" ] && [ "$DB_CONNECTION" != "sqlite" ]; then
    echo "Waiting for database connection ($DB_CONNECTION)..."
    MAX_TRIES=30
    COUNT=0
    until php -r "
        try {
            \$host = getenv('DB_HOST') ?: '127.0.0.1';
            \$port = getenv('DB_PORT') ?: '3306';
            \$db   = getenv('DB_DATABASE') ?: '';
            \$user = getenv('DB_USERNAME') ?: '';
            \$pass = getenv('DB_PASSWORD') ?: '';
            new PDO(\"mysql:host=\$host;port=\$port;dbname=\$db\", \$user, \$pass, [PDO::ATTR_TIMEOUT => 3]);
            exit(0);
        } catch (Throwable \$e) {
            exit(1);
        }
    " 2>/dev/null; do
        COUNT=$((COUNT + 1))
        if [ "$COUNT" -ge "$MAX_TRIES" ]; then
            echo "Database is not reachable after ${MAX_TRIES} attempts. Exiting."
            exit 1
        fi
        echo "Database not ready yet (${COUNT}/${MAX_TRIES}), retrying in 2s..."
        sleep 2
    done
    echo "Database connection established."
fi

# Run pending migrations
echo "Running database migrations..."
php artisan migrate --force

# Smart seeding: only seed on fresh database (users table empty), unless FORCE_SEED=true
SHOULD_SEED="false"
if [ "${FORCE_SEED:-false}" = "true" ]; then
    SHOULD_SEED="true"
else
    USER_COUNT=$(php -r "
        require 'vendor/autoload.php';
        \$app = require 'bootstrap/app.php';
        \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        try {
            echo Illuminate\Support\Facades\DB::table('users')->count();
        } catch (Throwable \$e) {
            echo '0';
        }
    " 2>/dev/null || echo "0")

    if [ "$USER_COUNT" = "0" ]; then
        SHOULD_SEED="true"
    fi
fi

if [ "$SHOULD_SEED" = "true" ]; then
    echo "Database is empty (or FORCE_SEED=true). Running seeders..."
    php artisan db:seed --force
else
    echo "Database already has data (users: ${USER_COUNT}). Skipping initial seed."
fi

# Optimize Laravel caches for production
if [ "${APP_ENV:-production}" = "production" ]; then
    echo "Caching configuration, routes, and views..."
    php artisan optimize || true
fi

# Start PHP-FPM in background and Nginx in foreground
php-fpm -D
exec nginx -g "daemon off;"
