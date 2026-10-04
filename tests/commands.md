# Run the complete test suite

```bash
docker compose -f docker-compose.testing.yaml run --build --rm tests
docker compose -f docker-compose.testing.yaml down --volumes --remove-orphans
```

The suite automatically starts the real Compose workers when lifecycle assertions are ready, requests a graceful Laravel restart, verifies pending-job recovery, and returns workers to their waiting state. Compose parity checks run in the same suite. No lifecycle flags or host orchestration are required.

The second command deletes only the isolated testing stack and its volumes. Run tests serially. Real Nginx coverage remains scheduled for Step 12.
