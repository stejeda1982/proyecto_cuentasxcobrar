<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Illuminate\Database\Eloquent\Model;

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
