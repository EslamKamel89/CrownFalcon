# CrownFalcon commands

Run each block from the project root on your Mac. Start Docker Desktop first.

[Daily use](#daily-use) · [First setup](#first-setup) · [Frontend](#frontend) · [Laravel](#laravel) · [Database](#database) · [Tests](#tests) · [Troubleshooting](#troubleshooting) · [Git](#git)

## Daily use

Start or resume the existing development stack. Startup installs PHP dependencies and applies pending central migrations.

```bash
docker compose up -d
```

Check the three services. PostgreSQL should be healthy.

```bash
docker compose ps -a
```

Open the platform in your browser.

```bash
open http://localhost:8000
```

Follow startup logs. Press Ctrl+C to leave the logs.

```bash
docker compose logs --tail=60 -f app
```

Stop for the day. Keep containers and data.

```bash
docker compose stop
```

## First setup

**Skip this section for an existing installation.** The default project is `crownfalcon`. Never reuse historical credentials or volumes. If another checkout owns that name, port 8000 or the fixed container name `crownfalcon_app`, resolve the conflict before startup.

Check existing projects and volumes first.

```bash
docker compose ls -a
```

```bash
docker volume ls --filter name=crownfalcon
```

Create a local environment file without overwriting one.

```bash
cp -n .env.example .env
```

Generate two passwords and an application key. Keep the output private.

```bash
openssl rand -hex 32 && openssl rand -hex 32 && echo "base64:$(openssl rand -base64 32)"
```

Set `POSTGRES_PASSWORD`, `DB_PASSWORD` and `APP_KEY` in that order. Keep them stable after setup.

```bash
open -t .env
```

Validate Compose without printing secrets.

```bash
docker compose config --quiet
```

Build and start. Then follow [Daily use](#daily-use).

```bash
docker compose up -d --build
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
docker compose exec app php playground.php
```

Add temporary PHP below the bootstrap in `playground.php`. Laravel is ready through `$app`. Use `prd($value, 'Label')` for labeled terminal output or `pr($value, 'Label')` to write the value, type and caller to `storage/logs/laravel.log` and return the value unchanged. Keep secrets out of logs and remove experiments before committing. Use the disposable project for storage and isolation checks.

Show the application environment.

```bash
docker compose exec app php artisan about
```

List application routes.

```bash
docker compose exec app php artisan route:list --except-vendor
```

Find panel routes.

```bash
docker compose exec app php artisan route:list --path=admin
```

List available Artisan commands.

```bash
docker compose exec app php artisan list
```

Open a shell inside PHP. Type `exit` to return.

```bash
docker compose exec app sh
```

## Database

Check central migration status.

```bash
docker compose exec app php artisan migrate:status --database=central
```

Apply pending central migrations to the running development stack. Use the Core command for central setup. It pins the connection to `central` and the source to `plugins/islamdev/core/database/migrations/central`. Artisan rejects `--path` on this command. Laravel’s generic `migrate --path` still accepts arbitrary paths.

```bash
docker compose exec app php artisan core:migrate-central
```

List central tables using the application account.

```bash
docker compose exec postgres sh -c 'PGPASSWORD="$PLATFORM_DB_PASSWORD" psql -h 127.0.0.1 -U "$PLATFORM_DB_USERNAME" -d "$PLATFORM_DB_DATABASE" -c "\dt"'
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
docker compose logs --tail=80 app nginx postgres
```

**Port 8000 is busy** — Identify the listener.

```bash
lsof -nP -iTCP:8000 -sTCP:LISTEN
```

**Changed .env** — Recreate services with the updated environment. Existing database passwords stay unchanged in PostgreSQL.

```bash
docker compose up -d --force-recreate
```

**Changed Dockerfile or PHP entrypoint** — Rebuild the image.

```bash
docker compose up -d --build
```

**Stale routes or views** — Clear only the affected cache.

```bash
docker compose exec app php artisan route:clear
```

```bash
docker compose exec app php artisan view:clear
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
