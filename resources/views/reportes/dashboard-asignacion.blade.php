<!blade
@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">

    <!-- Distribución Actual -->
    <div class="bg-white rounded-xl shadow-sm p-6">
        <h3 class="text-semibold mb-4">Distribución Actual</h3>
        <div class="h-96 overflow-y-auto">
            <p class="text-sm text-gray-500 text-center py-8">Cargando distribución...</p>
        </div>
    </div>

    <!-- Mi Cartera -->
    <div class="bg-white rounded-xl shadow-sm p-6">
        <h3 class="text-semibold mb-4">Mi Cartera</h3>
        <div class="h-96 overflow-y-auto">
            <p class="text-sm text-gray-500 text-center py-8">Cargando mi cartera...</p>
        </div>
    </div>
</div>

<!-- Estadísticas de Equilibrio -->
<div class="mt-6 bg-white rounded-xl shadow-sm p-6">
    <h3 class="text-semibold mb-4">Índice de Equilibrio</h3>
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xl font-bold" id="indice-equilibrio">0%</p>
            <p class="text-sm text-gray-500">Desviación estándar</p>
        </div>
        <div>
            <p class="text-xl font-bold" id="carga-promedio">$0.00</p>
            <p class="text-sm text-gray-500">Carga promedio por ejecutivo</p>
        </div>
    </div>
    <div class="mt-4">
        <div class="bg-gray-200 rounded-full h-2">
            <div class="bg-primary h-2 rounded-full" style="width: 0%"></div>
        </div>
        <p class="text-xs text-gray-500" id="texto-equilibrio">Perfectamente balanceado</p>
    </div>
</div>
@endsection