<?php

declare(strict_types=1);

namespace Modules\Integracion\Console\Commands;

use Illuminate\Console\Command;
use Modules\Integracion\Services\EjecutorCargaErp;

/**
 * Carga batch nocturna desde el ERP (T1.4).
 *
 * Ejecuta la carga de clientes, facturas y pagos con UPSERT idempotente,
 * dejando bitácora por entidad en integracion.carga. Programada por el
 * proveedor del módulo (dailyAt + withoutOverlapping).
 */
class CargarCarteraErp extends Command
{
    protected $signature = 'integracion:cargar
        {--entidades=* : Entidades a cargar (clientes, facturas, pagos); por defecto todas}
        {--desde= : Fecha AAAA-MM-DD para carga incremental (solo cambios del ERP desde esa fecha)}';

    protected $description = 'T1.4 — Carga batch desde el ERP (clientes, facturas y pagos) con UPSERT idempotente';

    public function handle(EjecutorCargaErp $ejecutor): int
    {
        $entidades = $this->option('entidades') ?: null;
        $desde = $this->option('desde') ?: null;

        $this->info('Fuente ERP: '.config('integracion.erp.fuente'));

        if ($desde !== null) {
            $this->info('Carga incremental desde: '.$desde);
        }

        $lotes = $ejecutor->cargaNocturna($entidades, $desde);

        foreach ($lotes as $entidad => $lote) {
            $this->line(sprintf(
                ' - %s: lote #%d · %d registro(s) · estado %s',
                $entidad,
                $lote->id,
                $lote->total_registros,
                $lote->estado,
            ));
        }

        return self::SUCCESS;
    }
}
