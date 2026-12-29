# Core Artisan commands

Core exposes its console entry points here. Register commands explicitly in `CoreServiceProvider`.

`core:migrate-central` runs only Core's central migrations on the central connection. It accepts `--force` and `--graceful`. Artisan rejects any `--path` override before the command runs.
