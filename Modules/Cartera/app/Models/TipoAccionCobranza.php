<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Tipo de acción de cobranza del catálogo administrable (Fase 3, T3.1,
 * RF-COB-01): clave estable para el dominio, etiqueta visible, plantilla
 * de descripción sugerida y bandera de monto exigido al realizar la
 * acción. El registro (T3.2) valida contra este catálogo activo.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string|null $plantilla_descripcion
 * @property bool $requiere_monto
 * @property bool $activo
 * @property int $orden
 */
class TipoAccionCobranza extends Model
{
    protected $table = 'cartera_tipos_accion';

    protected $fillable = [
        'clave',
        'nombre',
        'plantilla_descripcion',
        'requiere_monto',
        'activo',
        'orden',
    ];

    protected $casts = [
        'requiere_monto' => 'boolean',
        'activo' => 'boolean',
        'orden' => 'integer',
    ];

    /** Tipos visibles en los selectores, ordenados. */
    public static function catalogo(): Collection
    {
        return self::query()->where('activo', true)->orderBy('orden')->orderBy('nombre')->get();
    }

    /** Buscar un tipo por su clave estable. */
    public static function porClave(string $clave): ?self
    {
        return self::query()->where('clave', $clave)->first();
    }

    /** Solo los tipos apagados desaparecen de los selectores, no de la historia. */
    public function esUsable(): bool
    {
        return $this->activo;
    }

    /**
     * Plantilla de descripción con los datos del cliente si aplica.
     */
    public function plantilla(?Cliente $cliente = null): string
    {
        if ($this->plantilla_descripcion === null) {
            return '';
        }

        return $cliente === null
            ? $this->plantilla_descripcion
            : str_replace(':cliente', $cliente->nombre ?? 'el cliente', $this->plantilla_descripcion);
    }
}
