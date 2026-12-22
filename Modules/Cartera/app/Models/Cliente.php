<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Cliente de la cartera (Fase 2), sincronizado desde el ERP.
 *
 * @property int $id
 * @property string|null $nombre
 * @property string|null $rfc
 * @property string|null $codigo_erp
 * @property string|null $correo_electronico
 * @property string|null $telefono
 * @property string|null $direccion
 * @property string|null $ciudad
 * @property string|null $estado
 * @property string|null $codigo_postal
 * @property string $pais
 * @property string|null $tipo_cliente
 * @property string $limite_credito
 * @property int $dias_congelacion
 * @property string|null $origen_erp
 * @property bool $activo
 * @property CarbonInterface|null $fecha_ultima_sincronizacion
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Collection<int, Cobranza> $cobranzas
 * @property-read Collection<int, Factura> $facturas
 * @property-read Collection<int, PromesaPago> $promesasPago
 * @property-read Collection<int, AccionCobranza> $accionesCobranza
 * @property-read Collection<int, AsignacionCartera> $asignaciones
 */
class Cliente extends Model
{
    protected $table = 'cartera_clientes';

    protected $fillable = [
        'codigo_erp',
        'nombre',
        'rfc',
        'correo_electronico',
        'telefono',
        'direccion',
        'ciudad',
        'estado',
        'codigo_postal',
        'pais',
        'tipo_cliente',
        'limite_credito',
        'dias_congelacion',
        'origen_erp',
        'activo',
    ];

    protected $casts = [
        'limite_credito' => 'decimal:2',
        'dias_congelacion' => 'integer',
        'activo' => 'boolean',
        'fecha_ultima_sincronizacion' => 'datetime',
    ];

    protected $dates = [
        'fecha_ultima_sincronizacion',
    ];

    /** @return HasMany<Cobranza, $this> */
    public function cobranzas(): HasMany
    {
        return $this->hasMany(Cobranza::class, 'cliente_id');
    }

    /** Facturas del cliente (Fase 2, RF-CAR-01/04): el documento que envejece. */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'cliente_id');
    }

    /** Versiones del maestro con fecha de vigencia (T1.12, RF-INT-10). */
    public function versiones(): HasMany
    {
        return $this->hasMany(ClienteVersion::class, 'cliente_id');
    }

    /** Snapshot histórico diario de cartera (T1.11, RF-INT-09). */
    public function snapshots(): HasMany
    {
        return $this->hasMany(SnapshotCartera::class, 'cliente_id');
    }

    /**
     * Versión vigente del maestro: la de fecha_vigencia más reciente con
     * fecha_fin nula (distingue el dato vigente del histórico, RF-INT-10).
     */
    public function versionVigente(): ?ClienteVersion
    {
        /** @var ClienteVersion|null */
        $version = $this->versiones()
            ->whereNull('fecha_fin')
            ->orderByDesc('fecha_vigencia')
            ->first();

        return $version;
    }

    /** @return HasMany<PromesaPago, $this> */
    public function promesasPago(): HasMany
    {
        return $this->hasMany(PromesaPago::class, 'cliente_id');
    }

    /** @return HasMany<AccionCobranza, $this> */
    public function accionesCobranza(): HasMany
    {
        return $this->hasMany(AccionCobranza::class, 'cliente_id');
    }

    /** Asignaciones de cartera del cliente (Fase 4, T4.1/T4.2, RF-ASI-01/02). */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionCartera::class, 'cliente_id');
    }

    /**
     * Obtener el rango de envejecimiento (en días) desde la última actividad.
     *
     * @return float Días desde la última actividad (negativo si es futura)
     */
    public function getRangoEnvejecimiento(): float
    {
        // Usar la fecha de la última cobranza o promesa
        $ultimaCobranza = $this->cobranzas()->orderBy('fecha_movimiento', 'desc')->first();
        $ultimaPromesa = $this->promesasPago()->orderBy('fecha_promesa', 'desc')->first();

        $fechas = [];
        if ($ultimaCobranza) {
            $fechas[] = $ultimaCobranza->fecha_movimiento;
        }
        if ($ultimaPromesa) {
            $fechas[] = $ultimaPromesa->fecha_promesa;
        }

        if (empty($fechas)) {
            // Sin historial: usar fecha de creación como aproximación
            return now()->diffInDays($this->created_at, true);
        }

        $ultimaFecha = collect($fechas)->max();

        return now()->diffInDays($ultimaFecha, true);
    }

    /**
     * Determinar el rango de envejecimiento categórico.
     *
     * @return string Uno de: 'corriente', '0-30', '31-60', '61-90', '90+'
     */
    public function getRangoEnvejecimientoCategorical(): string
    {
        $dias = $this->getRangoEnvejecimiento();

        return match (true) {
            $dias < 0 => 'futuro', // actividad reciente o futura
            $dias <= 30 => '0-30',
            $dias <= 60 => '31-60',
            $dias <= 90 => '61-90',
            default => '90+',
        };
    }

    /**
     * Verificar si el cliente tiene saldos vencidos.
     */
    public function tieneVencidos(): bool
    {
        return $this->cobranzas()
            ->where('estado', '!=', 'pagado')
            ->where('fecha_vencimiento', '<', now())
            ->exists();
    }

    /**
     * Verificar si el cliente está dentro del límite de crédito.
     */
    public function dentroLimiteCredito(float $montoNuevo): bool
    {
        $totalPendiente = $this->cobranzas()
            ->where('estado', '!=', 'pagado')
            ->sum('monto') ?? 0;

        $disponible = $this->limite_credito - $totalPendiente;

        return ($disponible + $montoNuevo) >= 0;
    }

    /**
     * Obtener nombre para display (prefiero RFC + nombre).
     */
    public function getNombreDisplay(): string
    {
        $rfc = $this->rfc ?? '';
        $nombre = $this->nombre ?? '';

        if (! empty($rfc) && ! empty($nombre)) {
            return "{$rfc} - {$nombre}";
        }

        if (! empty($nombre)) {
            return $nombre;
        }

        return $rfc ?: 'Sin nombre';
    }
}
