<?php

use Illuminate\Support\Facades\Route;

Route::domain(config('domains.platform'))->group(function (): void {
    Route::view('/', 'core::localization.platform-home')->name('platform.home');
});
