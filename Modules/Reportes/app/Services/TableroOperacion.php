<?php

declare(strict_types=1);

namespace Modules\Reportes\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Cartera\Models\SnapshotCartera;
use Modules\Cartera\Models\TransicionNivel;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;

/**
 * Tablero de operación (Fase 5, T5.4, RF-REP-05): el estado del pipeline
 * de integración en una sola pantalla para supervisores y administración
 * — última carga del ERP con sus contadores, cola de errores pendientes
 * y resueltos, fecha del último snapshot diario, agenda de tareas
 * programadas y las alertas operativas derivadas de los datos.
 *
 * Las alertas NO viven en una tabla: se calculan a partir del estado
 * real (carga en error, errores críticos sin resolver, snapshot del día
 * ausente, carga atrasada), de modo que no puedan quedar desfasadas.
 */
class TableroOperacion
{
    /**
     * Estructura completa del tablero.
     *
     * @return array{ultima_carga: array|null, errores: array<string, mixed>, snapshot: array<string, mixed>, agenda: Collection, alertas: Collection}
     */
    public static function datos(): array
    {
        return [
            'ultima_carga' => self::ultimaCarga(),
            'errores' => self::resumenErrores(),
            'snapshot' => self::snapshot(),
            'agenda' => self::agenda(),
            'alertas' => self::alertas(),
        ];
    }

    /**
     * Última carga ejecutada (batch nocturno, consulta dirigida o
     * reproceso) con sus contadores de bitácora (T1.7).
     *
     * @return array<string, mixed>|null
     */
    public static function ultimaCarga(): ?array
    {
        /** @var LoteCarga|null $lote */
        $lote = LoteCarga::query()->orderByDesc('id')->first();

        if ($lote === null) {
            return null;
        }

        return [
            'id' => $lote->id,
            'origen' => $lote->origen,
            'fuente_erp' => (string) ($lote->fuente_erp ?? ''),
            'estado' => $lote->estado,
            'inicio' => $lote->inicio?->format('Y-m-d H:i:s'),
            'duracion_ms' => $lote->duracion_ms,
            'estadisticas' => $lote->obtenerEstadisticas(),
            'hace_dias' => $lote->inicio?->diffInDays(now()),
        ];
    }

    /**
     * Resumen de la cola de errores (T1.6): pendientes, críticos,
     * resueltos en los últimos 7 días y los últimos 10 pendientes.
     *
     * @return array<string, mixed>
     */
    public static function resumenErrores(): array
    {
        $pendientes = FalloIntegracion::query()->where('resuelto', false);

        $criticos = (clone $pendientes)
            ->whereIn('categoria', ['bd', 'seguridad', 'transaccional'])
            ->count();

        return [
            'pendientes' => $pendientes->count(),
            'criticos' => $criticos,
            'resueltos_7d' => FalloIntegracion::query()
                ->where('resuelto', true)
                ->where('fecha_resolucion', '>=', now()->subDays(7))
                ->count(),
            'ultimos' => FalloIntegracion::query()
                ->where('resuelto', false)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(static fn (FalloIntegracion $fallo): array => [
                    'id' => $fallo->id,
                    'categoria' => $fallo->categoria,
                    'codigo_error' => $fallo->codigo_error,
                    'mensaje_error' => $fallo->mensaje_error,
                    'reintentos' => $fallo->reintentos,
                    'fecha' => $fallo->created_at?->format('Y-m-d H:i'),
                    'es_critico' => $fallo->esCritico(),
                ]),
        ];
    }

    /**
     * Estado del snapshot diario (T1.11) y de la escalada de niveles.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(): array
    {
        $ultimaFecha = SnapshotCartera::query()->max('fecha_snapshot');
        $ultimaEscalada = TransicionNivel::query()->max('created_at');

        return [
            'ultima_fecha' => $ultimaFecha !== null ? (string) $ultimaFecha : null,
            'dias_atraso' => $ultimaFecha !== null
                ? (int) round(now()->startOfDay()->diffInDays(Carbon::parse($ultimaFecha)->startOfDay(), true))
                : null,
            'ultima_escalada' => $ultimaEscalada !== null
                ? Carbon::parse($ultimaEscalada)->format('Y-m-d H:i:s')
                : null,
        ];
    }

    /**
     * Agenda de tareas programadas (Fase 1/2) con su última ejecución
     * conocida: carga batch (01:00), snapshot (01:45) y recálculo de
     * aging con escalada (02:00); horas configurables.
     *
     * @return Collection<int, array{tarea: string, hora: string, ultima: string|null, dias_atraso: int|null}>
     */
    public static function agenda(): Collection
    {
        $ultimaCarga = LoteCarga::query()->max('inicio');
        $ultimoSnapshot = SnapshotCartera::query()->max('fecha_snapshot');
        $ultimaEscalada = TransicionNivel::query()->max('created_at');

        return collect([
            [
                'tarea' => 'Carga batch del ERP',
                'hora' => (string) config('integracion.carga.hora', '01:00'),
                'ultima' => $ultimaCarga !== null ? Carbon::parse($ultimaCarga)->format('Y-m-d H:i:s') : null,
            ],
            [
                'tarea' => 'Snapshot diario de cartera',
                'hora' => (string) config('integracion.snapshot.hora', '01:45'),
                'ultima' => $ultimoSnapshot !== null ? (string) $ultimoSnapshot : null,
            ],
            [
                'tarea' => 'Recálculo de aging y escalada de niveles',
                'hora' => (string) config('cartera.aging.hora', '02:00'),
                'ultima' => $ultimaEscalada !== null ? Carbon::parse($ultimaEscalada)->format('Y-m-d H:i:s') : null,
            ],
        ])->map(static fn (array $tarea): array => [
            ...$tarea,
            'dias_atraso' => $tarea['ultima'] !== null
                ? (int) round(now()->startOfDay()->diffInDays(Carbon::parse($tarea['ultima'])->startOfDay(), true))
                : null,
        ]);
    }

    /**
     * Alertas operativas derivadas del estado real del pipeline
     * (RF-REP-05): cargas en error, errores críticos sin resolver,
     * volumen de pendientes, snapshot o carga atrasados.
     *
     * @return Collection<int, array{severidad: string, mensaje: string}>
     */
    public static function alertas(): Collection
    {
        $alertas = collect();
        $umbralErrores = (int) config('reportes.tablero.errores_pendientes', 50);
        $diasSinCarga = (int) config('reportes.tablero.dias_sin_carga', 2);

        $ultimaCarga = LoteCarga::query()->orderByDesc('id')->first();

        if ($ultimaCarga !== null && $ultimaCarga->estado === 'error') {
            $alertas->push([
                'severidad' => 'alta',
                'mensaje' => 'La última carga del ERP terminó en error — revisar bitácora y cola de fallos.',
            ]);
        }

        $criticos = FalloIntegracion::query()
            ->where('resuelto', false)
            ->whereIn('categoria', ['bd', 'seguridad', 'transaccional'])
            ->count();

        if ($criticos > 0) {
            $alertas->push([
                'severidad' => 'alta',
                'mensaje' => "Hay {$criticos} error(es) crítico(s) sin resolver en la cola de integración.",
            ]);
        }

        $pendientes = FalloIntegracion::query()->where('resuelto', false)->count();

        if ($pendientes > $umbralErrores) {
            $alertas->push([
                'severidad' => 'media',
                'mensaje' => "La cola de errores supera el umbral operativo ({$pendientes} > {$umbralErrores}).",
            ]);
        }

        $ultimaFechaSnapshot = SnapshotCartera::query()->max('fecha_snapshot');

        if ($ultimaFechaSnapshot !== null
            && Carbon::parse($ultimaFechaSnapshot)->startOfDay()->isBefore(now()->startOfDay())) {
            $alertas->push([
                'severidad' => 'media',
                'mensaje' => 'El snapshot diario de hoy aún no se genera (tarea de 01:45).',
            ]);
        }

        if ($ultimaCarga !== null
            && $ultimaCarga->inicio !== null
            && $ultimaCarga->inicio->startOfDay()->isBefore(now()->subDays($diasSinCarga)->startOfDay())) {
            $alertas->push([
                'severidad' => 'media',
                'mensaje' => "La carga del ERP no se ejecuta desde el {$ultimaCarga->inicio->format('Y-m-d')}.",
            ]);
        }

        return $alertas;
    }
}
