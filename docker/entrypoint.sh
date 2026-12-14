#!/bin/sh
# Runs before the app or worker starts in the development containers.
set -e

# First run: install PHP packages into ./vendor. The containers share
# ./vendor, so only the app container installs them; two installs at
# once overwrite each other's downloads. The others wait for it.
if [ ! -f vendor/autoload.php ]; then
    if [ "$INSTALL_PACKAGES" = "true" ]; then
        echo "Installing PHP packages (first run only)..."
        composer install --no-interaction --no-progress
    else
        echo "Waiting for the app container to install PHP packages..."
        until [ -f vendor/autoload.php ]; do
            sleep 2
        done
    fi
fi

# The app can't run without an encryption key, kept in .env on your machine.
if ! grep -qE '^APP_KEY=.+' .env 2>/dev/null; then
    echo "APP_KEY is empty. Run this, then paste the result into APP_KEY in .env:"
    echo "  docker compose run --rm app php artisan key:generate --show"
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

# Only the app container applies database changes, so two containers
# never try to migrate at once.
if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
fi

exec "$@"
