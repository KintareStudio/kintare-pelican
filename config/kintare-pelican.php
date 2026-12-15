<?php

return [
    'connection_id' => env('KINTARE_PELICAN_CONNECTION_ID', ''),
    'kintare_url' => env('KINTARE_PELICAN_KINTARE_URL', ''),
    'discovery_url' => env('KINTARE_PELICAN_DISCOVERY_URL', ''),
    'webhook_url' => env('KINTARE_PELICAN_WEBHOOK_URL', ''),
    'private_key' => env('KINTARE_PELICAN_PRIVATE_KEY', ''),
    'public_key' => env('KINTARE_PELICAN_PUBLIC_KEY', ''),
    'webhook_all_servers' => (bool) env('KINTARE_PELICAN_WEBHOOK_ALL_SERVERS', false),
    'loki_repository' => env('KINTARE_PELICAN_LOKI_REPOSITORY', 'KintareStudio/Loki'),
    'loki_auto_update' => (bool) env('KINTARE_PELICAN_LOKI_AUTO_UPDATE', true),
    'auto_configure_connector' => env('KINTARE_PELICAN_AUTO_CONFIGURE_CONNECTOR', 'rcon'),
    'show_server_page' => (bool) env('KINTARE_PELICAN_SHOW_SERVER_PAGE', true),
];
