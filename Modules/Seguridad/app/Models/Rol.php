<?php

declare(strict_types=1);

namespace Modules\Seguridad\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use SharedKernel\Database\UsaTablaPortatil;

/**
 * @property int $id
 * @property string $slug
 * @property string $nombre
 * @property string|null $descripcion
 */
class Rol extends Model
{
    use UsaTablaPortatil;

    /** Tabla calificada en PG (seguridad.roles); en SQLite se aplana. */
    protected string $tablaCalificada = 'seguridad.roles';

    protected $fillable = ['slug', 'nombre', 'descripcion'];

    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'rol_id');
    }
}
