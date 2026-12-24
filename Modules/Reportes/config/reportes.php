<?php

declare(strict_types=1);

/**
 * Configuración del módulo Reportes (Fase 5, T5.1-T5.7).
 *
 * Los valores se externalizan aquí para afinar la operación sin tocar
 * código: ventana del DSO, meses de la serie CEI, límite de la API y
 * umbral de un request lento (observabilidad, RNF-PER-01).
 */
return [

    'name' => 'Reportes',

    // T5.2 / RF-REP-02: ventana móvil (días) de facturación del DSO.
    'dso' => [
        'ventana_dias' => env('REPORTES_DSO_VENTANA_DIAS', 30),
        // Máximo de fechas de snapshot en la serie para no calcular de más.
        'max_fechas_serie' => 90,
    ],

    // T5.2 / RF-REP-03: meses hacia atrás de la serie mensual de CEI.
    'cei' => [
        'meses' => env('REPORTES_CEI_MESES', 6),
    ],

    // T5.6/T5.7 / RNF-SEG-02: límite de peticiones por minuto de la API
    // v1 por usuario (o IP si no autenticada).
    'api' => [
        'rpm' => (int) env('REPORTES_API_RPM', 240),
    ],

    // T5.7 observabilidad: duración (ms) a partir de la cual un request
    // se registra como lento en el log estructurado (RNF-PER-01).
    'umbrales' => [
        'ms_lento' => (int) env('REPORTES_MS_LENTO', 3000),
    ],

    // T5.4 / RF-REP-05: alertas del tablero de operación.
    'tablero' => [
        'errores_pendientes' => (int) env('REPORTES_MAX_ERRORES_PENDIENTES', 50),
        // Días sin carga antes de alertar (la carga nocturna corre a diario).
        'dias_sin_carga' => 2,
    ],
];
