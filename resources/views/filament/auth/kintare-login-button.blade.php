<div class="mt-4 pt-4 border-t border-gray-200 dark:border-white/10">
    <a
        href="{{ route('kintare-pelican.auth.redirect') }}"
        class="fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus-visible:ring-2 rounded-lg gap-1.5 px-3 py-2 text-sm inline-grid shadow-sm bg-white text-gray-950 hover:bg-gray-50 dark:bg-white/5 dark:text-white dark:hover:bg-white/10 ring-1 ring-gray-950/10 dark:ring-white/20 w-full"
    >
        <span class="inline-flex items-center justify-center gap-2">
            <img src="data:image/png;base64,{{ base64_encode(file_get_contents(plugin_path('kintare-pelican', 'resources/kintare-logo.png'))) }}" alt="" width="20" height="20">
            <span>Sign in with Kintare</span>
        </span>
    </a>
</div>
