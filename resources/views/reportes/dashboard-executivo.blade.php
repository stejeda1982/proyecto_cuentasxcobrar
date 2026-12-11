<!blade
@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">

    <!-- KPI: Cartera Total -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-primary hover:hover:shadow-lg transition">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Cartera Total</p>
                <p class="text-3xl font-bold text-primary" id="kpi-cartera-monto">$0.00</p>
            </div>
            <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-primary/10 text-primary">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v6l4 2"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver detalles</p>
    </div>

    <!-- KPI: Vencido -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-danger hover:hover:shadow-lg transition">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Cartera Vencida</p>
                <p class="text-3xl font-bold text-danger" id="kpi-vencido-monto">$0.00</p>
            </div>
            <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-danger/10 text-danger">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 9v2m0-9v2m4.5-5.25a3 3 0 110-5.5 3 3 0 010 5.5z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l3-3m0 0l-3-3m3 3H10"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver detalles</p>
    </div>

    <!-- KPI: Promesas -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-info hover:hover:shadow-lg transition">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Promesas Activas</p>
                <p class="text-3xl font-bold text-info" id="kpi-promesas">0</p>
            </div>
            <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-info/10 text-info">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    <circle cx="9" cy="9" r="3"></circle>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 10h.01M15 10h.01M9 15h.01M15 15h.01"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver detalles</p>
    </div>

    <!-- KPI: Evolución -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-warning hover:hover:shadow-lg transition">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Evolución</p>
                <p class="text-3xl font-bold" id="kpi-evolucion">+0%</p>
                <p class="text-xs" id="kpi-evolucion-desc">vs mes anterior</p>
            </div>
            <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-warning/10 text-warning">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2V7a2 2 0 002 2h2a2 2 0 002-2m0 7a2 2 0 012 2h2a2 2 0 012 2m0 0a2 2 0 01-2 2H5a2 2 0 01-2-2"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver detalles</p>
    </div>
</div>

<!-- Distribución por Rango -->
<div class="bg-white rounded-xl shadow-sm p-6">
    <h2 class="text-xl font-bold text-dark mb-4">Distribución de Cartera</h2>
    <div class="space-y-3" id="distribucion-rangos">
        <p class="text-sm text-gray-500">Cargando...</p>
    </div>
</div>

<!-- Tabla Ejecutivos -->
<div class="mt-6 bg-white rounded-xl shadow-sm p-6">
    <h2 class="text-xl font-bold text-dark mb-4">Rendimiento Ejecutivo</h2>
    <div class="overflow-x-auto">
        <table class="min-w-full bg-white rounded-xl shadow-sm">
            <thead>
                <tr class="border-b border-gray-200">
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Ejecutivo</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Carteras</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Monto</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Tasa Cobro</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Vencidas</th>
                </tr>
            </thead>
            <tbody id="tbl-ejecutivos">
                <tr><td class="p-4 text-center text-gray-500" colspan="5">Cargando...</td></tr>
            </tbody>
        </table>
    </table>
</div>
@endsection