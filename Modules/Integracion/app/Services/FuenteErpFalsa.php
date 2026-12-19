<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

use Modules\Integracion\Contracts\ErpSourceInterface;

/**
 * Fuente ERP falsa y determinista (T1.2, entornos sin ERP).
 *
 * Igual que NullLdapAuthenticator en la Fase 0: permite ejecutar la carga
 * nocturna completa, los reprocesos y las pruebas E2E sin un ERP accesible.
 * El dataset es pequeño y con fechas relativas a hoy, para que el aging
 * y los snapshots resulten coherentes.
 */
class FuenteErpFalsa implements ErpSourceInterface
{
    /** @var array<string, array[]> Dataset determinista por entidad. */
    protected array $dataset;

    public function __construct()
    {
        $this->dataset = [
            'clientes' => [
                ['tipo' => 'cliente', 'clave_erp' => 'CLI-001', 'nombre' => 'Comercial Acme SA de CV', 'rfc' => 'ACM070801HJ12', 'email' => 'cxc@acme.test', 'telefono' => '555-0100', 'ciudad' => 'Ciudad de México', 'limite_credito' => 50000.0, 'condicion_pago' => 'Crédito 30 días', 'estado_credito' => 'activo'],
                ['tipo' => 'cliente', 'clave_erp' => 'CLI-002', 'nombre' => 'Servicios Beta SRL', 'rfc' => 'BET070801XY22', 'email' => 'cxc@beta.test', 'telefono' => '555-0200', 'ciudad' => 'Monterrey', 'limite_credito' => 30000.0, 'condicion_pago' => 'Crédito 45 días', 'estado_credito' => 'activo'],
                ['tipo' => 'cliente', 'clave_erp' => 'CLI-003', 'nombre' => 'Grupo Gamma SA', 'rfc' => 'GAM070801KL33', 'email' => 'cxc@gamma.test', 'telefono' => '555-0300', 'ciudad' => 'Guadalajara', 'limite_credito' => 80000.0, 'condicion_pago' => 'Crédito 60 días', 'estado_credito' => 'activo'],
                ['tipo' => 'cliente', 'clave_erp' => 'CLI-004', 'nombre' => 'Distribuidora Delta SA de CV', 'rfc' => 'DEL070801MN44', 'email' => 'cxc@delta.test', 'telefono' => '555-0400', 'ciudad' => 'Puebla', 'limite_credito' => 20000.0, 'condicion_pago' => 'Contado', 'estado_credito' => 'suspendido'],
            ],
            'facturas' => [
                ['tipo' => 'factura', 'clave_erp' => 'FAC-0001', 'cliente_codigo' => 'CLI-001', 'numero_factura' => 'FAC-0001', 'monto' => 15000.0, 'moneda' => 'MXN', 'fecha_emision' => now()->subDays(40)->toDateString(), 'fecha_vencimiento' => now()->subDays(10)->toDateString(), 'impuesto' => 2400.0, 'subtotal' => 12600.0],
                ['tipo' => 'factura', 'clave_erp' => 'FAC-0002', 'cliente_codigo' => 'CLI-002', 'numero_factura' => 'FAC-0002', 'monto' => 8200.5, 'moneda' => 'MXN', 'fecha_emision' => now()->subDays(75)->toDateString(), 'fecha_vencimiento' => now()->subDays(45)->toDateString(), 'impuesto' => 1312.08, 'subtotal' => 6888.42],
                ['tipo' => 'factura', 'clave_erp' => 'FAC-0003', 'cliente_codigo' => 'CLI-003', 'numero_factura' => 'FAC-0003', 'monto' => 45300.0, 'moneda' => 'MXN', 'fecha_emision' => now()->subDays(15)->toDateString(), 'fecha_vencimiento' => now()->addDays(15)->toDateString(), 'impuesto' => 7248.0, 'subtotal' => 38052.0],
                ['tipo' => 'factura', 'clave_erp' => 'FAC-0004', 'cliente_codigo' => 'CLI-001', 'numero_factura' => 'FAC-0004', 'monto' => 9750.25, 'moneda' => 'MXN', 'fecha_emision' => now()->subDays(5)->toDateString(), 'fecha_vencimiento' => now()->addDays(25)->toDateString(), 'impuesto' => 1560.04, 'subtotal' => 8190.21],
            ],
            'pagos' => [
                ['tipo' => 'pago', 'clave_erp' => 'PAG-0001', 'cliente_codigo' => 'CLI-001', 'numero_pago' => 'PAG-0001', 'factura_numero' => 'FAC-0004', 'monto_pagado' => 9750.25, 'metodo_pago' => 'transferencia', 'fecha_pago' => now()->subDays(2)->toDateString(), 'referencia_bancaria' => 'TRF-8899'],
                ['tipo' => 'pago', 'clave_erp' => 'PAG-0002', 'cliente_codigo' => 'CLI-003', 'numero_pago' => 'PAG-0002', 'factura_numero' => 'FAC-0003', 'monto_pagado' => 20000.0, 'metodo_pago' => 'cheque', 'fecha_pago' => now()->subDays(1)->toDateString(), 'referencia_bancaria' => 'CHQ-1122'],
            ],
        ];
    }

    public function identificador(): string
    {
        return 'demo';
    }

    public function clientes(?string $desde = null): array
    {
        return $this->dataset['clientes'];
    }

    public function facturas(?string $desde = null): array
    {
        return $this->dataset['facturas'];
    }

    public function pagos(?string $desde = null): array
    {
        return $this->dataset['pagos'];
    }

    public function consultarFactura(string $clave): ?array
    {
        foreach ($this->dataset['facturas'] as $factura) {
            if (($factura['clave_erp'] ?? null) === $clave) {
                return $factura;
            }
        }

        return null;
    }

    public function consultarCliente(string $clave): ?array
    {
        foreach ($this->dataset['clientes'] as $cliente) {
            if (($cliente['clave_erp'] ?? null) === $clave) {
                return $cliente;
            }
        }

        return null;
    }
}
