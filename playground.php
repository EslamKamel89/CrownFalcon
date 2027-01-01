<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

$allowedEnvironments = ['local', 'testing'];
if (PHP_SAPI !== 'cli' || ! in_array(getenv('APP_ENV'), $allowedEnvironments, true)) {
    exit(1);
}

require __DIR__ . '/vendor/autoload.php';

/** @var Application $app */
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment(...$allowedEnvironments)) {
    exit(1);
}
/*
Add temporary experiments here. Run with
cfapp php playground.php
*/

prd('Hello World');
