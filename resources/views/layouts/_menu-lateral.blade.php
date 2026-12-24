<!--------------------------------------------------------------------------
  Menú Lateral Navegable - Aplicación Monolítica SGCXC
  Se adapta automáticamente según el rol del usuario autenticado.
  Usa los roles definidos en SharedKernel\Enums\Rol.
-------------------------------------------------------------------------->

<nav class="bg-dark text-white min-h-screen p-4">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-xl font-bold">SGCXC Sistema</h2>
    </div>

    <!-- Perfil de usuario -->
    <div class="bg-gray-800 rounded-lg p-3 mb-6">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 rounded-full bg-primary flex items-center justify-center text-white font-medium">
                {{ Str::upper(substr(auth()->user()->nombre ?? auth()->user()->usuario ?? 'U', 0, 1)) }}
            </div>
            <div>
                <p class="text-sm font-medium">{{ auth()->user()->nombre ?? auth()->user()->usuario }}</p>
                <p class="text-xs text-gray-300">{{ auth()->user()->rolEnum()?->etiqueta() ?? auth()->user()->rol }}</p>
            </div>
        </div>
    </div>

    <!-- Menú principal -->
    <ul class="space-y-1">
        <!-- Enlace home / panel -->
        <li>
            <a href="/panel" class="flex items-center px-3 py-2 rounded-lg hover:bg-primary/20 transition-all font-medium text-white group">
                <i class="fas fa-tachometer-alt mr-3 group-hover:text-primary transition-colors"></i>
                <span>Panel</span>
            </a>
        </li>

        <!-- Role-based menu items -->
        <!-- Rol: Admin Técnico -->
        @can('administrar')
        <li>
            <a href="#admin" class="flex items-center px-3 py-2 rounded-lg hover:bg-primary/20 transition-all font-medium text-white group">
                <i class="fas fa-cog mr-3 group-hover:text-primary transition-colors"></i>
                <span>Administración</span>
            </a>
            <ul class="mt-2 pl-6 bg-gray-900 rounded collapsed">
                <li>
                    <a href="/admin/usuarios" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-users mr-2"></i> Usuarios y Parámetros
                    </a>
                </li>
            </ul>
        </li>
        @endcan

        <!-- Rol: Supervisor -->
        @if (auth()->user()->rolEnum()?->veCarteraConsolidada() || auth()->user()->hasAnyPermission(['cartera.ver.consolidada', 'reportes.ver']))
        <li>
            <a href="#cartera" class="flex items-center px-3 py-2 rounded-lg hover:bg-primary/20 transition-all font-medium text-white group">
                <i class="fas fa-folder mr-3 group-hover:text-primary transition-colors"></i>
                <span>Cartera</span>
            </a>
            <ul class="mt-2 pl-6 bg-gray-900 rounded collapsed">
                <li>
                    <a href="/cartera" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-chart-bar mr-2"></i> Panel Cartera
                    </a>
                </li>
                <li>
                    <a href="/cobranza" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-hand-holding-usd mr-2"></i> Cobranza
                    </a>
                </li>
                <li>
                    <a href="/asignacion" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-exchange-alt mr-2"></i> Asignación
                    </a>
                </li>
            </ul>
        </li>
        @endif

        <!-- Rol: Especialista -->
        @if (auth()->user()->hasAnyPermission(['cartera.ver.propia', 'gestion.registrar', 'promesa.registrar']))
        <li>
            <a href="#operacion" class="flex items-center px-3 py-2 rounded-lg hover:bg-primary/20 transition-all font-medium text-white group">
                <i class="fas fa-tasks mr-3 group-hover:text-primary transition-colors"></i>
                <span>Operación</span>
            </a>
            <ul class="mt-2 pl-6 bg-gray-900 rounded collapsed">
                <li>
                    <a href="/cartera" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-chart-bar mr-2"></i> Mi Cartera
                    </a>
                </li>
                <li>
                    <a href="/cobranza" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-hand-holding-usd mr-2"></i> Mis Cobranzas
                    </a>
                </li>
            </ul>
        </li>
        @endif

        <!-- Rol: Auditor -->
        @if (auth()->user()->rolEnum()?->soloLectura() || auth()->user()->hasAnyPermission(['reportes.ver']))
        <li>
            <a href="#reportes" class="flex items-center px-3 py-2 rounded-lg hover:bg-primary/20 transition-all font-medium text-white group">
                <i class="fas fa-chart-pie mr-3 group-hover:text-primary transition-colors"></i>
                <span>Reportes</span>
            </a>
            <ul class="mt-2 pl-6 bg-gray-900 rounded collapsed">
                <li>
                    <a href="/kpis" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-tasks mr-2"></i> KPIs Ejecutivos
                    </a>
                </li>
                <li>
                    <a href="/integracion" class="block px-3 py-1 text-sm text-gray-300 hover:bg-gray-800 transition-all">
                        <i class="fas fa-exchange-alt mr-2"></i> Integración ERP
                    </a>
                </li>
            </ul>
        </li>
        @endif
    </ul>

    <!-- Footer del menú -->
    <div class="mt-8 pt-8 border-t border-gray-800 text-xs text-gray-400">
        <p class="text-center mb-2">SGCXC v1.0</p>
        <p class="text-center">Fase 0 - Base del Sistema</p>
    </div>
</nav>