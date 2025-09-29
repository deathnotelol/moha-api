<?php

use Illuminate\Support\Facades\Route;

// ✅ Web routes (for Blade, session-based routes)
Route::middleware('web')->group(function () {
    Route::get('/', function () {
        return view('welcome');
    });
    
});

Route::group([
    'prefix' => 'laravel-filemanager',
    'middleware' => ['jwt.auth']
], function () {
    \UniSharp\LaravelFilemanager\Lfm::routes();
});
