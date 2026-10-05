# Testing tenant infrastructure

From the repository root, with the main `.env` and Composer dependencies already initialized through development startup:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

This uses only `docker-compose.testing.yaml`, creates fresh isolated volumes, verifies startup/manual seeding and persisted data, recreates actual worker containers with jobs pending, checks failed initialization, then runs the complete suite without skipped tests. It deletes its own volumes after success. A failure prints the project name and cleanup command and retains that project's volumes for diagnosis.

For an ordinary suite run against the existing testing stack after refreshing the copied source:

```bash

docker compose -f docker-compose.testing.yaml up --build -d --force-recreate app nginx worker-central worker-tenant
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test  --fail-on-skipped
docker compose -f docker-compose.testing.yaml down --volumes --remove-orphans

```

Keep tests serial. Queue lifecycle checks control the existing worker startup gate themselves. Real Nginx checks require the shared `public/build` output. Main `.env` settings remain inherited so incompatible changes fail tests.

Normal `down` preserves data. To intentionally delete only the standard testing project's data:

```bash
docker compose -p crownfalcon-tests -f docker-compose.testing.yaml down --volumes --remove-orphans
```
