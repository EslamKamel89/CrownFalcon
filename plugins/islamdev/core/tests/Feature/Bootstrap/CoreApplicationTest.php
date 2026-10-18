<?php

namespace IslamDev\Core\Tests\Feature\Bootstrap;

use IslamDev\Core\Tests\TestCase as CoreTestCase;

it('serves the platform home through the package application test base', function () {
    expect($this)->toBeInstanceOf(CoreTestCase::class);

    $this->get(route('platform.home'))->assertOk();
});
