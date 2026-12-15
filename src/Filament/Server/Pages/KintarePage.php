<?php

namespace KintareStudio\KintarePelican\Filament\Server\Pages;

use App\Models\Server;
use App\Traits\Filament\BlockAccessInConflict;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use KintareStudio\KintarePelican\Models\KintareServerBinding;
use KintareStudio\KintarePelican\Services\ConnectorSetupService;
use KintareStudio\KintarePelican\Services\LokiInstallerService;
use Throwable;

class KintarePage extends Page
{
    use BlockAccessInConflict;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-plug-connected';

    protected static ?string $slug = 'kintare';

    protected static ?int $navigationSort = 40;

    protected string $view = 'kintare-pelican::filament.server.pages.kintare';

    public static function canAccess(): bool
    {
        return parent::canAccess() && (bool) config('kintare-pelican.show_server_page', true);
    }

    public static function getNavigationLabel(): string
    {
        return __('kintare-pelican::kintare.navigation');
    }

    public function getTitle(): string
    {
        return __('kintare-pelican::kintare.title');
    }

    public function getBinding(): ?KintareServerBinding
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return KintareServerBinding::query()
            ->where('server_id', $server->id)
            ->first();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('install_loki')
                ->label(__('kintare-pelican::kintare.actions.install_loki'))
                ->icon('tabler-download')
                ->color('primary')
                ->form([
                    Toggle::make('restart_if_running')
                        ->label(__('kintare-pelican::kintare.fields.restart_if_running'))
                        ->default(true),
                ])
                ->action(function (array $data, LokiInstallerService $installer): void {
                    /** @var Server $server */
                    $server = Filament::getTenant();

                    try {
                        $result = $installer->install($server, null, (bool) ($data['restart_if_running'] ?? true));

                        Notification::make()
                            ->title(__('kintare-pelican::kintare.notifications.loki_installed', ['version' => $result['version']]))
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('kintare-pelican::kintare.notifications.error'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('configure_connector')
                ->label(__('kintare-pelican::kintare.actions.configure_connector'))
                ->icon('tabler-terminal-2')
                ->color('gray')
                ->form([
                    Select::make('mode')
                        ->label(__('kintare-pelican::kintare.fields.connector_mode'))
                        ->options([
                            'rcon' => 'RCON',
                            'management' => 'Management Server (1.21.9+)',
                        ])
                        ->default((string) config('kintare-pelican.auto_configure_connector', 'rcon'))
                        ->required(),
                ])
                ->action(function (array $data, ConnectorSetupService $connector): void {
                    /** @var Server $server */
                    $server = Filament::getTenant();

                    try {
                        $result = $connector->configure($server, (string) $data['mode']);

                        Notification::make()
                            ->title(__('kintare-pelican::kintare.notifications.connector_configured', [
                                'mode' => $result['mode'],
                                'port' => $result['port'],
                            ]))
                            ->body("Host: {$result['host']}:{$result['port']}")
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('kintare-pelican::kintare.notifications.error'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
