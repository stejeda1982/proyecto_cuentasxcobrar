{{-- Ficha de cliente (T2.4, RF-CAR-04): datos del cliente, aging por
bucket, desglose a nivel de servicio y detalle de facturas (criterio 6.6.4);
alertas visibles de promesas vencidas sin cumplir (T3.4, RF-COB-05). --}}
<div class="mx-auto max-w-7xl px-6 py-8">

    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $cliente->nombre ?? 'Cliente' }}</h1>
            <p class="mt-1 text-sm text-gray-500">
                RFC {{ $cliente->rfc ?? '—' }}
                @if ($cliente->correo_electronico)
                    · {{ $cliente->correo_electronico }}
                @endif
                @if ($cliente->telefono)
                    · Tel. {{ $cliente->telefono }}
                @endif
            </p>
        </div>

        <div class="grid grid-cols-3 gap-3 text-center">
            <div class="rounded-xl border border-gray-200 bg-white px-6 py-3 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Saldo total</p>
                <p class="mt-1 text-lg font-bold text-gray-900">${{ number_format($saldoTotal, 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white px-6 py-3 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Nivel de cobranza</p>
                <p class="mt-1 text-lg font-bold text-gray-900">{{ $nivelCliente }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white px-6 py-3 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Límite de crédito</p>
                <p class="mt-1 text-lg font-bold text-gray-900">${{ number_format((float) $cliente->limite_credito, 2) }}</p>
            </div>
        </div>
    </header>

    @if ($alertasPromesas->isNotEmpty())
        <section class="mb-6 rounded-xl border border-red-300 bg-red-50 p-4 shadow-sm" aria-label="Alertas de promesas de pago vencidas">
            <h2 class="mb-2 flex items-center gap-2 text-sm font-semibold text-red-700">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                </svg>
                Alerta: promesas de pago vencidas sin cumplimiento
            </h2>
            <ul class="list-inside list-disc text-sm text-red-700">
                @foreach ($alertasPromesas as $alerta)
                    <li wire:key="alerta-{{ $alerta['promesa_id'] }}">
                        Promesa {{ $alerta['estado'] === 'incumplida' ? 'incumplida' : 'vencida' }} por
                        <strong>${{ number_format($alerta['monto'], 2) }} MXN</strong> —
                        hace {{ $alerta['dias_vencidos'] }} día(s) del límite acordado.
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2" aria-label="Resumen por bucket y servicio">

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-200 bg-gray-100 px-4 py-3 text-sm font-semibold text-gray-700">
                Aging por bucket
            </h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th scope="col" class="px-4 py-2">Bucket</th>
                        <th scope="col" class="px-4 py-2 text-right">Facturas</th>
                        <th scope="col" class="px-4 py-2 text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($resumenAging as $bucket => $totales)
                        <tr>
                            <td class="px-4 py-2 text-gray-700">{{ $bucket }} días</td>
                            <td class="px-4 py-2 text-right text-gray-700">{{ $totales['facturas'] }}</td>
                            <td class="px-4 py-2 text-right text-gray-900">${{ number_format($totales['saldo'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-200 bg-gray-100 px-4 py-3 text-sm font-semibold text-gray-700">
                Desglose por servicio
            </h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th scope="col" class="px-4 py-2">Servicio</th>
                        <th scope="col" class="px-4 py-2 text-right">Facturas</th>
                        <th scope="col" class="px-4 py-2 text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($porServicio as $servicio => $totales)
                        <tr>
                            <td class="px-4 py-2 text-gray-700">{{ $servicio }}</td>
                            <td class="px-4 py-2 text-right text-gray-700">{{ $totales['facturas'] }}</td>
                            <td class="px-4 py-2 text-right text-gray-900">${{ number_format($totales['saldo'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-4 py-6 text-center text-gray-400">Sin facturas registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </section>

    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-label="Facturas del cliente">
        <h2 class="border-b border-gray-200 bg-gray-100 px-4 py-3 text-sm font-semibold text-gray-700">
            Facturas
        </h2>
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th scope="col" class="px-4 py-3">Folio</th>
                    <th scope="col" class="px-4 py-3">Servicio</th>
                    <th scope="col" class="px-4 py-3">Emisión</th>
                    <th scope="col" class="px-4 py-3">Vencimiento</th>
                    <th scope="col" class="px-4 py-3">Días</th>
                    <th scope="col" class="px-4 py-3">Bucket</th>
                    <th scope="col" class="px-4 py-3">Nivel</th>
                    <th scope="col" class="px-4 py-3">Estado</th>
                    <th scope="col" class="px-4 py-3 text-right">Saldo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($facturasOrdenadas as $factura)
                    <tr wire:key="ficha-factura-{{ $factura->id }}" class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $factura->folio }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $factura->servicio ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $factura->fecha_emision->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $factura->fecha_vencimiento->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 {{ $factura->diasVencidosCalculados() > 0 ? 'text-red-600' : 'text-gray-500' }}">
                            {{ abs($factura->diasVencidosCalculados()) }}{{ $factura->diasVencidosCalculados() > 0 ? ' vencidos' : ' por vencer' }}
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $factura->bucketAging() }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold
                                {{ $factura->nivelCorrespondiente() === 'N4' ? 'bg-red-100 text-red-700' : ($factura->nivelCorrespondiente() === 'N0' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700') }}">
                                {{ $factura->nivelCorrespondiente() }}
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
                            El cliente no tiene facturas registradas en el ERP.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

</div>
