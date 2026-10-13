<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->in(
    'Feature',
    '../plugins/islamdev/core/tests/Feature/PackageLoading'
);
