<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seguridad\Models\Usuario;

/**
 * Conciliación de cartera con su ciclo de vida (Fase 3, T3.3,
 * RF-COB-04): abierta → en revisión → cerrada. La máquina de estados
 * del dominio gobierna las transiciones; la autorización (solo el
 * supervisor cierra/aprueba) vive en la Policy de T3.5. El hallazgo se
 * documenta para su resolución en el ERP (RF-COB-08) sin modificar
 * datos contables del sistema.
 *
 * @property int $id
 * @property int $cliente_id
 * @property int|null $factura_id
 * @property string $tipo
 * @property string $estado
 * @property string $monto_reclamado
 * @property string|null $monto_reconocido
 * @property string|null $hallazgo
 * @property string|null $resolucion_erp
 * @property int|null $usuario_id
 * @property int|null $supervisor_id
 * @property CarbonInterface $fecha_apertura
 * @property CarbonInterface|null $fecha_revision
 * @property CarbonInterface|null $fecha_cierre
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 * @property-read Factura|null $factura
 */
class Conciliacion extends Model
{
    protected $table = 'cartera_conciliaciones';

    protected $fillable = [
        'cliente_id',
        'factura_id',
        'tipo',
        'estado',
        'monto_reclamado',
        'monto_reconocido',
        'hallazgo',
        'resolucion_erp',
        'usuario_id',
        'supervisor_id',
        'fecha_apertura',
        'fecha_revision',
        'fecha_cierre',
    ];

    protected $casts = [
        'monto_reclamado' => 'decimal:2',
        'monto_reconocido' => 'decimal:2',
        'fecha_apertura' => 'datetime',
        'fecha_revision' => 'datetime',
        'fecha_cierre' => 'datetime',
    ];

    /** Ciclo de vida (RF-COB-04). */
    public const ESTADOS = ['abierta', 'en_revision', 'cerrada'];

    /** Tipos de conciliación soportados. */
    public const TIPOS = ['diferencia', 'saldo', 'movimiento'];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** Documento conciliado si la conciliación es por factura. */
    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class, 'factura_id');
    }

    /** Especialista que abrió la conciliación. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** Supervisor que cerró/aprobó la conciliación (RF-COB-06, T3.5). */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'supervisor_id');
    }

    /**
     * Transiciones válidas del ciclo de vida (RF-COB-04): abierta →
     * en revisión → cerrada; cerrada es terminal (reabrir exige un
     * proceso administrativo fuera del alcance de esta fase).
     *
     * @return array<string, string[]>
     */
    public static function transicionesValidas(): array
    {
        return [
            'abierta' => ['en_revision'],
            'en_revision' => ['cerrada'],
            'cerrada' => [],
        ];
    }

    /** Si la conciliación puede transicionar al estado dado. */
    public function puedeTransicionar(string $nuevoEstado): bool
    {
        return in_array($nuevoEstado, self::transicionesValidas()[$this->estado] ?? [], true);
    }

    public function estaAbierta(): bool
    {
        return $this->estado === 'abierta';
    }

    public function estaCerrada(): bool
    {
        return $this->estado === 'cerrada';
    }

    /** El hallazgo está documentado (exigido para cerrar, RF-COB-08). */
    public function tieneHallazgo(): bool
    {
        return $this->hallazgo !== null && trim($this->hallazgo) !== '';
    }

    /** Texto de estado para UI. */
    public function getEstadoTexto(): string
    {
        return match ($this->estado) {
            'abierta' => 'Abierta',
            'en_revision' => 'En revisión',
            'cerrada' => 'Cerrada',
            default => $this->estado,
        };
    }
}
