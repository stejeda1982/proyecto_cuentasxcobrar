<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistroIntegracion extends Model
{
    protected $table = 'integracion_registros';

    protected $fillable = [
        'lote_carga_id',
        'clave_erp',
        'tipo_registro',
        'datos_originales',
        'datos_transformados',
        'estado',
        'mensaje_error',
        'usuario_id',
        'procesado_en',
    ];

    protected $casts = [
        'datos_originales' => 'array',
        'datos_transformados' => 'array',
        'procesado_en' => 'datetime',
    ];

    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteCarga::class, 'lote_carga_id');
    }

    public function fallo(): ?FalloIntegracion
    {
        return FalloIntegracion::where('entidad_id', $this->id)
            ->where('entidad_tipo', 'registro_integracion')
            ->latest('created_at')
            ->first();
    }

    public function estaProcesado(): bool
    {
        return in_array($this->estado, ['procesado', 'error', 'duplicado'], true);
    }

    public function esExitoso(): bool
    {
        return $this->estado === 'procesado';
    }

    public function esFallido(): bool
    {
        return $this->estado === 'error';
    }
}
