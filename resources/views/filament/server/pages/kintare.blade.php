<x-filament-panels::page>
    <div wire:init="refreshDiagnostics" class="space-y-4" aria-live="polite">
        @if ($diagnostics === [])
            <x-filament::section>
                <p class="text-sm text-gray-500">{{ __('kintare-pelican::kintare.status.loading') }}</p>
            </x-filament::section>
        @else
            @php
                $link = $diagnostics['link'];
                $loki = $diagnostics['loki'];
                $power = $diagnostics['power'];
                $powerLabel = __('kintare-pelican::kintare.power.' . $power);
                $lokiColor = match ($loki['state']) {
                    'loki_seen' => 'success',
                    'multiple_agents', 'missing_file', 'provider_unknown', 'provider_mismatch', 'running_other_provider', 'startup_issue' => 'warning',
                    default => 'gray',
                };
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span>{{ __('kintare-pelican::kintare.fields.wings') }}</span>
                    <x-filament::badge :color="$power === 'running' ? 'success' : 'gray'">
                        {{ $powerLabel === 'kintare-pelican::kintare.power.' . $power ? $power : $powerLabel }}
                    </x-filament::badge>
                </div>
                <p class="text-xs text-gray-500">
                    {{ __('kintare-pelican::kintare.fields.checked_at') }}
                    <time datetime="{{ $diagnostics['checked_at'] }}">{{ \Illuminate\Support\Carbon::parse($diagnostics['checked_at'])->format('Y-m-d H:i:s T') }}</time>
                </p>
            </div>

            <x-filament::section>
                <x-slot name="heading">{{ __('kintare-pelican::kintare.cards.binding') }}</x-slot>
                <div class="space-y-3 text-sm">
                    <x-filament::badge :color="$link['state'] === 'linked' ? 'success' : 'gray'">
                        {{ __('kintare-pelican::kintare.status.' . $link['state']) }}
                    </x-filament::badge>
                    @if ($link['id'])
                        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.profile') }}</dt><dd class="break-all">{{ $link['name'] ?? $link['id'] }}</dd></div>
                            @if ($link['control_mode'] === 'REALM' && $link['state'] === 'linked')
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.realm_owner') }}</dt><dd>{{ $link['owner'] ?? __('kintare-pelican::kintare.status.owner_unassigned') }}</dd></div>
                            @endif
                            @if ($link['realm_id'] && $link['control_mode'] === 'REALM')
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.realm_id') }}</dt><dd>{{ $link['realm_id'] }}</dd></div>
                            @endif
                            @if ($link['minecraft'])
                                <div><dt class="text-xs text-gray-500">Minecraft</dt><dd>{{ $link['minecraft'] }}</dd></div>
                            @endif
                            @if ($link['runtime_mode'])
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.integration') }}</dt><dd>Pelican {{ $link['runtime_mode'] }}</dd></div>
                            @endif
                            @if ($link['runtime_status'])
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.accounts_status') }}</dt><dd>{{ $link['active'] === false ? __('kintare-pelican::kintare.status.inactive') : $link['runtime_status'] }}</dd></div>
                            @endif
                        </dl>
                    @endif
                    @if ($link['accounts_url'])
                        <x-filament::link :href="$link['accounts_url']" target="_blank" rel="noopener noreferrer">
                            {{ __('kintare-pelican::kintare.actions.open_accounts') }}
                        </x-filament::link>
                    @endif
                </div>
            </x-filament::section>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <x-filament::section>
                    <x-slot name="heading">{{ __('kintare-pelican::kintare.cards.connector') }}</x-slot>
                    <div class="space-y-4 text-sm">
                        @foreach ($diagnostics['connectors'] as $mode => $connector)
                            <div class="space-y-2">
                                <p class="font-medium">{{ $mode === 'rcon' ? 'RCON' : 'Minecraft Server Management Protocol' }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <x-filament::badge color="gray">{{ __('kintare-pelican::kintare.status.' . match ($connector['enabled']) { true => 'enabled', false => 'disabled', null => 'unknown' }) }}</x-filament::badge>
                                    @if ($connector['selected'])
                                        <x-filament::badge :color="match ($connector['status']) { 'verified' => 'success', 'unreachable' => 'warning', default => 'gray' }">
                                            {{ __('kintare-pelican::kintare.status.connector_' . $connector['status']) }}
                                        </x-filament::badge>
                                    @endif
                                </div>
                                <dl class="grid gap-2 sm:grid-cols-2">
                                    @if ($connector['enabled'] && $connector['port'] !== null)
                                        <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.bind_port') }}</dt><dd>{{ $connector['port'] === 0 ? __('kintare-pelican::kintare.status.automatic') : $connector['port'] }}</dd></div>
                                    @endif
                                    @if ($connector['saved_port'])
                                        <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.saved_port') }}</dt><dd>{{ $connector['saved_port'] }}</dd></div>
                                    @endif
                                    @if ($connector['endpoint_port'])
                                        <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.accounts_port') }}</dt><dd>{{ $connector['endpoint_port'] }}</dd></div>
                                    @endif
                                    @if ($connector['version'])
                                        <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.reported_version') }}</dt><dd>{{ $connector['version'] }}</dd></div>
                                    @endif
                                    @if ($mode === 'management' && $connector['enabled'] && $connector['tls'] !== null)
                                        <div><dt class="text-xs text-gray-500">TLS</dt><dd>{{ __('kintare-pelican::kintare.status.' . ($connector['tls'] ? 'yes' : 'no')) }}</dd></div>
                                    @endif
                                </dl>
                            </div>
                        @endforeach
                        <p class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.status.connector_help') }}</p>
                    </div>
                </x-filament::section>

                <x-filament::section>
                    <x-slot name="heading">{{ __('kintare-pelican::kintare.cards.loki') }}</x-slot>
                    <div class="space-y-3 text-sm">
                        <x-filament::badge :color="$lokiColor">{{ __('kintare-pelican::kintare.status.' . $loki['state']) }}</x-filament::badge>
                        <dl class="grid gap-3 sm:grid-cols-2">
                            @if ($loki['jar'])
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.jar') }}</dt><dd class="break-all">{{ $loki['jar'] }} <span class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.status.' . match ($loki['file_present']) { true => 'present', false => 'absent', null => 'unknown' }) }}</span></dd></div>
                            @endif
                            @if ($loki['installed_version'])
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.installed_version') }}</dt><dd>{{ $loki['installed_version'] }} @if ($loki['installed_at']) <span class="text-xs text-gray-500">{{ \Illuminate\Support\Carbon::parse($loki['installed_at'])->toDateString() }}</span> @endif</dd></div>
                            @endif
                            @if ($loki['observed_version'])
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.observed_version') }}</dt><dd>{{ $loki['observed_version'] }}</dd></div>
                            @endif
                            @if ($loki['jar'])
                                <div><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.auto_update') }}</dt><dd>{{ __('kintare-pelican::kintare.status.' . ($loki['auto_update'] ? 'yes' : 'no')) }}</dd></div>
                            @endif
                            @if ($loki['provider'])
                                <div class="sm:col-span-2"><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.provider') }}</dt><dd class="break-all">{{ $loki['provider'] }}</dd></div>
                            @endif
                            @if ($loki['state'] === 'provider_mismatch')
                                <div class="sm:col-span-2"><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.expected_provider') }}</dt><dd class="break-all">{{ $loki['expected_provider'] }}</dd></div>
                            @endif
                            @if ($loki['running_provider'] && $loki['running_provider'] !== $loki['provider'])
                                <div class="sm:col-span-2"><dt class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.fields.running_provider') }}</dt><dd class="break-all">{{ $loki['running_provider'] }}</dd></div>
                            @endif
                        </dl>
                        @if ($loki['update_failed'])
                            <p>{{ __('kintare-pelican::kintare.status.update_failed') }}</p>
                        @endif
                        @if ($loki['state'] === 'loki_seen')
                            <p class="text-xs text-gray-500">{{ __('kintare-pelican::kintare.status.loki_seen_help') }}</p>
                        @endif
                    </div>
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
