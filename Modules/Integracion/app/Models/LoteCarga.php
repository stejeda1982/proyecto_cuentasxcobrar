<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Lote de carga desde el ERP (Fase 1), con contadores de progreso.
 *
 * @property int $id
 * @property string|null $nombre
 * @property string|null $fuente_erp
 * @property string $estado
 * @property int $total_registros
 * @property int $registros_procesados
 * @property int $registros_exitosos
 * @property int $registros_con_error
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Collection<int, RegistroIntegracion> $registros
 */
class LoteCarga extends Model
{
    protected $table = 'integracion_lote_cargas';

    protected $fillable = [
        'nombre',
        'fuente_erp',
        'estado',
        'total_registros',
        'registros_procesados',
        'registros_exitosos',
        'registros_con_error',
    ];

    protected $casts = [
        'total_registros' => 'integer',
        'registros_procesados' => 'integer',
        'registros_exitosos' => 'integer',
        'registros_con_error' => 'integer',
    ];

    /** @return HasMany<RegistroIntegracion, $this> */
    public function registros(): HasMany
    {
        return $this->hasMany(RegistroIntegracion::class, 'lote_carga_id');
    }

    public function obtenerEstadisticas(): array
    {
        return [
            'total' => $this->total_registros,
            'procesados' => $this->registros_procesados,
            'exitosos' => $this->registros_exitosos,
            'con_error' => $this->registros_con_error,
            'pendientes' => $this->total_registros - $this->registros_procesados,
            'porcentaje_completado' => $this->total_registros > 0
                ? round(($this->registros_procesados / $this->total_registros) * 100, 2)
                : 0,
        ];
    }

    public function haCompletado(): bool
    {
        // Completado: todos los registros procesados. El estado del lote se
        // actualiza aparte; no puede ser precondición de sí mismo.
        return $this->total_registros > 0
            && $this->registros_procesados >= $this->total_registros;
    }
}
