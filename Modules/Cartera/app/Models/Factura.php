<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\UmbralesCartera;

/**
 * Factura de cartera (Fase 2): el documento traído del ERP que se
 * gestiona, envejece por factura (RF-CAR-01), escala de nivel de
 * cobranza (RF-CAR-02) y transiciona su estado (RF-CAR-05). El aging
 * se recalcula por proceso programado (cartera:recalcular-aging) y se
 * guarda denormalizado (dias_vencidos, bucket_aging, nivel_cobranza)
 * para que la bandeja priorizada consulte por índice (RF-CAR-06).
 *
 * @property int $id
 * @property int $cliente_id
 * @property string $folio
 * @property string $folio_erp
 * @property string|null $servicio
 * @property string $monto_total
 * @property string $saldo_pendiente
 * @property string $moneda
 * @property CarbonInterface $fecha_emision
 * @property CarbonInterface $fecha_vencimiento
 * @property string $estado
 * @property string $nivel_cobranza
 * @property int $dias_vencidos
 * @property string $bucket_aging
 * @property CarbonInterface|null $fecha_calculo
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 */
class Factura extends Model
{
    /** Ciclo de vida de una factura (RF-CAR-05). */
    public const ESTADOS = ['vigente', 'vencida', 'castigada', 'conciliada'];

    /** Niveles de cobranza (RF-CAR-02). */
    public const NIVELES = ['N0', 'N1', 'N2', 'N3', 'N4'];

    protected $table = 'cartera_facturas';

    protected $fillable = [
        'cliente_id',
        'folio',
        'folio_erp',
        'servicio',
        'monto_total',
        'saldo_pendiente',
        'moneda',
        'fecha_emision',
        'fecha_vencimiento',
        'estado',
        'nivel_cobranza',
        'dias_vencidos',
        'bucket_aging',
        'fecha_calculo',
    ];

    protected $casts = [
        'monto_total' => 'decimal:2',
        'saldo_pendiente' => 'decimal:2',
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
        'fecha_calculo' => 'datetime',
        'dias_vencidos' => 'integer',
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Transiciones válidas del ciclo de vida (RF-CAR-05): vigente→vencida
     * es automática con el recálculo diario; vigente/vencida→conciliada
     * ocurre al conciliar el documento; vencida→castigada es decisión
     * administrativa con guard de antigüedad mínima. Castigada y
     * conciliada son terminales: revertirlas exige proceso administrativo
     * fuera del alcance de esta fase.
     *
     * @return array<string, string[]>
     */
    public static function transicionesValidas(): array
    {
        return [
            'vigente' => ['vencida', 'conciliada'],
            'vencida' => ['castigada', 'conciliada'],
            'castigada' => [],
            'conciliada' => [],
        ];
    }

    /** Si la factura puede transicionar a un estado dado. */
    public function puedeTransicionar(string $nuevoEstado): bool
    {
        return in_array($nuevoEstado, self::transicionesValidas()[$this->estado] ?? [], true);
    }

    /**
     * Antigüedad mínima configurable para castigar (RF-CAR-05),
     * externalizada en cartera.estados.dias_castigo.
     */
    public function puedeCastigarse(): bool
    {
        return $this->estado === 'vencida'
            && $this->diasVencidosCalculados() >= UmbralesCartera::entero('cartera.estados.dias_castigo');
    }

    /**
     * Aplicar una transición de estado con sus guards (RF-CAR-05).
     * Devuelve false (sin cambios) cuando la transición no es válida.
     */
    public function cambiarEstado(string $nuevoEstado): bool
    {
        if (! $this->puedeTransicionar($nuevoEstado)) {
            return false;
        }

        if ($nuevoEstado === 'castigada' && ! $this->puedeCastigarse()) {
            return false;
        }

        $this->estado = $nuevoEstado;
        $this->save();

        return true;
    }

    /** Días de vencida al vuelo (RF-CAR-01): negativo = aún no vence. */
    public function diasVencidosCalculados(): int
    {
        return CalculadorAgingFacturas::diasVencidos($this->fecha_vencimiento);
    }

    /** Si el documento está vencido con respecto a hoy. */
    public function estaVencida(): bool
    {
        return in_array($this->estado, ['vigente', 'vencida'], true)
            && $this->diasVencidosCalculados() > 0;
    }

    /** Documentos gestionables: los que siguen vivos en la bandeja. */
    public function esGestionable(): bool
    {
        return in_array($this->estado, ['vigente', 'vencida'], true);
    }

    /** Bucket de aging vigente, recalculado al vuelo (RF-CAR-01). */
    public function bucketAging(): string
    {
        return CalculadorAgingFacturas::bucket($this->diasVencidosCalculados());
    }

    /** Nivel de cobranza que corresponde por antigüedad (RF-CAR-02). */
    public function nivelCorrespondiente(): string
    {
        return CalculadorAgingFacturas::nivelCobranza($this->diasVencidosCalculados());
    }
}
