# Step 1 — Run Laravel with PostgreSQL in Docker

**Objective:** Run PHP 8.4 and PostgreSQL 18 with pgvector, migrate the platform database, and verify restricted platform access and persistence.

**Plan:** [Tenant infrastructure — Step 1](../../docs/features/tenant-infrastructure/implementation.md#step-1--run-laravel-with-postgresql-in-docker).

**Status:** Instructions only. The implementation and runtime checks below have not been executed.

## 1. Prerequisites and Files

Use Docker Desktop with its engine running, Docker Compose v2, and Python 3 on your Mac. Run all host commands from the repository root:

```shell
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
docker version
docker compose version
python3 --version
```

`docker version` must show both Client and Server. Stop if the engine is unavailable.

The inspected repository has Laravel 13.30.1, Stancl Tenancy 3.10.1, SQLite configuration, and six existing migrations. This step creates a fresh PostgreSQL database; it does not transfer or delete SQLite data. Browser access, Nginx, Redis services, and tenant creation belong to later steps.

Apply the following sections in order. All file paths below are relative to the repository root.

| File | Action |
| --- | --- |
| `compose.yaml` | Create with the complete contents below |
| `docker/php/Dockerfile` | Create with the complete contents below |
| `docker/postgres/10-create-platform.sh` | Create with the complete contents below |
| `.env.example` | Replace with the complete contents below |
| `config/database.php` | Apply the two exact edits below |
| `.env` | Update using the supplied local setup command; do not commit |

The setup command also creates a private administrator password outside the checkout. No dependency manifest, migration, tenancy model, or route changes are needed.

## 2. Create the Docker Files

Create the parent directories:

```shell
mkdir -p docker/php docker/postgres
```

### `compose.yaml` — Complete New File

```yaml
name: crownfalcon

services:
  app:
    build:
      context: ./docker/php
      dockerfile: Dockerfile
    working_dir: /var/www/html
    user: "${LOCAL_UID:-1000}:${LOCAL_GID:-1000}"
    environment:
      APP_ENV: local
      DB_CONNECTION: central
      DB_HOST: postgres
      DB_PORT: "5432"
      DB_DATABASE: "${DB_DATABASE:-crownfalcon_platform}"
      DB_USERNAME: "${DB_USERNAME:-crownfalcon_app}"
      DB_PASSWORD: "${DB_PASSWORD:?Run the local environment setup in this document}"
      DB_URL: ""
      DB_SSLMODE: disable
      CACHE_STORE: database
      SESSION_DRIVER: database
      QUEUE_CONNECTION: database
      COMPOSER_HOME: /tmp/composer
    volumes:
      - .:/var/www/html
    depends_on:
      postgres:
        condition: service_healthy
    networks:
      - application

  postgres:
    image: pgvector/pgvector:0.8.6-pg18-trixie
    environment:
      POSTGRES_USER: postgres
      POSTGRES_DB: postgres
      POSTGRES_PASSWORD_FILE: /run/secrets/postgres_admin_password
      PLATFORM_DB_DATABASE: "${DB_DATABASE:-crownfalcon_platform}"
      PLATFORM_DB_USERNAME: "${DB_USERNAME:-crownfalcon_app}"
      PLATFORM_DB_PASSWORD: "${DB_PASSWORD:?Run the local environment setup in this document}"
    secrets:
      - postgres_admin_password
    volumes:
      - postgres_data:/var/lib/postgresql
      - ./docker/postgres/10-create-platform.sh:/docker-entrypoint-initdb.d/10-create-platform.sh:ro
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -h 127.0.0.1 -U postgres -d postgres"]
      interval: 5s
      timeout: 5s
      retries: 20
      start_period: 10s
    networks:
      - application

networks:
  application:

volumes:
  postgres_data:

secrets:
  postgres_admin_password:
    file: "${POSTGRES_ADMIN_PASSWORD_FILE:?Run the local environment setup in this document}"
```

Neither service publishes a host port. The build context contains only the PHP Dockerfile, and the administrator secret is not mounted into `app`. PostgreSQL 18 stores its data below `/var/lib/postgresql`, which is the volume target above. [PostgreSQL image documentation](https://hub.docker.com/_/postgres)

### `docker/php/Dockerfile` — Complete New File

```dockerfile
FROM composer:2.10.3 AS composer

FROM php:8.4.25-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libpq-dev \
        libzip-dev \
        postgresql-client \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        pcntl \
        pdo_pgsql \
        pgsql \
        zip \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && printf 'memory_limit=512M\n' > "$PHP_INI_DIR/conf.d/99-development.ini" \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

CMD ["php-fpm"]
```

These are explicit release tags, not immutable image digests. PHP CLI and FPM share this image; Composer installs the repository's locked packages in section 5. No Redis server is started yet. The base image supplies the standard XML, mbstring, and other extensions; the platform-requirements check below verifies the complete locked dependency set.

### `docker/postgres/10-create-platform.sh` — Complete New File

```bash
#!/usr/bin/env bash
set -euo pipefail

: "${PLATFORM_DB_DATABASE:?Platform database name is required}"
: "${PLATFORM_DB_USERNAME:?Platform database username is required}"
: "${PLATFORM_DB_PASSWORD:?Platform database password is required}"

psql --no-psqlrc --set=ON_ERROR_STOP=1 \
    --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<'SQL'
\getenv platform_database PLATFORM_DB_DATABASE
\getenv platform_username PLATFORM_DB_USERNAME
\getenv platform_password PLATFORM_DB_PASSWORD

CREATE ROLE :"platform_username"
    WITH LOGIN
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOREPLICATION
    NOBYPASSRLS
    PASSWORD :'platform_password';

CREATE DATABASE :"platform_database"
    OWNER :"platform_username"
    TEMPLATE template0
    ENCODING 'UTF8';

REVOKE ALL ON DATABASE :"platform_database" FROM PUBLIC;
REVOKE CONNECT ON DATABASE postgres FROM PUBLIC;
REVOKE CONNECT ON DATABASE template1 FROM PUBLIC;

\connect :platform_database

REVOKE CREATE ON SCHEMA public FROM PUBLIC;
CREATE EXTENSION IF NOT EXISTS vector;
SQL
```

Make the script executable so the PostgreSQL entrypoint runs it in its own shell:

```shell
chmod +x docker/postgres/10-create-platform.sh
```

The platform login owns only its application database so it can run migrations. The administrator installs pgvector. PostgreSQL executes this script only when initializing an empty volume; restarting does not run it again. Do not rerun it manually against an initialized database.

## 3. Update the Environment Template and Connection

### `.env.example` — Complete Replacement

```dotenv
APP_NAME=CrownFalcon
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

APP_MAINTENANCE_DRIVER=file

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=debug

DB_CONNECTION=central
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=crownfalcon_platform
DB_USERNAME=crownfalcon_app
DB_PASSWORD=
DB_URL=
DB_SSLMODE=disable

# The setup command fills these values in the untracked .env file.
LOCAL_UID=1000
LOCAL_GID=1000
POSTGRES_ADMIN_PASSWORD_FILE=

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database

CACHE_STORE=database

MEMCACHED_HOST=127.0.0.1

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=log
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"

AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=
AWS_USE_PATH_STYLE_ENDPOINT=false

VITE_APP_NAME="${APP_NAME}"
```

The URL is not served during this step. Redis remains unused until its milestone.

### `config/database.php` — Two Exact Edits

Replace this existing line:

```php
    'default' => env('DB_CONNECTION', 'sqlite'),
```

with:

```php
    'default' => env('DB_CONNECTION', 'central'),
```

Then replace this unique opening block:

```php
    'connections' => [

        'sqlite' => [
```

with:

```php
    'connections' => [

        'central' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'postgres'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'crownfalcon_platform'),
            'username' => env('DB_USERNAME', 'crownfalcon_app'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlite' => [
```

Keep the rest of the file unchanged. Existing SQLite tests are not converted until Step 2. The current tenancy configuration derives its central connection from `DB_CONNECTION`, so it requires no edit here.

## 4. Prepare Local Credentials

Run this complete command from the repository root. It preserves existing unrelated `.env` values and a nonempty `APP_KEY`, backs up an existing `.env` once to the already-ignored `.env.backup`, and reuses credentials on repeat runs. Do not paste either environment file or password file into the review.

```shell
python3 - <<'PY'
import base64
import os
from pathlib import Path
import re
import secrets

root = Path.cwd()
env_path = root / '.env'
backup_path = root / '.env.backup'
content = env_path.read_text() if env_path.exists() else (root / '.env.example').read_text()

if env_path.exists() and not backup_path.exists():
    backup_path.write_text(content)
    backup_path.chmod(0o600)

def current_value(key):
    matches = re.findall(r'^' + re.escape(key) + r'=(.*)$', content, re.MULTILINE)
    return matches[-1].strip().strip('\"\'') if matches else ''

secret_dir = Path.home() / '.config' / 'crownfalcon'
secret_dir.mkdir(parents=True, exist_ok=True)
secret_dir.chmod(0o700)
secret_path = secret_dir / 'postgres-admin-password'
if not secret_path.exists():
    secret_path.write_text(secrets.token_hex(32) + '\n')
secret_path.chmod(0o600)
if not secret_path.read_text().strip():
    raise SystemExit('The existing administrator password file is empty; restore it before continuing.')

already_configured = (
    current_value('DB_CONNECTION') == 'central'
    and current_value('DB_HOST') == 'postgres'
    and current_value('POSTGRES_ADMIN_PASSWORD_FILE') == str(secret_path)
)
password = current_value('DB_PASSWORD') if already_configured else ''
if not password:
    password = secrets.token_hex(32)

values = {
    'APP_NAME': 'CrownFalcon',
    'APP_ENV': 'local',
    'DB_CONNECTION': 'central',
    'DB_HOST': 'postgres',
    'DB_PORT': '5432',
    'DB_DATABASE': 'crownfalcon_platform',
    'DB_USERNAME': 'crownfalcon_app',
    'DB_PASSWORD': password,
    'DB_URL': '',
    'DB_SSLMODE': 'disable',
    'LOCAL_UID': str(os.getuid()),
    'LOCAL_GID': str(os.getgid()),
    'POSTGRES_ADMIN_PASSWORD_FILE': '"' + str(secret_path) + '"',
    'CACHE_STORE': 'database',
    'SESSION_DRIVER': 'database',
    'QUEUE_CONNECTION': 'database',
    'REDIS_HOST': 'redis',
}
if not current_value('APP_KEY'):
    values['APP_KEY'] = 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode('ascii')

for key, value in values.items():
    pattern = r'^' + re.escape(key) + r'=.*$'
    line = key + '=' + value
    if re.search(pattern, content, re.MULTILINE):
        content = re.sub(pattern, lambda match, replacement=line: replacement, content, flags=re.MULTILINE)
    else:
        content = content.rstrip('\n') + '\n' + line + '\n'

env_path.write_text(content.rstrip('\n') + '\n')
env_path.chmod(0o600)
print('Local configuration prepared. No secret values were printed.')
PY
```

Do not change these passwords after database initialization without also changing the database roles. Compose environment changes do not rotate existing PostgreSQL passwords.

## 5. Start PostgreSQL, Then Install and Start Laravel

Run each command in order, stopping if an unexpected error occurs.

### Check the Database First

```shell
docker compose config --quiet
docker compose up -d --wait postgres
docker compose ps
```

Expected: `postgres` is healthy. No host database port is published. If initialization fails, inspect `docker compose logs --tail=80 postgres` before proceeding.

### Build the PHP Image and Install Locked Dependencies

```shell
docker compose build app
docker compose run --rm --no-deps app composer install --no-interaction --prefer-dist --no-scripts
docker compose run --rm --no-deps app php artisan config:clear --no-interaction
docker compose run --rm --no-deps app composer run-script post-autoload-dump --no-interaction
docker compose run --rm --no-deps app composer check-platform-reqs
docker compose run --rm --no-deps app php-fpm -t
docker compose up -d app
```

Expected: dependency installation and platform checks succeed; FPM reports a successful configuration test. Installing without scripts first lets you clear any old host configuration cache before running the project's existing Composer scripts. Do not run `composer update` or `composer run setup`.

Composer writes the ignored `vendor/` directory through the source mount. Processes run with your host UID/GID so generated files remain editable. No blanket permission changes are needed.

### Migrate the Platform Database Explicitly

```shell
docker compose exec -T app php artisan --version
docker compose exec -T app php artisan migrate --database=central --no-interaction
docker compose exec -T app php artisan migrate --database=central --no-interaction
docker compose exec -T app php artisan migrate:status --database=central --no-interaction
docker compose exec -T app php artisan db:show --database=central --no-interaction
```

Expected: Laravel boots, the six existing migrations are applied, the second run reports nothing to migrate, and `db:show` identifies PostgreSQL and `crownfalcon_platform`. These commands exercise Laravel's actual `central` connection.

## 6. Verify pgvector, Permissions, and Persistence

### Platform Connection and Vector Query

This command runs the database client inside `app`, using its restricted credentials over the Docker network:

```shell
docker compose exec -T app sh -c 'PGPASSWORD="$DB_PASSWORD" psql -X -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -v ON_ERROR_STOP=1' <<'SQL'
SELECT current_database() AS database, current_user AS username;
SELECT extversion FROM pg_extension WHERE extname = 'vector';
SELECT '[1,2,3]'::vector <-> '[4,6,3]'::vector AS distance;
SELECT rolsuper, rolcreatedb, rolcreaterole, rolreplication, rolbypassrls
FROM pg_roles
WHERE rolname = current_user;
SQL
```

Expected: database `crownfalcon_platform`, username `crownfalcon_app`, vector version `0.8.6`, distance `5`, and all five privilege flags `f`.

### Actual Privilege Denials

Run these two commands separately. **Each is expected to fail** with a permission-denied error and a nonzero exit status:

```shell
docker compose exec -T app sh -c 'PGPASSWORD="$DB_PASSWORD" psql -X -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -v ON_ERROR_STOP=1 -c "CREATE DATABASE cf_step1_forbidden_database"'
```

Expected: `permission denied to create database`.

```shell
docker compose exec -T app sh -c 'PGPASSWORD="$DB_PASSWORD" psql -X -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -v ON_ERROR_STOP=1 -c "CREATE ROLE cf_step1_forbidden_role"'
```

Expected: `permission denied to create role`. A connection error or an "already exists" error does not pass either check. If either creation succeeds, stop and report it for review.

### Administrator Secret Is Not Available to the App

```shell
docker compose exec -T app sh -c 'test ! -e /run/secrets/postgres_admin_password && test -z "${POSTGRES_PASSWORD:-}" && test -z "${POSTGRES_PASSWORD_FILE:-}" && echo "PASS: no administrator credential is mounted or injected"'
```

Expected: the `PASS` message. The `.env` contains only the host path to the administrator file; that file is outside the source mount and is not accessible inside `app`.

### Data Survives Container Recreation

Create only this temporary verification table:

```shell
docker compose exec -T app sh -c 'PGPASSWORD="$DB_PASSWORD" psql -X -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -v ON_ERROR_STOP=1' <<'SQL'
CREATE TABLE step1_persistence_check (id integer PRIMARY KEY, note text NOT NULL);
INSERT INTO step1_persistence_check (id, note) VALUES (1, 'survives-container-recreation');
SQL
```

Recreate the containers without deleting the volume:

```shell
docker compose down
docker compose up -d --wait postgres
docker compose up -d app
```

Read the row, then remove only the temporary verification table:

```shell
docker compose exec -T app sh -c 'PGPASSWORD="$DB_PASSWORD" psql -X -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -v ON_ERROR_STOP=1' <<'SQL'
SELECT id, note FROM step1_persistence_check;
DROP TABLE step1_persistence_check;
SQL
```

Expected: row `1 / survives-container-recreation`, followed by successful removal of the verification table.

### Formatting and Final Status

```shell
docker compose exec -T app vendor/bin/pint --dirty --format agent
docker compose exec -T app php artisan migrate:status --database=central --no-interaction
git diff --check
docker compose ps
```

Review any Pint changes before sharing your diff. Step 2 will introduce isolated PostgreSQL feature tests; do not present the current SQLite test suite as verification of this infrastructure.

## 7. Failure Handling and Review Handoff

- **Database not healthy:** inspect PostgreSQL logs. The init script only runs on an empty volume; after a partial initialization, do not assume a restart retries it. Share the failure before resetting anything.
- **Password mismatch:** restore the `.env` or administrator password that initialized the volume. Rerunning the setup command with different credentials does not change existing database passwords.
- **Permission errors in Laravel's writable directories:** confirm `LOCAL_UID` and `LOCAL_GID` match `id -u` and `id -g`, then recreate `app`. Do not use `chmod -R 777`.
- **Interrupted persistence check:** if `step1_persistence_check` already exists, resume at the read-and-remove command before rerunning that check.
- **Normal shutdown:** use `docker compose down`. Do not add `--volumes`; it would delete the development database volume.

Send the diff for the five tracked implementation files listed in section 1, including the full contents of newly created files that plain `git diff` does not show. Include any additional files changed by Composer scripts or Pint. Do not send `.env`, `.env.backup`, or the administrator password.

Include these verification results:

1. Composer platform-requirements check and FPM configuration test.
2. First and second migration runs and migration status.
3. Database identity, vector version/distance, and role privilege flags.
4. Both expected permission-denied errors and the administrator-secret check.
5. The persisted row after container recreation.
6. Final formatting result, `git diff --check`, and service status.

Step 1 is complete only after these results and your implementation diff are reviewed. No Step 2 file is generated until then. The feature's tracking documents are intentionally unchanged during this generation task.

## Reference Versions

The instructions use the existing project lockfiles and these verified upstream release tags:

- PHP `8.4.25-fpm-bookworm`: [official image tags](https://raw.githubusercontent.com/docker-library/official-images/master/library/php).
- Composer `2.10.3`: [official image tags](https://raw.githubusercontent.com/docker-library/official-images/master/library/composer).
- pgvector `0.8.6-pg18-trixie`: [pgvector Docker tags and per-database activation](https://github.com/pgvector/pgvector#docker).
- phpredis `6.3.0`: [PECL package releases](https://pecl.php.net/package/redis).
