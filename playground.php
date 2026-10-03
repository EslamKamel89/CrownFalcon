<?php

use App\Models\Tenant;
use Filament\Facades\Filament;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Redis;

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

//
$guard = Auth::guard(
    pr(Filament::getPanel('admin')->getAuthGuard(), d: true)
);


/*
docker-compose exec app php playground.php
docker-compose exec app tail -f storage/logs/laravel.log
*/
