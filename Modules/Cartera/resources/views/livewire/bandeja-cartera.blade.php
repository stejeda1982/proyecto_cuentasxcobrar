{{-- Bandeja priorizada de gestión (T2.3, RF-CAR-03): filtros en vivo por
nivel, bucket y búsqueda; orden y paginación configurados (RF-CAR-08);
botón de exportación CSV con los filtros vigentes (T2.7, RF-CAR-07). --}}
<div class="mx-auto max-w-7xl px-6 py-8">

    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Bandeja de cartera</h1>
            <p class="mt-1 text-sm text-gray-500">
                Facturas gestionables (vigente y vencida) priorizadas por nivel de cobranza, antigüedad y saldo.
            </p>
        </div>

        <a href="{{ route('cartera.exportar', ['nivel' => $nivel, 'bucket' => $bucket, 'buscar' => $buscar]) }}"
           class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
           title="Descarga la cartera filtrada en CSV (RF-CAR-07)">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            Exportar CSV
        </a>
    </header>

    <section class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3" aria-label="Filtros de la bandeja">
        <div>
            <label for="buscar" class="mb-1 block text-xs font-semibold text-gray-600">Buscar</label>
            <input id="buscar" type="search" wire:model.live.debounce.300ms="buscar"
                   placeholder="Folio o nombre del cliente"
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
        </div>

        <div>
            <label for="nivel" class="mb-1 block text-xs font-semibold text-gray-600">Nivel de cobranza</label>
            <select id="nivel" wire:model.live="nivel"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                <option value="">Todos los niveles</option>
                @foreach ($niveles as $nivelOpcion)
                    <option value="{{ $nivelOpcion }}">{{ $nivelOpcion }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bucket" class="mb-1 block text-xs font-semibold text-gray-600">Bucket de aging</label>
            <select id="bucket" wire:model.live="bucket"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                <option value="">Todos los buckets</option>
                @foreach ($buckets as $bucketOpcion)
                    <option value="{{ $bucketOpcion }}">{{ $bucketOpcion }} días</option>
                @endforeach
            </select>
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-label="Facturas en la bandeja">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-100 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                <tr>
                    <th scope="col" class="px-4 py-3">Folio</th>
                    <th scope="col" class="px-4 py-3">Cliente</th>
                    <th scope="col" class="px-4 py-3">Servicio</th>
                    <th scope="col" class="px-4 py-3">Vencimiento</th>
                    <th scope="col" class="px-4 py-3">Días</th>
                    <th scope="col" class="px-4 py-3">Bucket</th>
                    <th scope="col" class="px-4 py-3">Nivel</th>
                    <th scope="col" class="px-4 py-3">Estado</th>
                    <th scope="col" class="px-4 py-3 text-right">Saldo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($facturas as $factura)
                    <tr wire:key="factura-{{ $factura->id }}" class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">
                            <a href="{{ route('cartera.ficha', $factura->cliente) }}" class="hover:underline">
                                {{ $factura->folio }}
                            </a>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $factura->cliente->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $factura->servicio ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $factura->fecha_vencimiento->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 {{ $factura->dias_vencidos > 0 ? 'text-red-600' : 'text-gray-500' }}">
                            {{ abs($factura->dias_vencidos) }}{{ $factura->dias_vencidos > 0 ? ' vencidos' : ' por vencer' }}
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $factura->bucket_aging }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold
                                {{ $factura->dias_vencidos > 90 ? 'bg-red-100 text-red-700' : ($factura->dias_vencidos > 30 ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700') }}">
                                {{ $factura->nivel_cobranza }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $factura->estado }}</td>
                        <td class="px-4 py-3 text-right font-medium text-gray-900">
                            ${{ number_format((float) $factura->saldo_pendiente, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-10 text-center text-gray-400">
                            Sin facturas que gestionar con los filtros aplicados.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="border-t border-gray-200 bg-white px-4 py-3">
            {{ $facturas->links() }}
        </div>
    </section>

</div>
