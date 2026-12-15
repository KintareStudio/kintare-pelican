<?php

return [
    'navigation' => 'Kintare',
    'title' => 'Kintare Bridge',
    'cards' => [
        'binding' => 'Kintare Link',
        'loki' => 'Loki Agent',
        'connector' => 'Live Connector',
    ],
    'status' => [
        'unbound' => 'Not linked to a Kintare server profile yet.',
        'not_installed' => 'Loki agent not installed.',
        'not_configured' => 'No live connector configured.',
    ],
    'actions' => [
        'install_loki' => 'Install / Update Loki',
        'configure_connector' => 'Configure Connector',
    ],
    'fields' => [
        'restart_if_running' => 'Restart server if currently running',
        'connector_mode' => 'Connector Protocol',
    ],
    'notifications' => [
        'loki_installed' => 'Loki :version installed and startup updated.',
        'connector_configured' => ':mode configured on port :port.',
        'error' => 'Kintare operation failed',
    ],
];
