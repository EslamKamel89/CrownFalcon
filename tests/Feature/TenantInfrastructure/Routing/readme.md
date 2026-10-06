# Subdomain routing and request isolation

Planned coverage for Step 9 of the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md).

- Platform and dynamic tenant routes; unknown tenants, malformed hosts, and unsupported paths and methods.
- Platform-only Filament and package endpoints, including login and Livewire update requests.
- Tenant identity, database selection, central registry access, and the shared User model connection.
- Broken credentials and context restoration across successful, failed, and consecutive requests.
- Real Nginx checks for protected files, PHP restrictions, host boundaries, and shared assets. Keep container checks separate from ordinary in-process HTTP tests.

This folder reserves the scope; tests have not been implemented here yet.
