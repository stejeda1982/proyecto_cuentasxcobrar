<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Fallo de integración (Fase 1), asociado a un registro o lote por
 * entidad_tipo + entidad_id, con categoría y contexto sin datos sensibles.
 *
 * @property int $id
 * @property int|null $entidad_id
 * @property string|null $entidad_tipo
 * @property string $categoria
 * @property string $codigo_error
 * @property string $mensaje_error
 * @property array $contexto
 * @property int $reintentos
 * @property CarbonInterface|null $ultimo_intento
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FalloIntegracion extends Model
{
    protected $table = 'integracion_fallos';

    protected $fillable = [
        'entidad_id',
        'entidad_tipo',
        'categoria',
        'codigo_error',
        'mensaje_error',
        'contexto',
        'reintentos',
    ];

    protected $casts = [
        'contexto' => 'array',
        'reintentos' => 'integer',
    ];

    /**
     * Determinar a qué modelo pertenece este error según entidad_tipo.
     */
    public function registro(): ?RegistroIntegracion
    {
        if ($this->entidad_tipo !== 'registro_integracion') {
            return null;
        }

        return RegistroIntegracion::find($this->entidad_id);
    }

    public function incrementarReintentos(): self
    {
        $this->reintentos += 1;
        $this->ultimo_intento = now();
        $this->saveQuietly();

        return $this;
    }

    public function esCritico(): bool
    {
        // Categorías que requieren atención inmediata
        return in_array($this->categoria, ['bd', 'seguridad', 'transaccional'], true);
    }
}
