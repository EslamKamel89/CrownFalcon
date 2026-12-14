# Run the rewrite baseline tests

From the rewrite checkout root, use PHP 8.4, Composer and OpenSSL. On a fresh checkout install the locked dependencies including development tools.

```bash
composer install --no-interaction --prefer-dist --no-plugins --no-scripts
```

Run both suites without a development environment file or a persistent application key.

```bash
APP_ENV=testing APP_URL=http://localhost PLATFORM_DOMAIN=localhost \
APP_KEY="base64:$(openssl rand -base64 32)" \
vendor/bin/pest --compact --fail-on-skipped
```

Expect two passing tests and two assertions. The unit example checks a boolean. The feature example requests `/` on the platform host and expects HTTP 200. Keep the URL and platform hostname aligned. Use an uncached configuration and the test defaults in `phpunit.xml`.

For a focused run append `tests/Feature/ExampleTest.php` or `tests/Unit/ExampleTest.php` to the Pest command above.

This checkout has no isolated testing Compose file or infrastructure script. These examples need no database migrations, workers, frontend build or Docker startup. Reserve infrastructure tests for the guarded testing stack planned in Phase 3.
