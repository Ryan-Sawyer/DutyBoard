#!/bin/sh
# Runs before the app or worker starts in the production containers.
set -e

# Folders the app writes to. They live in the storage volume, which may be
# new and empty.
mkdir -p storage/app/private storage/app/public storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views

# The app can't run without an encryption key. It's in the .env file next
# to compose.yaml. See docs/DEPLOYMENT.md for how to make one.
if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is empty. Set it in .env (see docs/DEPLOYMENT.md), then start again."
    exit 1
fi

# Wait for PostgreSQL to accept connections. If it still fails after a
# few tries, show why, since the cause may not be the database at all.
tries=0
until output=$(php artisan db:show 2>&1); do
    tries=$((tries + 1))
    if [ $((tries % 5)) -eq 0 ]; then
        echo "Still can't reach the database after $tries tries. Last error:"
        echo "$output" | tail -n 20
    else
        echo "Waiting for the database..."
    fi
    sleep 2
done

# Only the app container applies database changes and compiles the screens,
# so two containers never do it at once. Upgrades apply themselves here.
if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
    php artisan view:cache
fi

# Read settings and routes once, instead of on every request. This runs on
# every start, so a changed .env takes effect after a restart.
php artisan config:cache
php artisan route:cache
php artisan event:cache

exec "$@"
