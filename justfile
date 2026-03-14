# Laravel Playground — devcontainer task runner

# Use /home (not /var/home) — Bazzite symlinks /home → /var/home but
# devcontainer labels store the path used at creation time.
project := replace(justfile_directory(), "/var/home/", "/home/")

# Get a shell inside the app container
shell:
    devcontainer exec --workspace-folder {{project}} bash

# Start the devcontainer
up:
    devcontainer up --workspace-folder {{project}}

# Stop the devcontainer
down:
    devcontainer down --workspace-folder {{project}}

# Rebuild the devcontainer from scratch
rebuild:
    devcontainer up --workspace-folder {{project}} --remove-existing-container

# Run artisan commands inside the container
artisan *args:
    devcontainer exec --workspace-folder {{project}} php artisan {{args}}

# Run composer commands inside the container
composer *args:
    devcontainer exec --workspace-folder {{project}} composer {{args}}

# Run npm commands inside the container
npm *args:
    devcontainer exec --workspace-folder {{project}} npm {{args}}

# Run database migrations
migrate:
    devcontainer exec --workspace-folder {{project}} php artisan migrate

# Open a MySQL shell
db:
    devcontainer exec --workspace-folder {{project}} mysql -h 127.0.0.1 -u laravel -plaravel laravel

# Run Laravel tests
test:
    devcontainer exec --workspace-folder {{project}} php artisan test

# Expose port for remote access (iPad, phone) — prints URL then stays running
tunnel port="8000":
    #!/usr/bin/env bash
    LOG=$(mktemp)
    cleanup() { kill "$PID" 2>/dev/null; rm -f "$LOG"; }
    trap cleanup EXIT
    cloudflared tunnel --no-autoupdate --url http://localhost:{{port}} \
        --config "" --credentials-file "" --metrics localhost:0 2>"$LOG" &
    PID=$!
    URL=""
    for i in $(seq 1 30); do
        URL=$(grep -oP 'https://[a-z]+-[a-z]+-[a-z]+-[a-z]+\.trycloudflare\.com' "$LOG" 2>/dev/null || true)
        if [ -n "$URL" ]; then break; fi
        sleep 1
    done
    if [ -z "$URL" ]; then
        echo "Failed to start tunnel:"
        cat "$LOG"
        exit 1
    fi
    echo ""
    echo "  Tunnel is live:"
    echo "  $URL"
    echo ""
    echo "  Press Ctrl+C to stop"
    echo ""
    wait $PID

# Run Vite dev server (for asset compilation with HMR)
vite:
    devcontainer exec --workspace-folder {{project}} npm run dev

# View Laravel logs
logs:
    devcontainer exec --workspace-folder {{project}} tail -f storage/logs/laravel.log
