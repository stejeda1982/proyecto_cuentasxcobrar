<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seguridad\Models\Usuario;

/**
 * Registro histórico de un cambio de asignación de cartera (Fase 4,
 * T4.2, RF-ASI-02): quién tenía la cuenta, quién la recibe, quién
 * ejecutó el cambio, el motivo y la fecha (criterio de aceptación de
 * la fase). Inmutable: nunca se edita ni se borra, es la pista de
 * auditoría de la distribución de cartera.
 *
 * @property int $id
 * @property int $cliente_id
 * @property int|null $usuario_anterior_id
 * @property int|null $usuario_nuevo_id
 * @property int|null $usuario_accion_id
 * @property string $tipo
 * @property string $motivo
 * @property CarbonInterface $fecha
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 * @property-read Usuario|null $usuarioAnterior
 * @property-read Usuario|null $usuarioNuevo
 * @property-read Usuario|null $usuarioAccion
 */
class CambioAsignacion extends Model
{
    /** Tipos de cambio: primera asignación o reasignación de cartera. */
    public const TIPOS = ['asignacion', 'reasignacion'];

    protected $table = 'cartera_cambios_asignacion';

    protected $fillable = [
        'cliente_id',
        'usuario_anterior_id',
        'usuario_nuevo_id',
        'usuario_accion_id',
        'tipo',
        'motivo',
        'fecha',
    ];

    protected $casts = [
        'fecha' => 'datetime',
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuarioAnterior(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_anterior_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuarioNuevo(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_nuevo_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuarioAccion(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_accion_id');
    }
}
