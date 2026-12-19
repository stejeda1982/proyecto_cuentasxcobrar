<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Versión de un maestro de cliente con fecha de vigencia (T1.12,
 * RF-INT-10): los cambios relevantes detectados en la carga del ERP
 * quedan versionados; la versión vigente es la de fecha_vigencia más
 * reciente con fecha_fin nula.
 *
 * @property int $id
 * @property int $cliente_id
 * @property string|null $limite_credito
 * @property string|null $condicion_pago
 * @property string $estado_credito
 * @property string $fecha_vigencia
 * @property string|null $fecha_fin
 * @property string $origen_cambio
 * @property array|null $datos_erp
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 */
class ClienteVersion extends Model
{
    protected $table = 'cartera_cliente_versiones';

    protected $fillable = [
        'cliente_id',
        'limite_credito',
        'condicion_pago',
        'estado_credito',
        'fecha_vigencia',
        'fecha_fin',
        'origen_cambio',
        'datos_erp',
    ];

    protected $casts = [
        'limite_credito' => 'decimal:2',
        'fecha_vigencia' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
        'datos_erp' => 'array',
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }
}
