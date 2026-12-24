<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\GestorAsignaciones;

/**
 * Datos demo para la PRUEBA FUNCIONAL LOCAL (no es parte del pipeline de
 * producción). La carga ERP (T1.4) persiste los movimientos en
 * cartera_cobranzas; la bandeja, el aging y la asignación (Fases 2-4)
 * trabajan sobre la tabla gestionable cartera_facturas, que en operación
 * proviene del ERP. Este seeder siembra facturas con vencimientos que
 * cubren los cinco niveles N0-N4 y asigna dos clientes al especialista
 * para poder probar el aislamiento por CuentaPolicy (RF-ASI-05).
 *
 * Uso:  php artisan db:seed --class=DemoFuncionalSeeder --force
 * Es idempotente: si ya hay facturas, no repite la siembra.
 */
class DemoFuncionalSeeder extends Seeder
{
    /** @var array<string, list<array{0: int, 1: string, 2: ?string}>> */
    private array $plan = [
        // código_erp => [días hasta vencimiento (negativo = vencida), saldo, servicio]
        'CLI-001' => [[-12, '4500.00', 'Internet'], [-48, '2300.50', 'Televisión'], [10, '1800.00', 'Internet']],
        'CLI-002' => [[-210, '9800.00', null], [-90, '3100.00', 'Televisión']],
        'CLI-003' => [[-25, '7000.00', 'Internet'], [-70, '5200.00', 'Televisión']],
        'CLI-004' => [[-5, '15000.00', 'Internet'], [20, '4000.00', 'Televisión']],
    ];

    public function run(): void
    {
        if (Factura::count() > 0) {
            $this->command?->info('Facturas ya presentes en cartera; se omite la siembra demo.');

            return;
        }

        $creadas = 0;
        foreach ($this->plan as $codigo => $facturas) {
            $cliente = Cliente::where('codigo_erp', $codigo)->first();
            if (! $cliente) {
                $this->command?->warn("Cliente {$codigo} no existe (¿corrió integracion:cargar?): sus facturas se omiten.");

                continue;
            }

            foreach ($facturas as $i => [$dias, $saldo, $servicio]) {
                $folio = $codigo.'-F'.($i + 1);

                Factura::create([
                    'cliente_id' => $cliente->id,
                    'folio' => $folio,
                    'folio_erp' => $folio,
                    'servicio' => $servicio,
                    'monto_total' => $saldo,
                    'saldo_pendiente' => $saldo,
                    'moneda' => 'MXN',
                    'fecha_emision' => now()->addDays($dias)->subDays(30)->toDateString(),
                    'fecha_vencimiento' => now()->addDays($dias)->toDateString(),
                    'estado' => $dias <= 0 ? 'vencida' : 'vigente',
                ]);
                $creadas++;
            }
        }

        // Asignación real (T4.1, RF-ASI-01): dos clientes al primer
        // especialista; el resto queda sin asignar para probar la
        // distribución masiva desde el panel del supervisor.
        $especialistas = GestorAsignaciones::especialistas();
        if ($especialistas->isNotEmpty()) {
            foreach (Cliente::whereIn('codigo_erp', ['CLI-001', 'CLI-003'])->get() as $cliente) {
                GestorAsignaciones::asignar($cliente, $especialistas->first(), 'Prueba funcional local');
            }
        }

        $this->command?->info("Demo funcional: {$creadas} factura(s) creada(s) en ".Cliente::count().' cliente(s).');
    }
}
