<?php

use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

//
$tenant = Tenant::first();
$host = config('domains.platform');
pr($tenant->domains()->value('domain') . '.' . $host, d: true);

/*
docker-compose exec app php playground.php
docker-compose exec app tail -f storage/logs/laravel.log
*/
