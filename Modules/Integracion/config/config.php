<?php

return [
    'name' => 'Integracion',

    /*
    |--------------------------------------------------------------------------
    | Fuente de datos del ERP (T1.2)
    |--------------------------------------------------------------------------
    | «demo» usa FuenteErpFalsa (entornos sin ERP); «api» usa ApiErpConnector
    | contra la API REST real con OAuth2 client_credentials.
    */
    'erp' => [
        'fuente' => env('INTEGRACION_ERP_FUENTE', 'demo'),

        'identificador' => env('INTEGRACION_ERP_NOMBRE', 'erp-rest'),
        'base_url' => env('INTEGRACION_ERP_URL', 'http://erp.example.test/api/v1'),
        'token_url' => env('INTEGRACION_ERP_TOKEN_URL', 'http://erp.example.test/oauth/token'),
        'client_id' => env('INTEGRACION_ERP_CLIENT_ID', ''),
        'client_secret' => env('INTEGRACION_ERP_CLIENT_SECRET', ''),
        'token_ttl' => (int) env('INTEGRACION_ERP_TOKEN_TTL', 1800),

        'timeout' => (int) env('INTEGRACION_ERP_TIMEOUT', 10),
        'reintentos' => (int) env('INTEGRACION_ERP_REINTENTOS', 2),
        'espera_reintento_ms' => (int) env('INTEGRACION_ERP_ESPERA_MS', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Carga batch nocturna (T1.4)
    |--------------------------------------------------------------------------
    */
    'carga' => [
        'hora' => env('INTEGRACION_CARGA_HORA', '01:00'),
        'entidades' => ['clientes', 'facturas', 'pagos'],
        'registros_por_lote' => 100,
        'reproceso_maximo_dias' => 31,
    ],

    /*
    |--------------------------------------------------------------------------
    | Snapshot diario de cartera (T1.11)
    |--------------------------------------------------------------------------
    */
    'snapshot' => [
        'hora' => env('INTEGRACION_SNAPSHOT_HORA', '01:45'),
        'dias_retencion' => (int) env('INTEGRACION_SNAPSHOT_RETENCION', 730),
    ],
];
