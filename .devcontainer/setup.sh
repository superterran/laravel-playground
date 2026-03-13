#!/bin/bash
set -e

cd /workspaces/laravel-playground

# If no composer.json exists, scaffold a fresh Laravel project
if [ ! -f composer.json ]; then
    echo "==> No Laravel project found. Scaffolding fresh Laravel app..."

    # Create Laravel project in a temp dir, then move files (can't create-project in non-empty dir)
    composer create-project laravel/laravel /tmp/laravel-app --prefer-dist --no-interaction
    shopt -s dotglob
    mv /tmp/laravel-app/* /workspaces/laravel-playground/
    shopt -u dotglob
    rm -rf /tmp/laravel-app

    echo "==> Laravel scaffolded successfully."
else
    echo "==> composer.json found. Installing dependencies..."
    composer install --no-interaction --prefer-dist
fi

# Configure .env for MySQL + Redis (idempotent — always ensure correct values)
if [ -f .env ]; then
    echo "==> Configuring .env for MySQL + Redis..."

    # Database → MySQL
    sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/' .env
    sed -i 's/^# *DB_HOST=.*/DB_HOST=127.0.0.1/' .env
    sed -i 's/^# *DB_PORT=.*/DB_PORT=3306/' .env
    sed -i 's/^# *DB_DATABASE=.*/DB_DATABASE=laravel/' .env
    sed -i 's/^# *DB_USERNAME=.*/DB_USERNAME=laravel/' .env
    sed -i 's/^# *DB_PASSWORD=.*/DB_PASSWORD=laravel/' .env

    # Ensure DB_ vars exist (in case they weren't commented out but missing)
    grep -q '^DB_HOST=' .env || echo 'DB_HOST=127.0.0.1' >> .env
    grep -q '^DB_PORT=' .env || echo 'DB_PORT=3306' >> .env
    grep -q '^DB_DATABASE=' .env || echo 'DB_DATABASE=laravel' >> .env
    grep -q '^DB_USERNAME=' .env || echo 'DB_USERNAME=laravel' >> .env
    grep -q '^DB_PASSWORD=' .env || echo 'DB_PASSWORD=laravel' >> .env

    # Session + Cache + Queue → Redis
    sed -i 's/^SESSION_DRIVER=.*/SESSION_DRIVER=redis/' .env
    sed -i 's/^CACHE_STORE=.*/CACHE_STORE=redis/' .env
    sed -i 's/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=redis/' .env

    # Mail → Mailpit
    sed -i 's/^MAIL_MAILER=.*/MAIL_MAILER=smtp/' .env
    sed -i 's/^MAIL_HOST=.*/MAIL_HOST=127.0.0.1/' .env
    sed -i 's/^MAIL_PORT=.*/MAIL_PORT=1025/' .env

    echo "==> .env configured."
fi

# Install npm dependencies (for Vite)
if [ -f package.json ]; then
    echo "==> Installing npm dependencies..."
    npm install
fi

# Wait for MySQL to be ready (up to 30 seconds)
echo "==> Waiting for MySQL..."
for i in $(seq 1 30); do
    if mysqladmin ping -h 127.0.0.1 -u laravel -plaravel --silent 2>/dev/null; then
        echo "==> MySQL is ready."
        break
    fi
    if [ $i -eq 30 ]; then
        echo "==> Warning: MySQL not ready after 30s. Continuing anyway."
    fi
    sleep 1
done

# Run migrations
if [ -f artisan ]; then
    echo "==> Running migrations..."
    php artisan migrate --force --no-interaction 2>/dev/null || echo "==> Migrations skipped (may need to configure .env first)"

    # Generate app key if not set
    php artisan key:generate --no-interaction 2>/dev/null || true
fi

echo "==> Setup complete!"
