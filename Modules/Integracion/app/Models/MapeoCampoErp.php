<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Mapeo configurable de un campo del ERP al modelo local (T1.13):
 * administrable sin tocar código; el transformador lo consulta antes de
 * aplicar sus valores por defecto.
 *
 * @property int $id
 * @property string $entidad_erp
 * @property string $campo_erp
 * @property string $campo_local
 * @property string|null $transformacion
 * @property bool $obligatorio
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class MapeoCampoErp extends Model
{
    protected $table = 'integracion_mapeo_campos';

    protected $fillable = [
        'entidad_erp',
        'campo_erp',
        'campo_local',
        'transformacion',
        'obligatorio',
    ];

    protected $casts = [
        'obligatorio' => 'boolean',
    ];

    /** Transformaciones soportadas por el mapeador. */
    public const TRANSFORMACIONES = [
        'fecha_iso',
        'decimal_2',
        'entero',
        'texto_mayus',
        'texto_minus',
        'texto',
    ];

    /** @return Collection<int, self> Mapeos de una entidad. */
    public static function porEntidad(string $entidad): Collection
    {
        /** @var Collection<int, self> */
        return static::query()->where('entidad_erp', $entidad)->orderBy('campo_erp')->get();
    }
}
