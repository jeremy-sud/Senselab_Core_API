<?php

return [
    /*
    |--------------------------------------------------------------------------
    | APIs Públicas de Costa Rica (Hacienda, RECOPE, ARESEP, BCCR)
    |--------------------------------------------------------------------------
    */
    'timeout' => (int) env('CR_PUBLIC_API_TIMEOUT', 8),
    'retries' => (int) env('CR_PUBLIC_API_RETRIES', 2),
    'retry_delay_ms' => (int) env('CR_PUBLIC_API_RETRY_DELAY_MS', 250),

    'hacienda' => [
        'base_url' => rtrim((string) env('CR_HACIENDA_PUBLIC_API_URL', 'https://api.hacienda.go.cr'), '/'),
        'cache_ttl' => [
            'contribuyente' => (int) env('CR_CACHE_TTL_CONTRIBUYENTE', 86400), // 24 horas
            'exoneracion' => (int) env('CR_CACHE_TTL_EXONERACION', 3600),      // 1 hora
            'tipo_cambio' => (int) env('CR_CACHE_TTL_TIPO_CAMBIO', 1800),      // 30 minutos
            'cabys' => (int) env('CR_CACHE_TTL_CABYS', 86400),                 // 24 horas
            'regimen_especial' => (int) env('CR_CACHE_TTL_REGIMEN_ESPECIAL', 43200), // 12 horas
        ],
    ],

    'recope' => [
        'base_url' => rtrim((string) env('CR_RECOPE_API_URL', 'https://api.recope.go.cr'), '/'),
        'cache_ttl' => (int) env('CR_CACHE_TTL_RECOPE', 21600), // 6 horas
    ],

    'aresep' => [
        'base_url' => rtrim((string) env('CR_ARESEP_API_URL', 'https://datos.aresep.go.cr/ws.datosabiertos/Services/IT'), '/'),
        'pliego_path' => (string) env('CR_ARESEP_PLIEGO_PATH', '/PliegoTarifario.svc/ObtenerPliegoTarifarioAutobus/0'),
        'autobus_path' => (string) env('CR_ARESEP_AUTOBUS_PATH', '/Autobus.svc/ObtenerInformacionParadasAutobusMapa'),
        'cache_ttl' => (int) env('CR_CACHE_TTL_ARESEP', 43200), // 12 horas
    ],

    'bccr' => [
        'base_url' => rtrim((string) env('CR_BCCR_WS_URL', 'https://gee.bccr.fi.cr/Indicadores/Suscripciones/WS/wsindicadoreseconomicos.asmx'), '/'),
        'token' => (string) env('BCCR_TOKEN', ''),
        'email' => (string) env('BCCR_EMAIL', ''),
        'nombre' => (string) env('BCCR_NOMBRE', 'SenselabCoreAPI'),
        'cache_ttl' => (int) env('CR_CACHE_TTL_BCCR', 3600), // 1 hora
        'indicadores' => [
            'tc_compra' => '317',
            'tc_venta' => '318',
            'tbp' => '423',
            'tpm' => '3541',
            'ipc' => '25482',
        ],
    ],
];
