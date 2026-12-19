<?php

declare(strict_types=1);

namespace Modules\Integracion\Contracts;

/**
 * Puerto de fuente de datos del ERP (T1.1).
 *
 * El módulo de Integración depende de esta abstracción y no de un cliente
 * HTTP concreto (inversión de dependencias): ApiErpConnector para el ERP
 * real (T1.2) o FuenteErpFalsa en entornos sin ERP.
 *
 * Cada método devuelve registros crudos «tal cual» los entrega el ERP,
 * listos para entrar al pipeline: validar → transformar → persistir.
 */
interface ErpSourceInterface
{
    /** Identificador de la fuente (p. ej. 'sap', 'erp-rest', 'demo'). */
    public function identificador(): string;

    /** Clientes activos del ERP; $desde filtra cambios recientes (RFC 3339). */
    public function clientes(?string $desde = null): array;

    /** Facturas pendientes de cobro del ERP. */
    public function facturas(?string $desde = null): array;

    /** Pagos aplicados a facturas. */
    public function pagos(?string $desde = null): array;

    /**
     * Consulta dirigida de una factura concreta durante el día (RF-INT-07).
     *
     * @return array|null Registro crudo de la factura, o null si no existe.
     */
    public function consultarFactura(string $clave): ?array;

    /**
     * Consulta dirigida de un cliente concreto (RF-INT-07).
     *
     * @return array|null Registro crudo del cliente, o null si no existe.
     */
    public function consultarCliente(string $clave): ?array;
}
