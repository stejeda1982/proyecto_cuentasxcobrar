<!DOCTYPE html>
<html lang="es" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Ejecutivo - KPIs</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    <style>
        :root {
            --primary: #1e40af;
            --primary-dark: #1e3a8a;
            --success: #059669;
            --warning: #d97706;
            --danger: #dc2626;
            --info: #0891b2;
            --light: #f8f9fa;
            --dark: #1e293b;
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">

<div class="max-w-7xl mx-auto p-4">

    <!-- Header -->
    <header class="mb-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-2xl font-bold text-dark">Dashboard Ejecutivo</h1>
                <p class="text-sm text-gray-600">Sistema de Gestión de Cuentas por Cobrar</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-xs text-gray-500 font-medium" id="fechaHoy"></span>
                <button onclick="exportarPDF()" class="px-3 py-1.5 text-sm text-white bg-primary rounded hover:bg-primary-dark transition">
                    Exportar PDF
                </button>
                <button onclick="exportarExcel()" class="px-3 py-1.5 text-sm text-gray-700 bg-light rounded border border-gray-200 hover:bg-gray-100 transition">
                    Exportar Excel
                </button>
            </div>
        </div>

        <p class="text-sm text-gray-500" id="ultimaActualizacion"></p>
    </header>

    <!-- KPIs Principales -->
    <section class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <!-- Cartera Total -->
        <div class="bg-white rounded-xl shadow-sm p-5 border-l-4 border-primary">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm text-gray-500">Cartera Total</p>
                    <p class="text-3xl font-bold text-primary" id="kpi-cartera-monto">
                        $0.00
                    </p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-primary/10 text-primary">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v6l4 2"></path>
                    </svg>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-1" id="kpi-cartera-clientes">0 clientes</p>
        </div>

        <!-- Cartera Vencida -->
        <div class="bg-white rounded-xl shadow-sm p-5 border-l-4 border-danger">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm text-gray-500">Cartera Vencida</p>
                    <p class="text-3xl font-bold text-danger" id="kpi-vencido-monto">
                        $0.00
                    </p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-danger/10 text-danger">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 9v2m0-9v2m4.5-5.25a3 3 0 110-5.5 3 3 0 010 5.5z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l3-3m0 0l-3-3m3 3H10"></path>
                    </svg>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-1" id="kpi-vencido-pct">0%</p>
        </div>

        <!-- Promesas Activas -->
        <div class="bg-white rounded-xl shadow-sm p-5 border-l-4 border-info">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm text-gray-500">Promesas Activas</p>
                    <p class="text-3xl font-bold text-info" id="kpi-promesas-activas">0</p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-info/10 text-info">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        <circle cx="9" cy="9" r="3"></circle>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 10h.01M15 10h.01M9 15h.01M15 15h.01"></path>
                    </svg>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-1" id="kpi-promesas-incumplidas">0 incumplidas</p>
        </div>

        <!-- Evolución -->
        <div class="bg-white rounded-xl shadow-sm p-5 border-l-4 border-warning">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm text-gray-500">Evolución Cobranzas</p>
                    <p class="text-3xl font-bold" id="kpi-evolucion" style="color: {{ $evolucion >= 0 ? 'var(--success)' : 'var(--danger)' }}">
                        +0%
                    </p>
                    <p class="text-xs" id="kpi-evolucion-desc">vs mes anterior</p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-warning/10 text-warning">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2V7a2 2 0 002 2h2a2 2 0 002-2m0 7a2 2 0 012 2h2a2 2 0 012 2m0 0a2 2 0 01-2 2H5a2 2 0 01-2-2m7-3a2 2 0 00-2-2H8a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2m0 0a2 2 0 012-2h2a2 2 0 012 2m0 0a2 2 0 01-2 2H5a2 2 0 01-2-2"></path>
                    </svg>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-1" id="kpi-evolucion-detalle">vs mes anterior</p>
        </div>
    </section>

    <!-- Distribución por Rango -->
    <section class="mt-6">
        <div class="bg-white rounded-xl shadow-sm p-6">
            <h2 class="text-xl font-bold text-dark mb-4">Distribución de Cartera por Envejecimiento</h2>
            <div class="space-y-3" id="distribucion-rangos">
                <!-- Dinámico via JS -->
            </div>
        </div>
    </section>

    <!-- Riesgo por Usuario -->
    <section class="mt-6">
        <div class="bg-white rounded-xl shadow-sm p-6">
            <h2 class="text-xl font-bold text-dark mb-4">Rendimiento por Ejecutivo</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full bg-white rounded-xl shadow-sm">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="p-3 text-left text-xs font-medium text-gray-500">Ejecutivo</th>
                            <th class="p-3 text-left text-xs font-medium text-gray-500">Cobranzas</th>
                            <th class="p-3 text-left text-xs font-medium text-gray-500">Monto</th>
                            <th class="p-3 text-left text-xs font-medium text-gray-500">Tasa Cobro</th>
                            <th class="p-3 text-left text-xs font-medium text-gray-500">Vencidas</th>
                        </tr>
                    </thead>
                    <tbody id="rendimiento-usuarios">
                        <!-- Dinámico via JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </section>

</div>

<!-- Modal de Exportación -->
<div id="export-modal" class="fixed inset-0 bg-black/40 backdrop-blur-sm hidden items-center justify-center z-50">
    <div class="bg-white rounded-xl p-6 max-w-sm w-full text-center">
        <h3 class="text-xl font-bold mb-4">Exportando...</h3>
        <p class="text-gray-500 mb-6">Por favor, espere mientras se genera el archivo.</p>
        <div class="animate-spin rounded-full h-8 w-8 mx-auto border-b-2 border-primary"></div>
        <button onclick="cerrarModal()" class="mt-4 px-4 py-1 text-sm text-white bg-primary rounded hover:bg-primary-dark transition">Cerrar</button>
    </div>
</div>

<script>
    // Inicializar dashboard
    document.addEventListener('DOMContentLoaded', function() {
        cargarKPIs();
        actualizarFecha();
    });

    // Actualizar fecha en tiempo real
    function actualizarFecha() {
        const ahora = new Date();
        const opciones = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
        document.getElementById('fechaHoy').textContent = 'Fecha: ' + ahora.toLocaleDateString('es-MX', opciones);
    }

    // Cargar KPIs desde el backend
    async function cargarKPIs() {
        try {
            // Obtener KPIs principales
            const kpiRes = await fetch('/kpis');
            const kpiData = await kpiRes.json();

            // Actualizar cartera total
            document.getElementById('kpi-cartera-monto').textContent =
                'S/ ' + kpiData.kpis.cartera_total.monto.toLocaleString('es-MX');

            document.getElementById('kpi-cartera-clientes').textContent =
                kpiData.kpis.cartera_total.clientes + ' clientes';

            // Actualizar vencido
            document.getElementById('kpi-vencido-monto').textContent =
                'S/ ' + kpiData.kpis.vencido.monto.toLocaleString('es-MX');

            document.getElementById('kpi-vencido-pct').textContent =
                kpiData.kpis.vencido.porcentaje_cartera + '% de cartera';

            // Actualizar promesas
            document.getElementById('kpi-promesas-activas').textContent =
                kpiData.kpis.promesas.activas;

            document.getElementById('kpi-promesas-incumplidas').textContent =
                '(' + kpiData.kpis.promesas.incumplidas + ' incumplidas)';

            // Actualizar evolución
            const evol = kpiData.kpis.actividad;
            const elemEvo = document.getElementById('kpi-evolucion');
            elemEvo.textContent = '+' + evol.evolucion_percent + '%';
            elemEvo.style.color = evol.es_positiva ? 'var(--success)' : 'var(--danger)';
            document.getElementById('kpi-evolucion-desc').textContent = evol.evolucion_percent >= 0 ?
                'Mejoría respecto al mes anterior' :
                'Ligera disminución vs mes anterior';

            // Cargar distribución de rangos
            cargarDistribucionRangos(kpiData.distribucion_rangos);

            // Cargar rendimiento ejecutivo
            cargarRendimientoUsuarios(kpiData.reporte_rendimiento);

            // Actualizar última hora
            document.getElementById('ultimaActualizacion').textContent =
                'Última actualización: ' + new Date().toLocaleTimeString('es-MX');

        } catch (error) {
            console.error('Error cargando KPIs:', error);
        }
    }

    function cargarDistribucionRangos(distribucion) {
        const container = document.getElementById('distribucion-rangos');
        const rangos = ['corriente', '0-30', '31-60', '61-90', '90+'];
        const labels = ['Corriente', '0-30 días', '31-60 días', '61-90 días', '90+ días'];
        const colores = ['#10b981', '#3b82f6', '#f59e0b', '#ef4444', '#dc2626'];

        let html = '';
        rangos.forEach((rango, i) => {
            const datos = distribucion[rango] || { clientes: 0, monto: 0, porcentaje: 0 };
            html += `
                <div class="flex items-center justify-between py-2">
                    <span class="font-medium">${labels[i]}</span>
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full" style="background: ${colores[i]}"></span>
                        <span class="text-sm text-gray-500">${datos.clientes} clientes (${datos.porcentaje}%)</span>
                    </div>
                    <span class="text-right font-semibold">${datos.monto > 0 ? 'S/ ' + datos.monto.toLocaleString('es-MX') : 'N/A'}</span>
                </div>
            `;
        });

        container.innerHTML = html;
    }

    function cargarRendimientoUsuarios(reporte) {
        const tbody = document.getElementById('rendimiento-usuarios');

        if (!reporte.usuarios || reporte.usuarios.length === 0) {
            tbody.innerHTML = '<tr><td class="p-4 text-center text-gray-500" colspan="5">No hay datos de rendimiento</td></tr>';
            return;
        }

        let html = '';
        reporte.usuarios.forEach((user, i) => {
            const color = i % 2 === 0 ? 'bg-gray-50' : 'white';
            html += `
                <tr class="${color} border-b border-gray-100">
                    <td class="p-3 font-medium">${user.usuario}</td>
                    <td class="p-3 text-sm text-gray-600">${user.cobranzas_asignadas}</td>
                    <td class="p-3 font-medium">S/ ${user.monto_total.toLocaleString('es-MX')}</td>
                    <td class="p-3 text-sm">
                        ${user.tasa_cobro > 0 ? user.tasa_cobro + '%' : 'N/A'}
                    </td>
                    <td class="p-3 text-sm text-danger">
                        ${user.cobranzas_vencidas}
                    </td>
                </tr>
            `;
        });

        tbody.innerHTML = html;
    }

    // Funciones de exportación
    function exportarPDF() {
        // En producción, esto llamaría a un endpoint API que genera PDF
        alert('Función de exportación PDF en desarrollo. Use la opción de exportar Excel o contacte al administrador.');
    }

    function exportarExcel() {
        // En producción, esto llamaría a un endpoint API que genera Excel
        alert('Función de exportación Excel en desarrollo. Los datos se pueden copiar desde la consola.');
    }

    function cerrarModal() {
        const modal = document.getElementById('export-modal');
        modal.classList.add('hidden');
    }
</script>

</body>
</html>