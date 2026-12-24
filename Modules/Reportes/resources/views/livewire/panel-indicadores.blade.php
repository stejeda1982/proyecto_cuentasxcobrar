<div class="mx-auto max-w-7xl px-6 py-8">
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Indicadores DSO y CEI</h1>
            <p class="mt-1 text-sm text-gray-500">
                Calculados desde los snapshots diarios de cartera (RF-REP-02/03), con comparativo de aging entre fechas (RF-REP-06).
            </p>
        </div>
        <nav class="flex gap-2 text-sm">
            <a href="{{ route('reportes.exportar', ['tipo' => 'indicadores', 'formato' => 'xlsx']) }}"
               class="rounded-lg border border-gray-300 bg-white px-3 py-2 font-medium text-gray-700 hover:bg-gray-100">
                Descargar XLSX
            </a>
            <a href="{{ route('reportes.exportar', ['tipo' => 'indicadores', 'formato' => 'pdf']) }}"
               class="rounded-lg border border-gray-300 bg-white px-3 py-2 font-medium text-gray-700 hover:bg-gray-100">
                Descargar PDF
            </a>
        </nav>
    </header>

    <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <article class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-medium text-gray-500">DSO vigente (días)</h2>
            <p class="mt-2 text-3xl font-bold text-gray-900">{{ number_format($dsoActual, 1) }}</p>
            <p class="mt-1 text-xs text-gray-400">Días promedio de cobranza sobre la ventana móvil de facturación.</p>
        </article>
        <article class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-sm font-medium text-gray-500">CEI vigente (%)</h2>
            <p class="mt-2 text-3xl font-bold text-gray-900">{{ number_format($ceiActual, 2) }}</p>
            <p class="mt-1 text-xs text-gray-400">Cobrado efectivamente sobre el saldo abierto del mes.</p>
        </article>
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm"
                 aria-label="Serie de DSO">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
                <h2 class="text-sm font-semibold text-gray-700">Serie de DSO por snapshot</h2>
            </div>
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Fecha</th>
                        <th class="px-4 py-2 text-right">Saldo total</th>
                        <th class="px-4 py-2 text-right">Facturado</th>
                        <th class="px-4 py-2 text-right">DSO</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($serieDso as $punto)
                        <tr>
                            <td class="px-4 py-2">{{ $punto['fecha'] }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($punto['saldo_total'], 2) }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($punto['facturado_ventana'], 2) }}</td>
                            <td class="px-4 py-2 font-semibold text-right">{{ number_format($punto['dso'], 1) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-4 text-center text-gray-500">
                            Sin snapshots con facturación en la ventana: se acumulan con la carga diaria (T1.11).
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm"
                 aria-label="Serie de CEI">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
                <h2 class="text-sm font-semibold text-gray-700">Serie mensual de CEI</h2>
            </div>
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Mes</th>
                        <th class="px-4 py-2 text-right">Apertura</th>
                        <th class="px-4 py-2 text-right">Cobrado</th>
                        <th class="px-4 py-2 text-right">CEI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($serieCei as $punto)
                        <tr>
                            <td class="px-4 py-2">{{ $punto['mes'] }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($punto['apertura'], 2) }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($punto['cobrado'], 2) }}</td>
                            <td class="px-4 py-2 font-semibold text-right">{{ number_format($punto['cei'], 2) }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-4 text-center text-gray-500">Sin datos de snapshots.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <section class="mt-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm" aria-label="Comparativo de aging">
        <h2 class="mb-4 text-sm font-semibold text-gray-700">Comparativo de aging entre snapshots (RF-REP-06)</h2>
        <form class="flex flex-wrap items-end gap-4 text-sm" wire:submit.prevent>
            <label class="flex flex-col">
                <span class="mb-1 font-medium text-gray-700">Fecha A</span>
                <input type="date" wire:model.live="fechaA" class="rounded-lg border-gray-300 text-sm">
            </label>
            <label class="flex flex-col">
                <span class="mb-1 font-medium text-gray-700">Fecha B</span>
                <input type="date" wire:model.live="fechaB" class="rounded-lg border-gray-300 text-sm">
            </label>
        </form>

        @if ($comparativo !== null && $comparativo->isNotEmpty())
            <table class="mt-4 min-w-full text-sm">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Tramo</th>
                        <th class="px-4 py-2 text-right">Saldo {{ $fechaA }}</th>
                        <th class="px-4 py-2 text-right">Saldo {{ $fechaB }}</th>
                        <th class="px-4 py-2 text-right">Variación</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($comparativo as $fila)
                        <tr>
                            <td class="px-4 py-2">{{ $fila['tramo'] }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($fila['saldo_a'], 2) }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($fila['saldo_b'], 2) }}</td>
                            <td class="px-4 py-2 font-semibold text-right {{ $fila['variacion'] > 0 ? 'text-red-600' : ($fila['variacion'] < 0 ? 'text-green-600' : 'text-gray-400') }}">
                                {{ ($fila['variacion'] > 0 ? '+' : '').number_format($fila['variacion'], 2) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="mt-4 text-sm text-gray-500">Sin snapshots en las fechas seleccionadas.</p>
        @endif
    </section>
</div>
