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
            $apiRoutes = plugin_path('kintare-pelican', 'routes/api.php');
            if (is_file($apiRoutes)) {
                Route::middleware(['api', VerifyKintareSignature::class])
                    ->prefix('/api/kintare/v1')
                    ->name('kintare-pelican.api.')
                    ->group($apiRoutes);
            }

            $webRoutes = plugin_path('kintare-pelican', 'routes/web.php');
            if (is_file($webRoutes)) {
                Route::middleware(['web'])
                    ->group($webRoutes);
            }
        });
    }
}
