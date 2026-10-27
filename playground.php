<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Localization\Services\LocaleConfiguration;

require __DIR__ . '/vendor/autoload.php';
// require __DIR__ . '/plugins/islamdev/core/tests/bootstrap.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
dd('hello world');
//

/*
* main app run command
docker-compose exec app php playground.php
* test environment
docker compose -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -f docker-compose.testing.yaml run --rm tests php playground.php
docker compose -f docker-compose.testing.yaml down --volumes --remove-orphans
* tail the logs for the main app
docker-compose exec app tail -f storage/logs/laravel.log

*/
