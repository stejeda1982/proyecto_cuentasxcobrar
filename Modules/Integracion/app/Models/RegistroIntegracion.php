<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro individual de una carga ERP (Fase 1), con datos originales y
 * transformados, y su estado de procesamiento.
 *
 * @property int $id
 * @property int $lote_carga_id
 * @property string|null $clave_erp
 * @property string|null $tipo_registro
 * @property array $datos_originales
 * @property array|null $datos_transformados
 * @property string $estado
 * @property string|null $mensaje_error
 * @property int|null $usuario_id
 * @property CarbonInterface|null $procesado_en
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read LoteCarga $lote
 */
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

    /** @return BelongsTo<LoteCarga, $this> */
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
