<?php

declare(strict_types=1);

namespace Modules\Reportes\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\ConsultaBandeja;
use Modules\Reportes\Services\CalculadorIndicadoresHistoricos;
use Modules\Reportes\Services\ReporteAgingConsolidado;
use Throwable;

/**
 * Prueba de carga y escalabilidad (Fase 5, T5.5, RNF-PER-01/05).
 *
 * Genera cartera sintética a escala (clientes × facturas ×
 * multiplicador), mide las consultas críticas — bandeja priorizada,
 * aging consolidado y serie de DSO — sobre ese volumen y reporta los
 * percentiles p50/p95/max. Con la medición de throughput de UPSERT
 * estima la duración de una carga batch del volumen indicado y la
 * compara con el presupuesto de 30 minutos (RNF de rendimiento).
 *
 * Uso en staging/producción:
 *   php artisan reportes:prueba-carga --clientes=1000 --facturas-por-cliente=10 --multiplicador=3
 *
 * La prueba completa del volumen proyectado y su evidencia quedan en
 * docs/PRB_Pruebas_Carga_v1.md.
 */
class PruebaCargaReportes extends Command
{
    /** Presupuesto del RNF: carga nocturna completa en menos de 30 min. */
    private const PRESUPUESTO_CARGA_SEG = 1800;

    /** Objetivo del RNF-PER-01: percentil 95 de consultas por debajo de 3 s. */
    private const OBJETIVO_P95_MS = 3000;

    /** Punto porcentual consultado para el percentil (p95). */
    private const PERCENTIL = 95;

    protected $signature = 'reportes:prueba-carga
        {--clientes=300 : Clientes sintéticos base}
        {--facturas-por-cliente=8 : Facturas por cliente}
        {--multiplicador=1 : Multiplicador del volumen (3 = 3× el volumen proyectado)}
        {--iteraciones=15 : Iteraciones de medición por consulta}
        {--lote-carga=5000 : Registros del lote para medir el throughput de UPSERT}
        {--volumen-carga=60000 : Volumen proyectado de registros de la carga nocturna}';

    protected $description = 'Genera cartera sintética a escala y mide p50/p95 de las consultas críticas + throughput de UPSERT vs el presupuesto de 30 min';

    /** @var array<string, array<int, float>> */
    private array $mediciones = [];

    public function handle(): int
    {
        $clientes = max(1, (int) $this->option('clientes'));
        $facturasPorCliente = max(1, (int) $this->option('facturas-por-cliente'));
        $multiplicador = max(1, (int) $this->option('multiplicador'));
        $iteraciones = max(1, (int) $this->option('iteraciones'));

        $totalClientes = $clientes * $multiplicador;
        $totalFacturas = $totalClientes * $facturasPorCliente;

        $this->info('T5.5 — Prueba de carga (RNF-PER-01/05)');
        $this->line(sprintf(
            'Volumen sintético: %d clientes × %d facturas (×%d) = %d facturas · %d iteraciones',
            $totalClientes,
            $facturasPorCliente,
            $multiplicador,
            $totalFacturas,
            $iteraciones,
        ));

        $this->limpiarSinteticos();
        $this->sembrar($totalClientes, $facturasPorCliente);

        // Cliente real (el primero sembrado) para el lote de UPSERT:
        // cartera_facturas.cliente_id lleva clave foránea.
        $clienteId = (int) (DB::table('cartera_clientes')->orderBy('id')->value('id') ?? 1);

        foreach (['bandeja', 'aging', 'dso'] as $consulta) {
            $this->mediciones[$consulta] = [];
        }

        for ($i = 0; $i < $iteraciones; $i++) {
            $this->medicion('bandeja', static fn (): int => ConsultaBandeja::consulta()->get()->count());
            $this->medicion('aging', static fn (): int => count(ReporteAgingConsolidado::generar()['filas']));
            $this->medicion('dso', static fn (): int => CalculadorIndicadoresHistoricos::serieDso()->count());
        }

        $this->reportarConsultas();
        $this->reportarCarga($totalFacturas, $clienteId);

        $peorP95 = max(array_map(
            fn (array $muestras): float => $this->percentil($muestras, self::PERCENTIL),
            $this->mediciones,
        ));

        if ($peorP95 >= self::OBJETIVO_P95_MS) {
            $this->error(sprintf('FALLO: p95 máximo %.0f ms ≥ %d ms (RNF-PER-01)', $peorP95, self::OBJETIVO_P95_MS));

            return self::FAILURE;
        }

        $this->info(sprintf('OK: p95 máximo %.0f ms < %d ms (RNF-PER-01)', $peorP95, self::OBJETIVO_P95_MS));

        return self::SUCCESS;
    }

    /**
     * Eliminar la cartera sintética de corridas previas (clientes
     * «Sintético %» con sus facturas y los lotes CARGA-ERP), para que
     * el comando sea idempotente y los volúmenes medidos sean exactos.
     */
    private function limpiarSinteticos(): void
    {
        $sinteticos = DB::table('cartera_clientes')
            ->where('nombre', 'like', 'Sintético %')
            ->pluck('id');

        if ($sinteticos->isNotEmpty()) {
            DB::table('cartera_facturas')->whereIn('cliente_id', $sinteticos)->delete();
            DB::table('cartera_clientes')->whereIn('id', $sinteticos)->delete();
        }

        DB::table('cartera_facturas')->where('folio_erp', 'like', 'CARGA-ERP-%')->delete();
    }

    /**
     * Sembrar cartera sintética por lotes (clientes primero, luego sus
     * facturas con buckets/niveles denormalizados reales).
     */
    private function sembrar(int $totalClientes, int $facturasPorCliente): void
    {
        $inicio = microtime(true);

        $ahora = now();
        $buckets = CalculadorAgingFacturas::etiquetasBuckets();

        for ($bloque = 0; $bloque * 500 < $totalClientes; $bloque++) {
            $lote = [];
            for ($i = 0; $i < 500 && $bloque * 500 + $i < $totalClientes; $i++) {
                $lote[] = [
                    'nombre' => sprintf('Sintético %04d-%03d', $bloque, $i),
                    'rfc' => sprintf('SIN%07d', $bloque * 500 + $i),
                    'limite_credito' => 50000,
                    'activo' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
            DB::table('cartera_clientes')->insert($lote);
        }

        $ids = DB::table('cartera_clientes')->where('nombre', 'like', 'Sintético %')->pluck('id');

        $estados = ['vigente', 'vencida', 'vigente', 'vencida', 'vigente'];
        foreach ($ids as $index => $clienteId) {
            $lote = [];
            for ($i = 0; $i < $facturasPorCliente; $i++) {
                $diasVencimiento = random_int(-100, 30);
                $diasVencidos = max(0, -$diasVencimiento);
                $estado = $diasVencidos > 0 ? $estados[array_rand($estados)] : 'vigente';
                $lote[] = [
                    'cliente_id' => $clienteId,
                    'folio' => sprintf('S%06d-%04d', $clienteId, $i),
                    'folio_erp' => sprintf('ERP-S%06d-%04d', $clienteId, $i),
                    'servicio' => 'Servicio de prueba',
                    'monto_total' => random_int(100, 20000),
                    'saldo_pendiente' => random_int(100, 20000),
                    'moneda' => 'MXN',
                    'fecha_emision' => Carbon::now()->subDays(random_int(5, 200))->toDateString(),
                    'fecha_vencimiento' => Carbon::now()->addDays($diasVencimiento)->toDateString(),
                    'estado' => $estado,
                    'nivel_cobranza' => CalculadorAgingFacturas::nivelCobranza($diasVencidos),
                    'dias_vencidos' => $diasVencidos,
                    'bucket_aging' => $buckets[array_rand($buckets)],
                    'fecha_calculo' => $ahora,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
            DB::table('cartera_facturas')->insert($lote);
        }

        $this->line(sprintf(
            'Siembra completada en %.1f s (%d clientes, %d facturas)',
            microtime(true) - $inicio,
            $ids->count(),
            $ids->count() * $facturasPorCliente,
        ));
    }

    /**
     * Medir una consulta (duración en ms) con protección ante errores.
     */
    private function medicion(string $consulta, callable $ejecutor): void
    {
        $inicio = microtime(true);
        try {
            $ejecutor();
        } catch (Throwable $error) {
            $this->error("Consulta '{$consulta}' falló: ".$error->getMessage());

            return;
        }
        $this->mediciones[$consulta][] = (microtime(true) - $inicio) * 1000;
    }

    /**
     * Reporte de percentiles por consulta.
     */
    private function reportarConsultas(): void
    {
        $this->newLine();
        $this->table(
            ['Consulta', 'Muestras', 'p50 (ms)', 'p95 (ms)', 'máx (ms)', 'Objetivo p95 < 3000 ms'],
            collect($this->mediciones)->map(fn (array $muestras, string $consulta): array => [
                $consulta,
                count($muestras),
                sprintf('%.0f', $this->percentil($muestras, 50)),
                sprintf('%.0f', $this->percentil($muestras, self::PERCENTIL)),
                sprintf('%.0f', $muestras === [] ? 0 : max($muestras)),
                $this->percentil($muestras, self::PERCENTIL) < self::OBJETIVO_P95_MS ? '✓' : '✗',
            ])->all(),
        );
    }

    /**
     * Throughput de UPSERT y estimación de duración de la carga
     * nocturna contra el presupuesto de 30 minutos.
     */
    private function reportarCarga(int $facturasSembradas, int $clienteId): void
    {
        $lote = max(100, (int) $this->option('lote-carga'));
        $volumen = max($lote, (int) $this->option('volumen-carga'));

        $filas = [];
        $ahora = now();
        for ($i = 0; $i < $lote; $i++) {
            $diasVencidos = random_int(0, 120);
            $filas[] = [
                'cliente_id' => $clienteId,
                'folio' => sprintf('CARGA-%06d', $i),
                'folio_erp' => sprintf('CARGA-ERP-%06d', $i),
                'servicio' => 'Throughput',
                'monto_total' => 1000,
                'saldo_pendiente' => 1000,
                'moneda' => 'MXN',
                'fecha_emision' => Carbon::now()->toDateString(),
                'fecha_vencimiento' => Carbon::now()->toDateString(),
                'estado' => 'vigente',
                'nivel_cobranza' => 'N0',
                'dias_vencidos' => $diasVencidos,
                'bucket_aging' => '0-30',
                'fecha_calculo' => $ahora,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        $inicio = microtime(true);
        // UPSERT por fragmentos: PostgreSQL admite hasta 65535 parámetros
        // por sentencia (18 columnas ⇒ ~3600 filas por fragmento).
        foreach (array_chunk($filas, 3000) as $fragmento) {
            DB::table('cartera_facturas')->upsert($fragmento, ['folio_erp'], [
                'saldo_pendiente', 'estado', 'nivel_cobranza', 'dias_vencidos', 'bucket_aging', 'updated_at',
            ]);
        }
        $segundos = microtime(true) - $inicio;

        $filasPorSegundo = (int) ($lote / max(0.001, $segundos));
        $estimado = $volumen / max(1, $filasPorSegundo);

        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Lote de UPSERT medido', sprintf('%d registros en %.2f s', $lote, $segundos)],
                ['Throughput', sprintf('%d registros/s', $filasPorSegundo)],
                ['Carga estimada para el volumen', sprintf('%d registros ≈ %.0f s (%.1f min)', $volumen, $estimado, $estimado / 60)],
                ['Presupuesto RNF', sprintf('< %d s (30 min) — %s', self::PRESUPUESTO_CARGA_SEG, $estimado < self::PRESUPUESTO_CARGA_SEG ? '✓ holgado' : '✗ excedido')],
            ],
        );

        $this->line(sprintf('Nota: la cartera sembrada (%d facturas sintéticas) queda en la base donde se ejecute.', $facturasSembradas));
        $this->line('En staging limpiar con: php artisan reportes:prueba-carga --limpiar (o reconstruir la base).');
    }

    /**
     * Percentil p de una lista de muestras en ms (interpolación simple).
     *
     * @param  float[]  $muestras
     */
    private function percentil(array $muestras, int $p): float
    {
        if ($muestras === []) {
            return 0.0;
        }

        $ordenadas = $muestras;
        sort($ordenadas);
        $indice = (count($ordenadas) - 1) * $p / 100;
        $inferior = (int) floor($indice);
        $superior = (int) ceil($indice);

        if ($inferior === $superior) {
            return (float) $ordenadas[$inferior];
        }

        return (float) ($ordenadas[$inferior] * ($superior - $indice) + $ordenadas[$superior] * ($indice - $inferior));
    }
}
