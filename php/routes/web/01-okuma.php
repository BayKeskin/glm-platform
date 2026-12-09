<?php

use App\Http\Controllers\Reader\ReaderController;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

Route::get(Screens::pattern('O-02'), [ReaderController::class, 'theme'])->name('O-02');
Route::get(Screens::pattern('O-03'), [ReaderController::class, 'corner'])->name('O-03');
Route::get(Screens::pattern('O-04'), [ReaderController::class, 'list'])->name('O-04');
Route::get(Screens::pattern('O-05'), [ReaderController::class, 'work'])->name('O-05');
Route::get(Screens::pattern('O-06'), [ReaderController::class, 'part'])->name('O-06');
