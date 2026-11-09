<?php

use Illuminate\Support\Facades\Route;

Route::domain(config('domains.platform'))
    ->middleware('core.platform')
    ->name('platform.')
    ->group(function (): void {
        Route::view('/', 'core::localization.platform-home')->name('home');
    });
