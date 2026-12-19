<?php

declare(strict_types=1);

namespace Modules\Integracion\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Cartera\Services\GeneradorSnapshotCartera;

/**
 * Snapshot diario consolidado de la cartera (T1.11, RF-INT-09).
 *
 * Fotografía por cliente y día (saldos, tramo de aging y nivel de
 * cobranza) que permite reconstruir indicadores históricos sin recurrir
 * al ERP. Programada tras la carga batch nocturna.
 */
class GenerarSnapshotCartera extends Command
{
    protected $signature = 'integracion:snapshot
        {--fecha= : Día del snapshot AAAA-MM-DD (por defecto hoy)}
        {--purgar : Además purga snapshots más antiguos que la retención configurada}';

    protected $description = 'T1.11 — Snapshot diario de cartera por cliente (histórico RF-INT-09)';

    public function handle(GeneradorSnapshotCartera $generador): int
    {
        $fecha = $this->option('fecha') !== null
            ? Carbon::parse((string) $this->option('fecha'))
            : null;

        $resumen = $generador->generar($fecha);

        $this->info(sprintf(
            'Snapshot %s: %d cliente(s) con saldo · total %s · vencido %s',
            $resumen['fecha'],
            $resumen['clientes'],
            $resumen['saldo_total'],
            $resumen['saldo_vencido'],
        ));

        if ($this->option('purgar')) {
            $purgados = $generador->purgarAntiguos();
            $this->info("Purga de retención: {$purgados} snapshot(s) eliminados");
        }

        return self::SUCCESS;
    }
}
