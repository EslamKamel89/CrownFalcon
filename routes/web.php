<?php

use Illuminate\Support\Facades\Route;


Route::domain(config('domains.platform'))->group(function () {
    Route::view('/', 'welcome')->name('platform.home');
});
