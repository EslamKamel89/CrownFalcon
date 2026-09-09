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

