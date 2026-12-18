<!blade
@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">

    <!-- Acciones Proximas -->
    <div class="bg-white rounded-xl shadow-sm p-6">
        <h3 class="text-semibold mb-4">Acciones Próximas a Vencer</div>
        <p class="text-sm text-gray-500" id="acciones-proximas">Cargando...</p>
    </div>

    <!-- Promesas Vencidas -->
    <div class="bg-white rounded-xl shadow-sm p-6">
        <h3 class="text-semibold mb-4">Promesas Vencidas</h3>
        <p class="text-sm text-gray-500" id="promesas-vencidas">Cargando...</p>
    </div>

    <!-- Total Cobrado -->
    <div class="bg-white rounded-xl shadow-sm p-6">
        <h3 class="text-semibold mb-4">Total Cobrado Hoy</h3>
        <p class="text-3xl font-bold text-success" id="total-cobrado-hoy">$0.00</p>
        <p class="text-sm text-gray-500">de cobranzas realizadas</p>
    </div>
</div>

<!-- Tabla de Acciones Pendientes -->
<div class="mt-6 bg-white rounded-xl shadow-sm p-6">
    <h3 class="text-semibold mb-4">Mis Acciones de Cobranza</h3>
    <div class="overflow-x-auto">
        <table class="min-w-full bg-white rounded-xl shadow-sm">
            <thead>
                <tr class="border-b border-gray-200">
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Tipo</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Descripción</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Fecha</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Prioridad</th>
                    <th class="p-3 text-left text-xs font-medium text-gray-500">Estado</th>
                </tr>
            </thead>
            <tbody id="tbl-actions">
                <tr><td class="p-4 text-center text-gray-500" colspan="5">Cargando...</td></tr>
            </tbody>
        </table>
    </table>
</div>
@endsection