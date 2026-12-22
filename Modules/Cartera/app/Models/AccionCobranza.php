<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seguridad\Models\Usuario;

/**
 * Acción de cobranza sobre un cliente (Fase 3): llamada, carta, email, sms
 * o escalación, con resultado y monto cobrado.
 *
 * @property int $id
 * @property int $cliente_id
 * @property string $tipo_accion
 * @property CarbonInterface $fecha_programada
 * @property CarbonInterface|null $fecha_realizacion
 * @property string $estado
 * @property string|null $resultado
 * @property string|null $monto_cobrado
 * @property string|null $metodo_comunicacion
 * @property string|null $descripcion
 * @property int|null $usuario_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 */
class AccionCobranza extends Model
{
    protected $table = 'cartera_accion_cobranza';

    protected $fillable = [
        'cliente_id',
        'tipo_accion',        // 'llamada', ' carta', 'email', 'sms', 'notificacion'
        'fecha_programada',   // cuándo se realizó o debe realizarse
        'fecha_realizacion',  // cuándo se realizó de verdad (nullable)
        'estado',             // 'pendiente', 'realizada', 'cancelada', 'postergada'
        'resultado',          // 'pago_aceptado', 'pago_parcial', 'no_contestó', 'compromiso'
        'monto_cobrado',      // monto efectivamente cobrado en la acción
        'metodo_comunicacion', // 'telefono', 'email', 'sms', 'correos'
        'descripcion',        // observaciones de la acción
        'usuario_id',         // quién realizó la acción
    ];

    protected $casts = [
        'fecha_programada' => 'datetime',
        'fecha_realizacion' => 'datetime',
        'monto_cobrado' => 'decimal:2',
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** Usuario que registró o realizó la acción (Fase 3, T3.2). */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Verificar si la acción está vencida (programada pero no realizada).
     */
    public function estaVencida(): bool
    {
        return $this->estado === 'pendiente' && $this->fecha_programada < now() && $this->fecha_realizacion === null;
    }

    /**
     * Obtener texto formateado del estado.
     */
    public function getEstadoTexto(): string
    {
        return match ($this->estado) {
            'pendiente' => 'Pendiente',
            'realizada' => 'Realizada',
            'cancelada' => 'Cancelada',
            'postergada' => 'Postergada',
            default => $this->estado,
        };
    }

    /**
     * Obtener clasificación de prioridad.
     *
     * @return string 'baja', 'media', 'alta', 'critica'
     */
    public function getPrioridad(): string
    {
        return match (true) {
            $this->estaVencida() || in_array($this->tipo_accion, ['carta', 'escalacion']) => 'critica',
            in_array($this->tipo_accion, ['llamada', 'sms']) => 'alta',
            in_array($this->tipo_accion, ['email', 'notificacion']) => 'media',
            default => 'baja',
        };
    }
}
