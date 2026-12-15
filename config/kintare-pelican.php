<?php

return [
    'kintare_url' => env('KINTARE_PELICAN_KINTARE_URL', ''),
    'discovery_url' => env('KINTARE_PELICAN_DISCOVERY_URL', ''),
    'api_secret' => env('KINTARE_PELICAN_API_SECRET', ''),
    'webhook_url' => env('KINTARE_PELICAN_WEBHOOK_URL', ''),
    'webhook_secret' => env('KINTARE_PELICAN_WEBHOOK_SECRET', ''),
    'webhook_all_servers' => (bool) env('KINTARE_PELICAN_WEBHOOK_ALL_SERVERS', false),
    'loki_repository' => env('KINTARE_PELICAN_LOKI_REPOSITORY', 'KintareStudio/Loki'),
    'loki_auto_update' => (bool) env('KINTARE_PELICAN_LOKI_AUTO_UPDATE', true),
    'auto_configure_connector' => env('KINTARE_PELICAN_AUTO_CONFIGURE_CONNECTOR', 'rcon'),
    'signature_ttl_seconds' => (int) env('KINTARE_PELICAN_SIGNATURE_TTL', 300),
];
