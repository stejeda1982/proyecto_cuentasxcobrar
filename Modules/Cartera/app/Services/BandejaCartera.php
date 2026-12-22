<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Cartera\Models\Cliente;

/**
 * Bandeja priorizada de cartera (T2.3, RF-CAR-03).
 *
 * Lista interactiva de clientes con su cartera abierta: filtros por
 * nivel N0-N4, bucket de aging y búsqueda por nombre/RFC/código ERP;
 * orden por prioridad (saldo vencido, aging, nivel) o por columnas;
 * paginación server-side. La priorización dinámica (RF-CAR-08) pondera
 * 40 % nivel + 35 % antigüedad (saturada a 180 días) + 25 % proporción
 * de saldo vencido.
 *
 * El criterio de rendimiento del PLN (§6.6: página inicial < 3 s P95)
 * se sostiene en eager loading de facturas abiertas + vista de
 * conveniencia e índices (T2.6), sin N+1 por cliente.
 */
class BandejaCartera
{
    /** Niveles de cobranza del cliente (T2.2). */
    public const NIVELES = ['N0', 'N1', 'N2', 'N3', 'N4'];

    /** Buckets de aging (RF-CAR-01) más «corriente». */
    public const BUCKETS = ['corriente', '0-30', '31-60', '61-90', '91-180', '+180'];

    /** Órdenes admitidos de la bandeja. */
    public const ORDENES = ['prioridad', 'saldo', 'antiguedad', 'cliente'];

    /** Tamaño de página por defecto. */
    public const POR_PAGINA_DEFECTO = 25;

    /**
     * Clientes con cartera abierta, filtrados, priorizados y paginados.
     *
     * @param  array<string, mixed>  $filtros  buscar|nivel|bucket|orden|por_pagina|page
     * @return LengthAwarePaginator<int, mixed>
     */
    public function clientes(array $filtros = []): LengthAwarePaginator
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $nivel = in_array($filtros['nivel'] ?? '', self::NIVELES, true) ? (string) $filtros['nivel'] : '';
        $bucket = in_array($filtros['bucket'] ?? '', self::BUCKETS, true) ? (string) $filtros['bucket'] : '';
        $orden = in_array($filtros['orden'] ?? '', self::ORDENES, true) ? (string) $filtros['orden'] : 'prioridad';
        $porPagina = max(1, (int) ($filtros['por_pagina'] ?? self::POR_PAGINA_DEFECTO));
        $pagina = max(1, (int) ($filtros['page'] ?? 1));

        $query = Cliente::query()
            ->where('activo', true)
            ->with(['facturas' => fn ($q) => $q
                ->whereNotIn('estado', ['pagada'])
                ->orderByDesc('fecha_vencimiento')]);

        if ($buscar !== '') {
            $term = '%'.str_replace('%', '\%', mb_strtolower($buscar)).'%';
            $query->where(fn ($q) => $q
                ->whereRaw('lower(nombre) like ?', [$term])
                ->orWhereRaw('lower(rfc) like ?', [$term])
                ->orWhereRaw('lower(coalesce(codigo_erp, \'\')) like ?', [$term]));
        }

        $clientes = $query->get();

        // Enriquecer: aging agregado por cliente (sobre facturas abiertas)
        $clientes->transform(function ($cliente) {
            $facturasAbiertas = $cliente->facturas;

            $peorDias = $facturasAbiertas->map(fn ($f) => $f->diasVencimiento())->max() ?? 0;

            $cliente->saldo_total = $facturasAbiertas->sum('saldo_pendiente');
            $cliente->saldo_vencido = $facturasAbiertas
                ->filter(fn ($f) => $f->diasVencimiento() > 0)
                ->sum('saldo_pendiente');
            $cliente->bucket_dominante = CatálogoBuckets::bucket($peorDias);
            $cliente->nivel = $this->nivelDominante($facturasAbiertas);
            $cliente->dias_maximo = $peorDias;
            $cliente->facturas_abiertas = $facturasAbiertas->count();

            return $cliente;
        });

        // Solo clientes con cartera abierta (saldo > 0) componen la bandeja.
        $clientes = $clientes->filter(fn ($c) => (float) $c->saldo_total > 0);

        // Filtros calculados sobre la colección enriquecida (bucket/nivel)
        if ($bucket !== '') {
            $clientes = $clientes->filter(fn ($c) => $c->bucket_dominante === $bucket);
        }

        if ($nivel !== '') {
            $clientes = $clientes->filter(fn ($c) => $c->nivel === $nivel);
        }

        // Orden
        $clientes = match ($orden) {
            'saldo' => $clientes->sortByDesc('saldo_vencido')->values(),
            'antiguedad' => $clientes->sortByDesc('dias_maximo')->values(),
            'cliente' => $clientes->sortBy('nombre')->values(),
            default => $clientes->sortByDesc(fn ($c) => $this->scorePrioridad($c))->values(),
        };

        // Paginación manual sobre la colección ordenada: el total real de
        // clientes filtrados gobierna el número de páginas (LengthAware).
        $total = $clientes->count();
        $items = $clientes
            ->forPage($pagina, $porPagina)
            ->values();

        return new LengthAwarePaginator(
            $items,
            $total,
            $porPagina,
            $pagina,
            ['path' => request()->url(), 'pageName' => 'page']
        );
    }

    /**
     * Nivel dominante del cliente: el más alto entre sus facturas abiertas.
     */
    protected function nivelDominante($facturas): string
    {
        $ordenNivel = ['N0' => 0, 'N1' => 1, 'N2' => 2, 'N3' => 3, 'N4' => 4];

        return $facturas
            ->map(fn ($f) => CalculadorAging::nivelPorDias($f->diasVencimiento()))
            ->sortByDesc(fn ($n) => $ordenNivel[$n] ?? 0)
            ->first() ?? 'N0';
    }

    /**
     * Score de prioridad (RF-CAR-08): pondera saldo vencido, antigüedad
     * máxima y nivel de cobranza; mayor score = primero en la bandeja.
     */
    protected function scorePrioridad($cliente): float
    {
        $niveles = ['N0' => 0, 'N1' => 1, 'N2' => 2, 'N3' => 3, 'N4' => 4];
        $scoreNivel = $niveles[$cliente->nivel] ?? 0;
        $scoreDias = min($cliente->dias_maximo / 180.0, 1.0); // saturar a 180 días
        $scoreSaldo = $cliente->saldo_vencido > 0
            ? min($cliente->saldo_vencido / max(1.0, $cliente->saldo_total), 1.0)
            : 0.0;

        return $scoreNivel * 40 + $scoreDias * 35 + $scoreSaldo * 25;
    }
}
