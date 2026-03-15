# OCI Free Tier Hosting via Terragrunt

## Goal

Build a reusable Terragrunt/Terraform infrastructure template that:

- Deploys this Laravel app to Oracle Cloud Infrastructure Always Free Tier
- Is aggressively tunable (instance shape, PHP-FPM, Nginx, OPcache, OS-level)
- Serves as a portable pattern — same module structure, different providers later
- Uses **GitHub Actions** for both `terraform apply` and state storage

## Architecture

```
User --> Cloudflare CDN/DNS (free) --> OCI ARM VM (free) --> Nginx --> PHP-FPM --> Laravel
```

| Component        | Choice                              | Cost   |
|------------------|-------------------------------------|--------|
| Compute          | VM.Standard.A1.Flex, 2 OCPU / 12 GB | $0     |
| OS               | Ubuntu 24.04 LTS (aarch64)          | $0     |
| Database         | SQLite (on-disk)                    | $0     |
| Web server       | Nginx + PHP 8.3-FPM                 | $0     |
| DNS/CDN/SSL      | Cloudflare free tier                | $0     |
| CI/CD + State    | GitHub Actions                      | $0     |
| Assets           | Vite build, served by Nginx         | $0     |

## State Management

Terraform state is stored as a **GitHub Actions artifact** or in a **GitHub-managed backend**
(e.g. `pg` backend on a free Neon/Supabase DB, or the `cloud` backend via HCP Terraform free tier).
The key constraint: no OCI Object Storage bucket to bootstrap, no separate state infrastructure.

Options in order of simplicity:

1. **HCP Terraform (free tier)** — 500 managed resources, remote state built in, native
   GitHub integration. Set `cloud {}` block in Terraform config. Terragrunt supports this
   via `generate` blocks.
2. **GitHub artifact + custom backend** — store `terraform.tfstate` as a workflow artifact.
   Requires a wrapper script to download/upload state around applies. Fragile but zero-cost.
3. **Terraform `local` backend committed to a private branch** — simple but risks secrets
   in state. Only viable if the repo is private and state contains no sensitive values.

Recommendation: **HCP Terraform free tier** — it's purpose-built for this, handles locking,
versioning, and integrates with GitHub Actions natively.

## GitHub Actions Workflow

All infrastructure changes flow through GitHub:

```
Push to main (or PR merge)
    |
    v
GitHub Actions workflow triggers
    |
    +--> terragrunt plan (on PR) / terragrunt apply (on merge to main)
    |
    +--> State stored remotely (HCP Terraform or chosen backend)
    |
    +--> On compute changes: cloud-init provisions the VM
    +--> On app changes:     SSH deploy step pulls code, builds, caches
```

### Workflow: `terraform-apply.yml`

Triggers:
- `pull_request` on `infrastructure/**` paths --> `terragrunt plan` (comment on PR)
- `push` to `main` on `infrastructure/**` paths --> `terragrunt apply`

GitHub Secrets required:
- `OCI_TENANCY_OCID`
- `OCI_USER_OCID`
- `OCI_FINGERPRINT`
- `OCI_PRIVATE_KEY` (PEM contents)
- `OCI_REGION`
- `SSH_PRIVATE_KEY` (for VM access during app deploy)
- `TF_API_TOKEN` (if using HCP Terraform)

### Workflow: `deploy-app.yml`

Triggers:
- `push` to `main` on app code paths (everything except `infrastructure/`)

Steps:
1. SSH into OCI VM
2. `git pull origin main`
3. `composer install --no-dev --optimize-autoloader`
4. `npm ci && npm run build`
5. `php artisan migrate --force`
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
7. `sudo systemctl reload php8.3-fpm`

## Project Structure

```
infrastructure/
  modules/                              # Reusable Terraform modules
    oci/
      vcn/                              # VCN + subnet + security list + IGW
        main.tf
        variables.tf
        outputs.tf
      compute/                          # A1 Flex instance + cloud-init
        main.tf
        variables.tf
        outputs.tf
        cloud-init.yaml.tpl             # Templatefile for provisioning
  live/                                 # Terragrunt live configuration
    root.hcl                            # Backend config (HCP Terraform or chosen backend)
    _provider/
      oci.hcl                           # Generate OCI provider block
    _env/
      networking.hcl                    # Module source + deps for VCN
      app.hcl                           # Module source + deps for compute
    oci/
      dev/
        env.hcl                         # tenancy, region, compartment, sizing
        networking/
          vcn/
            terragrunt.hcl              # Includes root + provider + env configs
        app/
          laravel/
            terragrunt.hcl              # Includes root + provider + env configs
```

Each leaf `terragrunt.hcl` is 5-15 lines — includes and env-specific input overrides.
Terraform modules are versioned via Git tags and promoted through environments by
bumping the `?ref=` tag.

## What Gets Deployed

### Networking (`modules/oci/vcn/`)

| Resource              | Config                                |
|-----------------------|---------------------------------------|
| VCN                   | `10.0.0.0/16`, DNS label              |
| Public subnet         | `10.0.1.0/24`                         |
| Internet gateway      | Attached to VCN                       |
| Route table           | Default, `0.0.0.0/0` via IGW         |
| Security list         | Ingress: 22 (SSH), 80 (HTTP), 443 (HTTPS). Egress: all |

### Compute (`modules/oci/compute/`)

| Resource              | Config                                |
|-----------------------|---------------------------------------|
| Instance              | `VM.Standard.A1.Flex`                 |
| Shape                 | 2 OCPU / 12 GB RAM (tunable)         |
| Image                 | Ubuntu 24.04 LTS aarch64 (data source lookup) |
| Boot volume           | 50 GB                                |
| Cloud-init            | Full stack provisioning (see below)   |
| Public IP             | Ephemeral (or reserved via `oci_core_public_ip`) |

### Cloud-Init Provisions

The `cloud-init.yaml.tpl` templatefile installs and configures:

- **PHP 8.3** (via ondrej PPA) with extensions: fpm, cli, sqlite3, zip, gd, mbstring,
  curl, xml, bcmath, intl, readline, tokenizer, opcache
- **Composer** (latest, installed globally)
- **Node.js 20 LTS** (via nodesource, for `npm run build`)
- **Nginx** with Laravel-optimized server block
- **iptables** rules to open ports 80/443 (OCI Ubuntu blocks these by default)
- **Keepalive cron** (`*/5 * * * * curl -s http://localhost > /dev/null`) to prevent
  Oracle from reclaiming the instance after 7 days idle

## Performance Tuning

This is where the template becomes valuable — aggressive tuning baked into the
infrastructure-as-code so every deploy gets it automatically.

### Nginx

| Setting                    | Value         | Rationale                          |
|----------------------------|---------------|------------------------------------|
| `worker_processes`         | `auto`        | Match OCPU count                   |
| `worker_connections`       | `2048`        | High concurrency per worker        |
| `sendfile`                 | `on`          | Kernel-level file serving          |
| `tcp_nopush`               | `on`          | Optimize packet sending            |
| `tcp_nodelay`              | `on`          | Reduce latency                     |
| `keepalive_timeout`        | `30`          | Balance connection reuse vs memory |
| `gzip`                     | `on`          | Compress responses                 |
| `gzip_types`               | Full list     | CSS, JS, JSON, SVG, XML            |
| `fastcgi_cache`            | Configured    | Cache full-page responses          |
| `open_file_cache`          | `max=2000`    | Cache file descriptors             |
| Static asset `expires`     | `30d`         | Long cache for Vite-built assets   |

### PHP-FPM

| Setting                    | Value         | Rationale                          |
|----------------------------|---------------|------------------------------------|
| `pm`                       | `static`      | No fork overhead, predictable RAM  |
| `pm.max_children`          | `~150`        | Tuned to 12 GB RAM (~80 MB/worker) |
| `pm.max_requests`          | `1000`        | Recycle workers to prevent leaks   |
| `request_terminate_timeout`| `30`          | Kill stuck requests                |

### OPcache

| Setting                    | Value         | Rationale                          |
|----------------------------|---------------|------------------------------------|
| `opcache.enable`           | `1`           | Cache compiled PHP bytecode        |
| `opcache.memory_consumption` | `256`       | Large cache for Laravel framework  |
| `opcache.max_accelerated_files` | `20000`  | Cover all Laravel + vendor files   |
| `opcache.validate_timestamps` | `0`        | Never stat files (prod only)       |
| `opcache.preload`          | `preload.php` | Preload Laravel framework classes  |
| `opcache.jit`              | `tracing`     | JIT compilation (PHP 8.3)          |
| `opcache.jit_buffer_size`  | `128M`        | JIT code cache                     |

### Laravel

```bash
php artisan config:cache      # Merge config into single cached file
php artisan route:cache        # Compile routes into cached file
php artisan view:cache         # Pre-compile all Blade templates
php artisan event:cache        # Cache event/listener mappings
php artisan optimize           # All of the above in one command
```

Consider **Laravel Octane** (Swoole/FrankenPHP) as a future upgrade for persistent
application state and even lower latency.

### OS-Level

| Setting                         | Value     | Rationale                        |
|---------------------------------|-----------|----------------------------------|
| `vm.swappiness`                 | `10`      | Prefer RAM over swap             |
| `fs.file-max`                   | `65535`   | High file descriptor limit       |
| `net.core.somaxconn`            | `65535`   | Large listen backlog             |
| `net.ipv4.tcp_tw_reuse`         | `1`       | Reuse TIME_WAIT sockets          |
| `net.ipv4.tcp_fin_timeout`      | `15`      | Faster socket cleanup            |
| `net.core.netdev_max_backlog`   | `5000`    | Handle burst traffic             |

### Vite / Static Assets

- `npm run build` produces hashed filenames in `public/build/`
- Nginx serves `public/build/` with `expires 30d` and `Cache-Control: immutable`
- Cloudflare caches these at the edge (effectively infinite cache with hash-busting)

## DNS / Cloudflare

| Setting          | Value                                    |
|------------------|------------------------------------------|
| Record           | A or CNAME pointing to OCI VM public IP  |
| Proxy            | Enabled (orange cloud) for CDN + SSL     |
| SSL mode         | Full                                     |
| Cache            | Static assets cached at edge             |
| Page rules       | Optional: aggressive caching for `/build/` |

## Gotchas

| Issue                        | Mitigation                                        |
|------------------------------|---------------------------------------------------|
| ARM capacity shortages       | Choose less popular home region at signup. Retry applies. Cannot change region later. |
| Instance reclamation (7d idle) | Keepalive cron job baked into cloud-init          |
| OS-level iptables            | Cloud-init opens ports 80/443 in iptables AND OCI security list |
| No SMTP (port 25 blocked)   | Use external mail service (Mailgun, SES, Resend)  |
| Image OCIDs are region-specific | Use `oci_core_images` data source, never hardcode |
| Public IP changes on recreate | Use reserved IP (`oci_core_public_ip`) or accept DNS update |
| Pay-As-You-Go may be required | Adding a credit card unlocks ARM capacity. Free resources remain free. |
| Terraform >= 1.12 for OCI backend | Pin version in `required_version` if using native backend |

## Prerequisites

Before implementing:

1. **Oracle Cloud account** — sign up, potentially upgrade to Pay-As-You-Go for ARM capacity
2. **OCI API key** — generate in OCI Console (User Settings > API Keys). Produces: tenancy OCID, user OCID, fingerprint, PEM private key
3. **Terraform >= 1.12** and **Terragrunt** installed (or run entirely in GitHub Actions)
4. **SSH key pair** for VM access
5. **GitHub repo secrets** configured (OCI credentials, SSH key, optionally TF_API_TOKEN)
6. **HCP Terraform account** (free tier) if using that for state — or choose alternative backend
7. **Cloudflare account** with a domain configured

## Multi-Provider Future

The Terragrunt structure is designed to extend. Adding AWS later looks like:

```
infrastructure/
  modules/
    oci/        # existing
    aws/        # new
      vpc/
      ec2/
  live/
    _provider/
      oci.hcl   # existing
      aws.hcl   # new — generate AWS provider block
    oci/        # existing
    aws/        # new
      dev/
        env.hcl
        networking/vpc/terragrunt.hcl
        app/laravel/terragrunt.hcl
```

Same module interface patterns (consistent variable/output naming), different provider
implementations. Terragrunt's `include` and `generate` blocks keep each leaf config minimal.

## Implementation Order

1. Set up OCI account + API keys
2. Create `infrastructure/modules/oci/vcn/` and `infrastructure/modules/oci/compute/`
3. Create `infrastructure/live/` Terragrunt structure with `root.hcl`, provider, env configs
4. Write GitHub Actions workflow for `terragrunt plan` (PR) and `terragrunt apply` (merge)
5. Configure state backend (HCP Terraform free tier or alternative)
6. First `terragrunt apply` — provision VM
7. Write GitHub Actions deploy workflow for app code
8. Configure Cloudflare DNS
9. Iterate on tuning (Nginx, PHP-FPM, OPcache, OS sysctl)
