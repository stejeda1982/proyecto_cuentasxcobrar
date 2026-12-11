<?php

declare(strict_types=1);

namespace Modules\Integracion\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class FalloIntegracion extends Model
{
    protected $table = 'integracion_fallos';

    protected $fillable = [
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

    public function entidadRelacionada(): MorphOne
    {
        return $this->morphOne(
            RegistroIntegracion::class,
            'lote_carga_id' ?? 'clave_erp', // simplificación: en realidad usaría un polimorfismo real
            'id'
        );
    }

    /**
     * Determinar a qué modelo pertenece este error (polimorfismo).
     * Usando la relación a RegistroIntegracion cuando esté disponible.
     */
    public function registro(): ?RegistroIntegracion
    {
        return RegistroIntegracion::where('id', $this->entidad_id)
            ->whereHas('fallo', fn($q) => $q->where('id', $this->id))
            ->first();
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