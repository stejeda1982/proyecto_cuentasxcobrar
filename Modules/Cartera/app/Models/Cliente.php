<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cliente extends Model
{
    protected $table = 'cartera_clientes';

    protected $fillable = [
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

    public function cobranzas(): HasMany
    {
        return $this->hasMany(Cobranza::class, 'cliente_id');
    }

    public function promesasPago(): HasMany
    {
        return $this->hasMany(PromesaPago::class, 'cliente_id');
    }

    /**
     * Obtener el rango de envejecimiento (en días) desde la última actividad.
     *
     * @return int|float Días desde última movimiento (negativo si actividad futura)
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
            return (now()->diffInDays($this->created_at, true));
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
     *
     * @return bool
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
     *
     * @param float $montoNuevo
     * @return bool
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
     *
     * @return string
     */
    public function getNombreDisplay(): string
    {
        $rfc = $this->rfc ?? '';
        $nombre = $this->nombre ?? '';

        if (!empty($rfc) && !empty($nombre)) {
            return "{$rfc} - {$nombre}";
        }

        if (!empty($nombre)) {
            return $nombre;
        }

        return $rfc ?: 'Sin nombre';
    }
}