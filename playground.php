<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

//
prd($kernel->call('route:list'));

/*
docker-compose exec app php playground.php
docker-compose exec app tail -f storage/logs/laravel.log
*/
