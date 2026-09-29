<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

//
$result = DB::selectOne("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector AS distance");

dd($result, (float) $result->distance);

/*
docker-compose exec app php playground.php
docker-compose exec app tail -f storage/logs/laravel.log
*/
