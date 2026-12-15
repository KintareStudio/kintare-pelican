<?php

namespace KintareStudio\KintarePelican;

use App\Contracts\Plugins\HasPluginSettings;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;

class KintarePelicanPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return 'kintare-pelican';
    }

    public function register(Panel $panel): void
    {
        $id = str($panel->getId())->title();

        $panel->discoverPages(
            plugin_path($this->getId(), "src/Filament/$id/Pages"),
            "KintareStudio\\KintarePelican\\Filament\\$id\\Pages"
        );
        $panel->discoverResources(
            plugin_path($this->getId(), "src/Filament/$id/Resources"),
            "KintareStudio\\KintarePelican\\Filament\\$id\\Resources"
        );
        $panel->discoverWidgets(
            plugin_path($this->getId(), "src/Filament/$id/Widgets"),
            "KintareStudio\\KintarePelican\\Filament\\$id\\Widgets"
        );
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return [
            'kintare_url' => (string) config('kintare-pelican.kintare_url', ''),
            'discovery_url' => (string) config('kintare-pelican.discovery_url', ''),
            'api_secret' => (string) config('kintare-pelican.api_secret', ''),
            'webhook_url' => (string) config('kintare-pelican.webhook_url', ''),
            'webhook_secret' => (string) config('kintare-pelican.webhook_secret', ''),
            'webhook_all_servers' => (bool) config('kintare-pelican.webhook_all_servers', false),
            'loki_repository' => (string) config('kintare-pelican.loki_repository', 'KintareStudio/Loki'),
            'loki_auto_update' => (bool) config('kintare-pelican.loki_auto_update', true),
            'auto_configure_connector' => (string) config('kintare-pelican.auto_configure_connector', 'rcon'),
        ];
    }

    public function getSettingsForm(): array
    {
        return [
            Section::make('Kintare Connection')
                ->description('Configure how Kintare Accounts & Realms authenticate with this Pelican Panel.')
                ->columns(2)
                ->schema([
                    TextInput::make('kintare_url')
                        ->label('Kintare Accounts URL')
                        ->placeholder('https://accounts.example.com')
                        ->url()
                        ->required(),
                    TextInput::make('discovery_url')
                        ->label('Discovery URL (optional)')
                        ->placeholder('https://auth.example.com')
                        ->helperText('Used for /authlib-injector metadata URL. Defaults to Kintare Accounts URL.')
                        ->url(),
                    TextInput::make('api_secret')
                        ->label('Bridge API Secret')
                        ->password()
                        ->revealable()
                        ->required()
                        ->minLength(24)
                        ->helperText('Shared secret used to authenticate /api/kintare/v1/* requests via Bearer or HMAC-SHA256.')
                        ->columnSpanFull(),
                ]),
            Section::make('Real-Time Webhooks')
                ->description('Push server lifecycle events directly to Kintare without polling.')
                ->columns(2)
                ->schema([
                    TextInput::make('webhook_url')
                        ->label('Webhook Endpoint URL')
                        ->placeholder('https://accounts.example.com/internal/pelican/webhook')
                        ->url(),
                    TextInput::make('webhook_secret')
                        ->label('Webhook Signing Secret')
                        ->password()
                        ->revealable()
                        ->helperText('Defaults to the Bridge API Secret if left blank.'),
                    Toggle::make('webhook_all_servers')
                        ->label('Emit webhooks for unbound servers too')
                        ->inline(false),
                ]),
            Section::make('Loki & Minecraft Connector')
                ->description('Defaults used when binding or provisioning Minecraft Realms.')
                ->columns(2)
                ->schema([
                    TextInput::make('loki_repository')
                        ->label('Loki GitHub Repository')
                        ->default('KintareStudio/Loki')
                        ->required(),
                    Select::make('auto_configure_connector')
                        ->label('Default Live Connector')
                        ->options([
                            'rcon' => 'RCON (compatible with all Minecraft versions)',
                            'management' => 'Management Server (Minecraft 1.21.9+ JSON-RPC)',
                            'none' => 'Disabled (manual setup)',
                        ])
                        ->default('rcon')
                        ->required(),
                    Toggle::make('loki_auto_update')
                        ->label('Enable Loki automatic updates (-DLoki.auto_update=true)')
                        ->default(true)
                        ->inline(false),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $this->writeToEnvironment([
            'KINTARE_PELICAN_KINTARE_URL' => rtrim((string) ($data['kintare_url'] ?? ''), '/'),
            'KINTARE_PELICAN_DISCOVERY_URL' => rtrim((string) ($data['discovery_url'] ?? ''), '/'),
            'KINTARE_PELICAN_API_SECRET' => (string) ($data['api_secret'] ?? ''),
            'KINTARE_PELICAN_WEBHOOK_URL' => trim((string) ($data['webhook_url'] ?? '')),
            'KINTARE_PELICAN_WEBHOOK_SECRET' => (string) ($data['webhook_secret'] ?? ''),
            'KINTARE_PELICAN_WEBHOOK_ALL_SERVERS' => !empty($data['webhook_all_servers']) ? 'true' : 'false',
            'KINTARE_PELICAN_LOKI_REPOSITORY' => trim((string) ($data['loki_repository'] ?? 'KintareStudio/Loki')),
            'KINTARE_PELICAN_LOKI_AUTO_UPDATE' => !empty($data['loki_auto_update']) ? 'true' : 'false',
            'KINTARE_PELICAN_AUTO_CONFIGURE_CONNECTOR' => (string) ($data['auto_configure_connector'] ?? 'rcon'),
        ]);

        Notification::make()
            ->title('Kintare Bridge settings saved')
            ->success()
            ->send();
    }
}
