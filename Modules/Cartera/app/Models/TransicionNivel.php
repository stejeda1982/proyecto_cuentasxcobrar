<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Transición de nivel de cobranza de una factura (Fase 2, T2.2,
 * RF-CAR-02): la traza auditable de la escalada automática. Se crea
 * cuando el recálculo del aging detecta que el nivel almacenado
 * difiere del que corresponde por antigüedad: subir es escalada
 * (N0→N1→N2→N3→N4) y bajar es descenso (refinanciamiento del ERP,
 * afinamiento de umbrales en `configuracion`).
 *
 * @property int $id
 * @property int $factura_id
 * @property string $nivel_anterior
 * @property string $nivel_nuevo
 * @property int $dias_vencidos
 * @property string $bucket_aging
 * @property string $saldo_pendiente
 * @property string $origen
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Factura $factura
 */
class TransicionNivel extends Model
{
    protected $table = 'cartera_transiciones_nivel';

    protected $fillable = [
        'factura_id',
        'nivel_anterior',
        'nivel_nuevo',
        'dias_vencidos',
        'bucket_aging',
        'saldo_pendiente',
        'origen',
    ];

    protected $casts = [
        'dias_vencidos' => 'integer',
        'saldo_pendiente' => 'decimal:2',
    ];

    /** @return BelongsTo<Factura, $this> */
    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class, 'factura_id');
    }

    /**
     * Orden del nivel dentro de la escala N0-N4; -1 si el nivel no es
     * reconocido (defensivo: los niveles vienen de Factura::NIVELES).
     */
    public static function orden(string $nivel): int
    {
        $posicion = array_search($nivel, Factura::NIVELES, true);

        return is_int($posicion) ? $posicion : -1;
    }

    /** La factura subió de nivel (cuenta más antigua, más prioritaria). */
    public function esEscalada(): bool
    {
        return self::orden($this->nivel_nuevo) > self::orden($this->nivel_anterior);
    }

    /** La factura bajó de nivel (refinanciamiento o afinamiento de umbrales). */
    public function esDescenso(): bool
    {
        return self::orden($this->nivel_nuevo) < self::orden($this->nivel_anterior);
    }
}
