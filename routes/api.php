<?php

use Illuminate\Support\Facades\Route;
use KintareStudio\KintarePelican\Http\Controllers\DiscoveryController;
use KintareStudio\KintarePelican\Http\Controllers\FileController;
use KintareStudio\KintarePelican\Http\Controllers\KintareSetupController;
use KintareStudio\KintarePelican\Http\Controllers\ServerController;
use KintareStudio\KintarePelican\Http\Controllers\SubuserController;

Route::get('/health', [DiscoveryController::class, 'health'])->name('health');
Route::get('/discovery', [DiscoveryController::class, 'discovery'])->name('discovery');
Route::get('/users/links', [SubuserController::class, 'links'])->name('users.links');

Route::prefix('/servers')->name('servers.')->group(function (): void {
    Route::get('/', [ServerController::class, 'index'])->name('index');
    Route::post('/', [ServerController::class, 'store'])->name('store');

    Route::prefix('/{server}')->group(function (): void {
        Route::get('/', [ServerController::class, 'show'])->name('show');
        Route::delete('/', [ServerController::class, 'destroy'])->name('destroy');
        Route::post('/bind', [ServerController::class, 'bind'])->name('bind');
        Route::delete('/bind', [ServerController::class, 'unbind'])->name('unbind');
        Route::post('/power', [ServerController::class, 'power'])->name('power');
        Route::post('/command', [ServerController::class, 'command'])->name('command');
        Route::patch('/build', [ServerController::class, 'updateBuild'])->name('build');
        Route::patch('/startup', [ServerController::class, 'updateStartup'])->name('startup');
        Route::post('/transfer', [ServerController::class, 'transfer'])->name('transfer');
        Route::delete('/transfer', [ServerController::class, 'cancelTransfer'])->name('transfer.cancel');
        Route::post('/loki', [KintareSetupController::class, 'installLoki'])->name('loki');
        Route::post('/connector', [KintareSetupController::class, 'configureConnector'])->name('connector');
        Route::post('/rcon', [KintareSetupController::class, 'console'])->name('rcon');
        Route::get('/players', [KintareSetupController::class, 'players'])->name('players');
        Route::get('/whitelist', [KintareSetupController::class, 'whitelist'])->name('whitelist');
        Route::patch('/whitelist', [KintareSetupController::class, 'patchWhitelist'])->name('whitelist.update');
        Route::put('/whitelist', [KintareSetupController::class, 'syncWhitelist'])->name('whitelist.sync');

        Route::prefix('/subusers')->name('subusers.')->group(function (): void {
            Route::get('/', [SubuserController::class, 'index'])->name('index');
            Route::put('/', [SubuserController::class, 'upsert'])->name('upsert');
            Route::delete('/{target}', [SubuserController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('/files')->name('files.')->group(function (): void {
            Route::get('/list', [FileController::class, 'list'])->name('list');
            Route::get('/contents', [FileController::class, 'contents'])->name('contents');
            Route::post('/write', [FileController::class, 'write'])->name('write');
            Route::post('/download', [FileController::class, 'downloadUrl'])->name('download');
            Route::post('/upload-url', [FileController::class, 'uploadUrl'])->name('upload-url');
            Route::post('/upload', [FileController::class, 'upload'])->name('upload');
            Route::post('/delete', [FileController::class, 'delete'])->name('delete');
            Route::post('/pull', [FileController::class, 'pull'])->name('pull');
            Route::post('/compress', [FileController::class, 'compress'])->name('compress');
            Route::post('/decompress', [FileController::class, 'decompress'])->name('decompress');
        });
    });
});
