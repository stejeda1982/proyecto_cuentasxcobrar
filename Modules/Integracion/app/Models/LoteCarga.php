<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        return $this->estado === 'completed' && $this->registros_procesados >= $this->total_registros;
    }
}
