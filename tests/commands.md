# Run the rewrite baseline tests

From the rewrite checkout root, use PHP 8.4, Composer and OpenSSL. On a fresh checkout install the locked dependencies including development tools.

```bash
composer install --no-interaction --prefer-dist --no-plugins --no-scripts
```

Until Step 03, run all database-free tests from the repository root with this single command. Keep configuration uncached.

```bash
APP_ENV=testing APP_URL=http://localhost PLATFORM_DOMAIN=localhost \
APP_KEY="base64:$(openssl rand -base64 32)" \
vendor/bin/pest --compact --fail-on-skipped
```

This includes repository checks, the platform homepage and login restrictions. No Docker startup or database is required.

## One command for the full stack from Step 03

[Step 03](../docs/features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#step-03--build-a-disposable-test-environment) will replace the temporary command above with one repository-root command. The runner will prepare everything needed, run every suite serially, fail on skips and clean up its own resources. Every future test must run through that same command without extra instructions. Optional filters are for debugging only.

## Platform trial before Step 22

The full suite includes this trial. The platform login page renders, but form submission, Livewire updates and protected panel requests return HTTP 403. Foreign hosts return HTTP 404. The checks use the guest `web` guard and require no open database connections. Real Nginx verification belongs to Step 03.
