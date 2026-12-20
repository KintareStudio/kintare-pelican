@if ($linked)
    <form method="post" action="{{ route('kintare-pelican.auth.unlink') }}">
        @csrf
        <x-filament::dropdown.list.item type="submit">Unlink Kintare account</x-filament::dropdown.list.item>
    </form>
@elseif ($canLink)
    <x-filament::dropdown.list.item tag="a" :href="route('kintare-pelican.auth.redirect')">
        Link Kintare account
    </x-filament::dropdown.list.item>
@endif
