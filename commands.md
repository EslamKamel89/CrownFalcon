# CrownFalcon commands

## Bash functions

Start Docker Desktop and open Bash in the project root. Paste this block once per terminal session.

```bash
cfdev() {
    docker compose -f docker-compose.yaml -f docker-compose.dev.yaml "$@"
}

cfapp() {
    cfdev exec app "$@"
}

cfartisan() {
    cfapp php artisan "$@"
}
```

Run `cfartisan` to list Artisan commands or `cfartisan route:list` to list routes.

[Daily use](#daily-use) · [First setup](#first-setup) · [Frontend](#frontend) · [Laravel](#laravel) · [Database](#database) · [Tests](#tests) · [Troubleshooting](#troubleshooting) · [Git](#git)

## Daily use

Start or resume the existing development stack. Startup installs PHP dependencies and applies pending central migrations.

**Step 07 requires a fresh registry.** Before starting an older development stack, check which database it uses. If the historical registry or Spatie permission tables are present, preserve that database and use separate empty storage. The new migrations do not upgrade or remove historical tables.

```bash
cfdev up -d
```

Check the five services. The central, primary and secondary PostgreSQL servers should all be healthy.

```bash
cfdev ps -a
```

Open the platform in your browser.

```bash
open http://localhost:8000
```

Follow startup logs. Press Ctrl+C to leave the logs.

```bash
cfdev logs --tail=60 -f app
```

Stop for the day. Keep containers and data.

```bash
cfdev stop
```

## First setup

**Skip this section for an existing installation.** The default project is `crownfalcon`. Never reuse historical credentials or volumes. If another checkout owns that name, port 8000 or the fixed container name `crownfalcon_app`, resolve the conflict before startup.

Check existing projects and volumes first.

```bash
cfdev ls -a
```

```bash
docker volume ls --filter name=crownfalcon
```

Create a local environment file without overwriting one.

```bash
cp -n .env.example .env
```

Generate four passwords and an application key. Keep the output private.

```bash
for i in 1 2 3 4; do openssl rand -hex 32; done
echo "base64:$(openssl rand -base64 32)"
```

Set `POSTGRES_PASSWORD`, `DB_PASSWORD`, `PRIMARY_POSTGRES_PASSWORD`, `SECONDARY_POSTGRES_PASSWORD` and `APP_KEY` in that order. Keep them stable after setup.

```bash
open -t .env
```

Validate Compose without printing secrets.

```bash
cfdev config --quiet
```

Build and start. Then follow [Daily use](#daily-use).

```bash
cfdev up -d --build
```

## Frontend

Install locked packages on the Mac after checkout or a lockfile change.

```bash
npm ci
```

Start live updates. Keep this terminal open and browse the platform on port 8000.

```bash
npm run dev
```

Build assets for use without the Vite server.

```bash
npm run build
```

## Laravel

Run the CLI playground in the running local app container.

```bash
cfapp php playground.php
```

Add temporary PHP below the bootstrap in `playground.php`. Laravel is ready through `$app`. Use `prd($value, 'Label')` for labeled terminal output or `pr($value, 'Label')` to write the value, type and caller to `storage/logs/laravel.log` and return the value unchanged. Keep secrets out of logs and remove experiments before committing. Use the disposable project for storage and isolation checks.

Show the application environment.

```bash
cfartisan about
```

List application routes.

```bash
cfartisan route:list --except-vendor
```

Find panel routes.

```bash
cfartisan route:list --path=admin
```

List available Artisan commands.

```bash
cfartisan list
```

Open a shell inside PHP. Type `exit` to return.

```bash
cfapp sh
```

## Database

The base service `postgres` owns the central registry. The development override provides `postgres-primary` and `postgres-secondary` as placement choices. Registration records a stable server ID and encrypted credentials. It does not create tenant databases. The single-tenant migration commands are planned for Step 11.

Check central migration status.

```bash
cfartisan migrate:status --database=central
```

Apply pending central migrations to the running development stack. Use the Core command for central setup. It pins the connection to `central` and the source to `plugins/islamdev/core/database/migrations/central`. Artisan rejects `--path` on this command. Laravel’s generic `migrate --path` still accepts arbitrary paths.

```bash
cfartisan core:migrate-central
```

List central tables using the application account.

```bash
cfdev exec postgres sh -c 'PGPASSWORD="$PLATFORM_DB_PASSWORD" psql -h 127.0.0.1 -U "$PLATFORM_DB_USERNAME" -d "$PLATFORM_DB_DATABASE" -c "\dt"'
```

## Tests

Run the [two-server disposable suite with platform and tenant workers](tests/commands.md) from the repository root.

```bash
python3 tests/Support/check-infrastructure.py
```

Format changed PHP files. This edits files.

```bash
vendor/bin/pint --dirty --format agent
```

## Troubleshooting

**Startup fails or returns 502** — Check PHP, Nginx and PostgreSQL logs.

```bash
cfdev logs --tail=80 app nginx postgres postgres-primary postgres-secondary
```

**Port 8000 is busy** — Identify the listener.

```bash
lsof -nP -iTCP:8000 -sTCP:LISTEN
```

**Changed .env** — Recreate services with the updated environment. Existing database passwords stay unchanged in PostgreSQL.

```bash
cfdev up -d --force-recreate
```

**Changed Dockerfile or PHP entrypoint** — Rebuild the image.

```bash
cfdev up -d --build
```

**Stale routes or views** — Clear only the affected cache.

```bash
cfartisan route:clear
```

```bash
cfartisan view:clear
```

**Tenant host returns 404** — Expected while the platform-only host check is active.

## Git

Check branch and changed files.

```bash
git status --short --branch
```

Review unstaged edits to tracked files.

```bash
git diff
```

Review staged edits.

```bash
git diff --cached
```

Check unstaged changes for whitespace errors.

```bash
git diff --check
```
