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
 * @property bool $resuelto
 * @property CarbonInterface|null $fecha_resolucion
 * @property string|null $resuelto_por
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
        'resuelto',
        'fecha_resolucion',
        'resuelto_por',
        'reintentos',
    ];

    protected $casts = [
        'contexto' => 'array',
        'resuelto' => 'boolean',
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

    /**
     * Marcar el fallo como resuelto (ciclo resuelto/reabierto, T1.6):
     * lo reprocesado con éxito ya no aparece en la bandeja pendiente.
     */
    public function marcarResuelto(string $por = 'reproceso'): void
    {
        $this->update([
            'resuelto' => true,
            'fecha_resolucion' => now(),
            'resuelto_por' => $por,
        ]);
    }

    public function esCritico(): bool
    {
        // Categorías que requieren atención inmediata
        return in_array($this->categoria, ['bd', 'seguridad', 'transaccional'], true);
    }
}
