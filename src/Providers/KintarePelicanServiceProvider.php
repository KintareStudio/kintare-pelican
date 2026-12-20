<?php

namespace KintareStudio\KintarePelican\Providers;

use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use KintareStudio\KintarePelican\Models\KintareUserLink;
use KintareStudio\KintarePelican\Observers\ServerObserver;
use KintareStudio\KintarePelican\Observers\SubuserObserver;
use KintareStudio\KintarePelican\Services\KintareOidcService;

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
        $this->loadViewsFrom(
            plugin_path('kintare-pelican', 'resources/views'),
            'kintare-pelican'
        );

        Server::resolveRelationUsing(
            'kintareBinding',
            fn (Server $server) => $server->hasOne(KintareServerBinding::class, 'server_id', 'id')
        );

        User::resolveRelationUsing(
            'kintareLink',
            fn (User $user) => $user->hasOne(KintareUserLink::class, 'user_id', 'id')
        );

        Server::observe(ServerObserver::class);
        Subuser::observe(SubuserObserver::class);

        FilamentView::registerRenderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, function (): string {
            $user = Auth::user();
            if ($user === null) {
                return '';
            }
            $linked = $user->kintareLink()->exists();
            $canLink = app(KintareOidcService::class)->isEnabled();

            return view('kintare-pelican::filament.auth.kintare-account-link', compact('linked', 'canLink'))->render();
        });

        FilamentView::registerRenderHook(
            PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
            function (): string {
                /** @var KintareOidcService $oidc */
                $oidc = app(KintareOidcService::class);
                if (!$oidc->isEnabled()) {
                    return '';
                }

                return view('kintare-pelican::filament.auth.kintare-login-button')->render();
            }
        );
    }
}
