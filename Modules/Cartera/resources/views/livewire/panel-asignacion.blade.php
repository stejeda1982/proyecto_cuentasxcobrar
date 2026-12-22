{{-- Panel de asignación de cartera (Fase 4, T4.1-T4.4, RF-ASI-01..04): carga de
     trabajo por especialista, asignación/reasignación manual con historial y
     distribución masiva según la regla configurada. --}}
<div class="mx-auto max-w-7xl px-6 py-8">

    <header class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">Asignación de cartera</h1>
        <p class="mt-1 text-sm text-gray-500">
            Distribución de clientes entre especialistas con historial trazable; carga de trabajo visible por especialista (RF-ASI-04).
        </p>
    </header>

    @if ($mensaje)
        <div wire:key="mensaje-{{ md5($mensaje) }}" class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800" role="status">
            {{ $mensaje }}
        </div>
    @endif

    {{-- T4.4: carga de trabajo por especialista (criterio de la fase) --}}
    <section class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-label="Carga de trabajo por especialista">
        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-700">Carga de trabajo por especialista</h2>
        </div>
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-100 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                <tr>
                    <th scope="col" class="px-4 py-3">Especialista</th>
                    <th scope="col" class="px-4 py-3">Clientes asignados</th>
                    <th scope="col" class="px-4 py-3">Facturas gestionables</th>
                    <th scope="col" class="px-4 py-3 text-right">Saldo pendiente</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($carga as $fila)
                    <tr wire:key="carga-{{ $fila['usuario']->id }}" class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $fila['usuario']->nombre }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $fila['clientes'] }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $fila['facturas'] }}</td>
                        <td class="px-4 py-3 text-right font-medium text-gray-900">${{ number_format($fila['saldo'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-10 text-center text-gray-400">
                            Sin especialistas activos.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- T4.1/T4.2: asignación y reasignación manual con historial --}}
    <section class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm" aria-label="Asignación y reasignación manual">
        <h2 class="mb-1 text-sm font-semibold text-gray-700">Asignación y reasignación manual</h2>
        <p class="mb-3 text-xs text-gray-500">
            Si el cliente ya tiene especialista, el cambio queda como reasignación: la anterior se cierra y el historial registra anterior, nuevo, usuario y fecha (RF-ASI-02).
        </p>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
            <div>
                <label for="clienteId" class="mb-1 block text-xs font-semibold text-gray-600">Cliente</label>
                <select id="clienteId" wire:model="clienteId"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                    <option value="0">Seleccione un cliente…</option>
                    @foreach ($clientes as $clienteOpcion)
                        @php($actual = $asignacionesActivas->firstWhere('cliente_id', $clienteOpcion->id))
                        <option value="{{ $clienteOpcion->id }}">
                            {{ $clienteOpcion->nombre }} — {{ $actual !== null ? 'actual: '.($actual->usuario?->nombre ?? '?') : 'sin asignar' }}
                        </option>
                    @endforeach
                </select>
                @error('clienteId')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="especialistaId" class="mb-1 block text-xs font-semibold text-gray-600">Especialista</label>
                <select id="especialistaId" wire:model="especialistaId"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                    <option value="0">Seleccione un especialista…</option>
                    @foreach ($especialistas as $especialistaOpcion)
                        <option value="{{ $especialistaOpcion->id }}">{{ $especialistaOpcion->nombre }}</option>
                    @endforeach
                </select>
                @error('especialistaId')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="motivo" class="mb-1 block text-xs font-semibold text-gray-600">Motivo</label>
                <select id="motivo" wire:model="motivo"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                    <option value="nuevo_cliente">Nuevo cliente</option>
                    <option value="rebalanceo">Rebalanceo de carga</option>
                    <option value="rendimiento_bajo">Rendimiento bajo</option>
                    <option value="solicitud_ejecutivo">Solicitud del ejecutivo</option>
                </select>
            </div>

            <div class="flex items-end">
                <button type="button" wire:click="guardarAsignacion" wire:loading.attr="disabled"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                        title="Asigna o reasigna el cliente al especialista seleccionado">
                    Guardar asignación
                </button>
            </div>
        </div>
    </section>

    {{-- T4.3: distribución masiva por regla configurada --}}
    <section class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm" aria-label="Distribución masiva">
        <h2 class="mb-1 text-sm font-semibold text-gray-700">Distribución masiva</h2>
        <p class="mb-3 text-xs text-gray-500">
            Hay <strong>{{ $sinAsignar->count() }}</strong> clientes sin asignación.
            Regla configurada (cartera.asignacion.reparto): <strong>{{ $regla }}</strong>.
        </p>

        <div class="flex flex-wrap items-end gap-3">
            <div class="w-full md:w-72">
                <label for="reglaSeleccion" class="mb-1 block text-xs font-semibold text-gray-600">Regla de esta distribución</label>
                <select id="reglaSeleccion" wire:model="reglaSeleccion"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                    <option value="">Usar la configurada ({{ $regla }})</option>
                    <option value="saldo">Equilibrar por saldo</option>
                    <option value="cuentas">Equilibrar por número de cuentas</option>
                </select>
                @error('reglaSeleccion')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <button type="button" wire:click="distribuir" wire:loading.attr="disabled"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-50"
                        title="Reparte los clientes sin asignar según la regla (RF-ASI-03/06)">
                    Distribuir clientes sin asignar
                </button>
            </div>
        </div>
    </section>

    {{-- T4.2: historial de cambios de asignación --}}
    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-label="Historial de cambios de asignación">
        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-700">Historial de cambios</h2>
        </div>
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-100 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                <tr>
                    <th scope="col" class="px-4 py-3">Fecha</th>
                    <th scope="col" class="px-4 py-3">Cliente</th>
                    <th scope="col" class="px-4 py-3">Tipo</th>
                    <th scope="col" class="px-4 py-3">Anterior</th>
                    <th scope="col" class="px-4 py-3">Nuevo</th>
                    <th scope="col" class="px-4 py-3">Ejecutó</th>
                    <th scope="col" class="px-4 py-3">Motivo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($historial as $cambio)
                    <tr wire:key="cambio-{{ $cambio->id }}" class="hover:bg-gray-50">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ $cambio->fecha->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $cambio->cliente?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $cambio->tipo === 'reasignacion' ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700' }}">
                                {{ $cambio->tipo }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $cambio->usuarioAnterior?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $cambio->usuarioNuevo?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $cambio->usuarioAccion?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $cambio->motivo }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-gray-400">
                            Sin cambios de asignación registrados.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

</div>
