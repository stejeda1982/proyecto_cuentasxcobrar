<?php

declare(strict_types=1);

namespace SharedKernel\Database;

/**
 * Nombres de tabla portables entre PostgreSQL (esquemas) y SQLite.
 *
 * PostgreSQL (producción, docker-compose) organiza los módulos en
 * esquemas: seguridad, cartera, integracion. SQLite (tests de CI y
 * sandbox local) no soporta esquemas, de modo que el nombre de tabla
 * se resuelve según el driver de la conexión:
 *
 *   - pgsql: 'seguridad.usuarios' (igual que las migraciones, que crean
 *     los esquemas con CREATE SCHEMA IF NOT EXISTS)
 *   - sqlite: 'seguridad_usuarios' (nombre plano, igual que el helper
 *     nombreTabla() de las migraciones)
 *
 * Uso: el modelo declara $tablaCalificada con el nombre calificado y
 * usa este trait en lugar de la propiedad $table.
 *
 * @property string $tablaCalificada Nombre calificado '<esquema>.<tabla>' que cada clase que usa el trait debe declarar.
 */
trait UsaTablaPortatil
{
    /**
     * Nombre de tabla según el driver de la conexión activa.
     */
    public function getTable(): string
    {
        $driver = static::resolveConnection()->getDriverName();

        if ($driver !== 'sqlite') {
            return $this->tablaCalificada;
        }

        [$esquema, $tabla] = explode('.', $this->tablaCalificada, 2);

        return "{$esquema}_{$tabla}";
    }
}
