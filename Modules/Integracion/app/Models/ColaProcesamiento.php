<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Tarea pendiente de la cola de procesamiento (Fase 1), con reintentos y
 * backoff exponencial.
 *
 * @property int $id
 * @property string|null $tipo_tarea
 * @property int|null $entidad_id
 * @property string|null $entidad_tipo
 * @property string $estado
 * @property array $datos_tarea
 * @property int $intento
 * @property CarbonInterface|null $proximo_intento
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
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
