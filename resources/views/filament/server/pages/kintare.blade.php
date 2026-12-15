<x-filament-panels::page>
    @php
        $binding = $this->getBinding();
    @endphp

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <x-filament::section>
            <x-slot name="heading">{{ __('kintare-pelican::kintare.cards.binding') }}</x-slot>
            @if ($binding && $binding->kintare_server_id)
                <p class="text-sm font-medium">{{ $binding->kintare_server_id }}</p>
                <p class="text-xs text-gray-500 mt-1">{{ $binding->control_mode }}</p>
            @else
                <p class="text-sm text-gray-500">{{ __('kintare-pelican::kintare.status.unbound') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('kintare-pelican::kintare.cards.loki') }}</x-slot>
            @if ($binding && $binding->loki_version)
                <p class="text-sm font-medium">{{ $binding->loki_version }}</p>
                <p class="text-xs text-gray-500 mt-1">
                    {{ $binding->loki_installed_at?->diffForHumans() }}
                </p>
            @else
                <p class="text-sm text-gray-500">{{ __('kintare-pelican::kintare.status.not_installed') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ __('kintare-pelican::kintare.cards.connector') }}</x-slot>
            @if ($binding && $binding->connector_mode)
                <p class="text-sm font-medium">{{ $binding->connector_mode }} :{{ $binding->connector_port }}</p>
            @else
                <p class="text-sm text-gray-500">{{ __('kintare-pelican::kintare.status.not_configured') }}</p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
