<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;

test('Core unit tests run without the Laravel test case', function (): void {
    expect($this)->not->toBeInstanceOf(LaravelTestCase::class);
});
