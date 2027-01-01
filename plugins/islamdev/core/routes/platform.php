<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::domain(config('domains.platform'))->middleware('web')->group(function (): void {
    Route::view('/', 'core::landing.screens.index')->name('platform.home');
});
