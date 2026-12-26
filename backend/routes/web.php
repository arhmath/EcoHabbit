<?php

use Illuminate\Support\Facades\Route;

// Route::view avoids Closures so `php artisan route:cache` succeeds during Docker boot.
Route::view('/', 'welcome');

