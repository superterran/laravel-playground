# Laravel Playground — devcontainer task runner

# Use /home (not /var/home) — Bazzite symlinks /home → /var/home but
# devcontainer labels store the path used at creation time.
project := replace(justfile_directory(), "/var/home/", "/home/")

# devcontainer-ctl.sh lives in the skill (symlinked via ~/.agents/skills)
ctl := home_directory() / ".agents/skills/devcontainer/scripts/devcontainer-ctl.sh"

# Start the devcontainer + tunnel, write state to vault
up port="8000":
    {{ctl}} up {{project}} {{port}}

# Stop the devcontainer + tunnel, remove state from vault
down:
    {{ctl}} down {{project}}

# Show all active devcontainers across machines
status:
    {{ctl}} status

# Get a shell inside the app container
shell:
    devcontainer exec --workspace-folder {{project}} bash

# Rebuild the devcontainer from scratch
rebuild:
    {{ctl}} down {{project}} || true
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

# Run Vite dev server (for asset compilation with HMR)
vite:
    devcontainer exec --workspace-folder {{project}} npm run dev

# View Laravel logs
logs:
    devcontainer exec --workspace-folder {{project}} tail -f storage/logs/laravel.log

# Run MCP server (STDIO mode, for testing)
mcp:
    devcontainer exec --workspace-folder {{project}} php artisan mcp:serve --transport=stdio

# Discover/refresh MCP tools
mcp-discover:
    devcontainer exec --workspace-folder {{project}} php artisan mcp:discover --force

# List registered MCP elements
mcp-list:
    devcontainer exec --workspace-folder {{project}} php artisan mcp:list
