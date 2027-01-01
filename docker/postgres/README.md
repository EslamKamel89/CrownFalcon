# PostgreSQL initialization

On fresh volumes, all development and test PostgreSQL services run `05-restrict-default-databases.sql` to revoke `PUBLIC` access to `postgres` and `template1`. PostgreSQL disables connections to `template0` by default.

The central development server and both disposable test servers then run `10-create-platform.sh` to create their application database and role. The two development tenant servers skip this step.

Each new database needs its own access restrictions. `TenantProvisioner` checks for access to existing databases before creating a tenant database, then revokes its public privileges before enabling connections. Initialization scripts do not run again on existing volumes.
