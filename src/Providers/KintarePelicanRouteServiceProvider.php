<?php

namespace KintareStudio\KintarePelican\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;
use KintareStudio\KintarePelican\Http\Middleware\VerifyKintareSignature;

class KintarePelicanRouteServiceProvider extends RouteServiceProvider
{
    public function boot(): void
    {
        $this->routes(function (): void {
            $routesFile = plugin_path('kintare-pelican', 'routes/api.php');
            if (!is_file($routesFile)) {
                return;
            }

            Route::middleware(['api', VerifyKintareSignature::class])
                ->prefix('/api/kintare/v1')
                ->name('kintare-pelican.api.')
                ->group($routesFile);
        });
    }
}
