<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Illuminate\Database\Eloquent\Model;

class ColaProcesamiento extends Model
{
    protected $table = 'integracion_cola_procesamiento';

    protected $fillable = [
        'tipo_tarea',
        'entidad_id',
        'entidad_tipo',
        'estado',
        'datos_tarea',
        'intento',
        'proximo_intento',
    ];

    protected $casts = [
        'datos_tarea' => 'array',
        'proximo_intento' => 'datetime',
    ];

    public function siguienteProximoIntento(): \DateTime
    {
        // Backoff exponencial: 1min, 5min, 15min, 30min, 1h
        $backoffs = [1, 5, 15, 30];
        $index = min($this->intento - 1, count($backoffs) - 1);
        $minutos = $backoffs[$index];

        return new \DateTime("+{$minutos} minutes");
    }

    public function puedeReintentar(): bool
    {
        // Máximo 5 reintentos
        return $this->intento < 5 && $this->estado === 'fallo';
    }
}
