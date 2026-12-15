<?php

return [
    'navigation' => 'Kintare',
    'title' => 'Kintare Bridge',
    'cards' => [
        'binding' => 'Vínculo Kintare',
        'loki' => 'Agente Loki',
        'connector' => 'Conector en vivo',
    ],
    'status' => [
        'unbound' => 'Aún no está vinculado a un perfil de servidor en Kintare.',
        'not_installed' => 'Agente Loki no instalado.',
        'not_configured' => 'Sin conector en vivo configurado.',
    ],
    'actions' => [
        'install_loki' => 'Instalar / Actualizar Loki',
        'configure_connector' => 'Configurar conector',
    ],
    'fields' => [
        'restart_if_running' => 'Reiniciar el servidor si está encendido',
        'connector_mode' => 'Protocolo del conector',
    ],
    'notifications' => [
        'loki_installed' => 'Loki :version instalado y arranque actualizado.',
        'connector_configured' => ':mode configurado en el puerto :port.',
        'error' => 'Error en la operación de Kintare',
    ],
];
