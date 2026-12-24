<div class="mx-auto max-w-7xl px-6 py-8">
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Aging consolidado</h1>
            <p class="mt-1 text-sm text-gray-500">
                Saldo de la cartera gestionable por cliente, bucket de aging y nivel de cobranza (RF-REP-01).
            </p>
        </div>
        <nav class="flex gap-2 text-sm">
            <a href="{{ route('reportes.exportar', ['tipo' => 'aging', 'formato' => 'xlsx']) }}"
               class="rounded-lg border border-gray-300 bg-white px-3 py-2 font-medium text-gray-700 hover:bg-gray-100">
                Descargar XLSX
            </a>
            <a href="{{ route('reportes.exportar', ['tipo' => 'aging', 'formato' => 'pdf']) }}"
               class="rounded-lg border border-gray-300 bg-white px-3 py-2 font-medium text-gray-700 hover:bg-gray-100">
                Descargar PDF
            </a>
        </nav>
    </header>

    <section class="mb-6 flex flex-wrap items-end gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
        <label class="flex flex-col text-sm">
            <span class="mb-1 font-medium text-gray-700">Nivel de cobranza</span>
            <select wire:model.live="nivel" class="rounded-lg border-gray-300 text-sm">
                <option value="">Todos</option>
                @foreach ($niveles as $nivel)
                    <option value="{{ $nivel }}">{{ $nivel }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col text-sm">
            <span class="mb-1 font-medium text-gray-700">Buscar cliente</span>
            <input type="search" wire:model.live.debounce.400ms="buscar" placeholder="Nombre del cliente"
                   class="rounded-lg border-gray-300 text-sm">
        </label>
    </section>

    <section class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm"
             aria-label="Consolidado por nivel">
        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-700">Consolidado por nivel de cobranza</h2>
        </div>
        <table class="min-w-full text-sm">
            <thead class="bg-white text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-2">Nivel</th>
                    <th class="px-4 py-2">Clientes</th>
                    <th class="px-4 py-2">Facturas</th>
                    <th class="px-4 py-2 text-right">Saldo total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($aging['por_nivel'] as $fila)
                    <tr>
                        <td class="px-4 py-2 font-semibold">{{ $fila['nivel'] }}</td>
                        <td class="px-4 py-2">{{ $fila['clientes'] }}</td>
                        <td class="px-4 py-2">{{ $fila['facturas'] }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($fila['total'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-4 text-center text-gray-500">Sin cartera gestionable.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm"
             aria-label="Aging por cliente">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-2">Cliente</th>
                    <th class="px-4 py-2">Nivel</th>
                    <th class="px-4 py-2">Facturas</th>
                    @foreach ($aging['buckets'] as $bucket)
                        <th class="px-4 py-2 text-right">{{ $bucket }}</th>
                    @endforeach
                    <th class="px-4 py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($aging['filas'] as $fila)
                    <tr>
                        <td class="px-4 py-2">{{ $fila['nombre'] }}</td>
                        <td class="px-4 py-2"><span class="rounded bg-blue-50 px-1.5 py-0.5 text-xs font-semibold text-blue-700">{{ $fila['nivel'] }}</span></td>
                        <td class="px-4 py-2">{{ $fila['facturas'] }}</td>
                        @foreach ($aging['buckets'] as $bucket)
                            <td class="px-4 py-2 text-right {{ $fila['saldos'][$bucket] > 0 ? 'text-gray-900' : 'text-gray-300' }}">
                                {{ number_format($fila['saldos'][$bucket], 2) }}
                            </td>
                        @endforeach
                        <td class="px-4 py-2 font-semibold text-right">{{ number_format($fila['total'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 3 + count($aging['buckets']) + 1 }}" class="px-4 py-4 text-center text-gray-500">
                        Sin resultados para los filtros aplicados.
                    </td></tr>
                @endforelse
            </tbody>
            @if ($aging['filas']->isNotEmpty())
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-4 py-2">TOTAL</td>
                        <td></td>
                        <td class="px-4 py-2">{{ $aging['totales']['facturas'] }}</td>
                        @foreach ($aging['buckets'] as $bucket)
                            <td class="px-4 py-2 text-right">{{ number_format($aging['totales'][$bucket], 2) }}</td>
                        @endforeach
                        <td class="px-4 py-2 text-right">{{ number_format($aging['totales']['total'], 2) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </section>
</div>
