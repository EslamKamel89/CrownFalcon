<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

//
$platform = config('domains.platform');
dump($platform);

/*
docker-compose exec app php playground.php
docker-compose exec app tail -f storage/logs/laravel.log
*/
