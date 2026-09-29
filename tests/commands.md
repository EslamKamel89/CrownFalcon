```bash
docker compose -f docker-compose.testing.yaml build
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest
docker compose -f docker-compose.testing.yaml down --volumes
```
