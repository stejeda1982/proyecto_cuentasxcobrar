<!blade
@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-6">

    <!-- Cargas Totales -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-primary">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Cargas Totales</p>
                <p class="text-3xl font-bold" id="cargas-totales">0</p>
            </div>
            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-primary/10 text-primary">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v6l4 2"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver cargas</p>
    </div>

    <!-- Cargas Pending -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-warning">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Cargas Pendientes</p>
                <p class="text-3xl font-bold" id="cargas-pendientes">0</p>
            </div>
            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-warning/10 text-warning">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 9v2m0-9v2m4.5-5.25a3 3 0 110-5.5 3 3 0 010 5.5z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l3-3m0 0l-3-3m3 3H10"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Reintentar</p>
    </div>

    <!-- Éxito Ratio -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-success">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Tasa de Éxito</p>
                <p class="text-3xl font-bold" id="tasa-exito">0%</p>
            </div>
            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-success/10 text-success">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l13-6-13-6m0 16l13-6-13 6"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver estadísticas</p>
    </div>

    <!-- Errores -->
    <div class="bg-white rounded-xl shadow-sm p-6 border-l-4 border-danger">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Errores Totales</p>
                <p class="text-3xl font-bold" id="errores-totales">0</p>
            </div>
            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-danger/10 text-danger">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 9v2m0-9v2m-3-3H3v10c8 8 20 8 28 0l4-16v16zM6 2a6 6 0 00-6 6v14a6 6 0 006 6h12a6 6 0 006-6v-14a6 6 0 00-6-6H6z"></path>
                </svg>
            </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">Ver fallos</p>
    </div>
</div>

<!-- Última Actualización -->
<div class="mt-6 bg-white rounded-xl shadow-sm p-6">
    <h3 class="text-semibold mb-4">Última Actualización</h3>
    <p class="text-sm text-gray-500" id "ultima-actualizacion">Cargando...</p>
</div>
@endsection