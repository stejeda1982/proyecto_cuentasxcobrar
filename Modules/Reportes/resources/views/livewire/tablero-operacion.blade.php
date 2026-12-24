<div class="mx-auto max-w-7xl px-6 py-8">
    <header class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">Tablero de operación</h1>
        <p class="mt-1 text-sm text-gray-500">
            Estado del pipeline de integración en tiempo real: última carga, cola de errores, snapshot diario y alertas (RF-REP-05).
        </p>
    </header>

    @if ($tablero['alertas']->isNotEmpty())
        <section class="mb-6 space-y-2" aria-label="Alertas">
            @foreach ($tablero['alertas'] as $alerta)
                <div wire:key="alerta-{{ md5($alerta['mensaje']) }}"
                     class="rounded-lg border px-4 py-3 text-sm {{ $alerta['severidad'] === 'alta' ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-800' }}"
                     role="alert">
                    <span class="font-semibold uppercase">{{ $alerta['severidad'] }}</span> — {{ $alerta['mensaje'] }}
                </div>
            @endforeach
        </section>
    @else
        <div class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status">
            Sin alertas: el pipeline de integración opera con normalidad.
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-gray-200 bg-white shadow-sm" aria-label="Última carga">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
                <h2 class="text-sm font-semibold text-gray-700">Última carga del ERP</h2>
            </div>
            @if ($tablero['ultima_carga'] === null)
                <p class="px-4 py-4 text-sm text-gray-500">Aún no se ha ejecutado ninguna carga.</p>
            @else
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 px-4 py-4 text-sm">
                    <dt class="text-gray-500">Origen</dt>
                    <dd class="font-medium">{{ $tablero['ultima_carga']['origen'] }}</dd>
                    <dt class="text-gray-500">Estado</dt>
                    <dd class="font-medium {{ $tablero['ultima_carga']['estado'] === 'error' ? 'text-red-600' : 'text-green-700' }}">
                        {{ $tablero['ultima_carga']['estado'] }}
                    </dd>
                    <dt class="text-gray-500">Inicio</dt>
                    <dd>{{ $tablero['ultima_carga']['inicio'] ?? '—' }}</dd>
                    <dt class="text-gray-500">Duración</dt>
                    <dd>{{ $tablero['ultima_carga']['duracion_ms'] !== null ? number_format($tablero['ultima_carga']['duracion_ms'] / 1000, 2).' s' : '—' }}</dd>
                    <dt class="text-gray-500">Registros</dt>
                    <dd>{{ $tablero['ultima_carga']['estadisticas']['exitosos'] }} exitosos / {{ $tablero['ultima_carga']['estadisticas']['con_error'] }} con error</dd>
                </dl>
            @endif
        </section>

        <section class="rounded-xl border border-gray-200 bg-white shadow-sm" aria-label="Cola de errores">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
                <h2 class="text-sm font-semibold text-gray-700">Cola de errores</h2>
            </div>
            <dl class="grid grid-cols-3 gap-2 px-4 py-4 text-center text-sm">
                <div>
                    <p class="text-2xl font-bold {{ $tablero['errores']['pendientes'] > 0 ? 'text-amber-600' : 'text-green-700' }}">{{ $tablero['errores']['pendientes'] }}</p>
                    <p class="text-xs text-gray-500">pendientes</p>
                </div>
                <div>
                    <p class="text-2xl font-bold {{ $tablero['errores']['criticos'] > 0 ? 'text-red-600' : 'text-green-700' }}">{{ $tablero['errores']['criticos'] }}</p>
                    <p class="text-xs text-gray-500">críticos</p>
                </div>
                <div>
                    <p class="text-2xl font-bold text-green-700">{{ $tablero['errores']['resueltos_7d'] }}</p>
                    <p class="text-xs text-gray-500">resueltos 7d</p>
                </div>
            </dl>
            @if ($tablero['errores']['ultimos']->isNotEmpty())
                <ul class="max-h-48 space-y-1 overflow-y-auto border-t border-gray-100 px-4 py-3 text-xs text-gray-600">
                    @foreach ($tablero['errores']['ultimos'] as $fallo)
                        <li wire:key="fallo-{{ $fallo['id'] }}" class="truncate">
                            <span class="font-semibold {{ $fallo['es_critico'] ? 'text-red-600' : '' }}">[{{ $fallo['categoria'] }}]</span>
                            {{ $fallo['codigo_error'] }} — {{ $fallo['mensaje_error'] }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm"
             aria-label="Agenda de tareas programadas">
        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-700">Tareas programadas y última ejecución</h2>
        </div>
        <table class="min-w-full text-sm">
            <thead class="bg-white text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-2">Tarea</th>
                    <th class="px-4 py-2">Hora programada</th>
                    <th class="px-4 py-2">Última ejecución</th>
                    <th class="px-4 py-2 text-right">Atraso</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($tablero['agenda'] as $tarea)
                    <tr wire:key="agenda-{{ md5($tarea['tarea']) }}">
                        <td class="px-4 py-2 font-medium">{{ $tarea['tarea'] }}</td>
                        <td class="px-4 py-2">{{ $tarea['hora'] }}</td>
                        <td class="px-4 py-2">{{ $tarea['ultima'] ?? 'Nunca' }}</td>
                        <td class="px-4 py-2 text-right {{ ($tarea['dias_atraso'] ?? 99) > 1 ? 'text-amber-600 font-semibold' : 'text-gray-500' }}">
                            {{ $tarea['dias_atraso'] !== null ? $tarea['dias_atraso'].' d' : '—' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</div>
