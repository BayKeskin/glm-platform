<?php

use App\Http\Controllers\Reader\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'show'])->name('O-01');
