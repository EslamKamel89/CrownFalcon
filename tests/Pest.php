<?php

use IslamDev\Core\Tests\TestCase as CoreTestCase;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

pest()->extend(CoreTestCase::class)->in('../plugins/islamdev/core/tests/Feature');
