<?php

use Illuminate\Support\Facades\Route;
use KintareStudio\KintarePelican\Http\Controllers\KintareAuthController;

Route::prefix('/auth/kintare')->name('kintare-pelican.auth.')->group(function (): void {
    Route::get('/redirect', [KintareAuthController::class, 'redirect'])->name('redirect');
    Route::get('/callback', [KintareAuthController::class, 'callback'])->name('callback');
    Route::post('/unlink', [KintareAuthController::class, 'unlink'])->middleware('auth')->name('unlink');
});
