<?php

namespace KintareStudio\KintarePelican\Providers;

use App\Models\Server;
use Illuminate\Support\ServiceProvider;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use KintareStudio\KintarePelican\Observers\ServerObserver;

class KintarePelicanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            plugin_path('kintare-pelican', 'config/kintare-pelican.php'),
            'kintare-pelican'
        );
    }

    public function boot(): void
    {
        Server::resolveRelationUsing(
            'kintareBinding',
            fn (Server $server) => $server->hasOne(KintareServerBinding::class, 'server_id', 'id')
        );

        Server::observe(ServerObserver::class);
    }
}
