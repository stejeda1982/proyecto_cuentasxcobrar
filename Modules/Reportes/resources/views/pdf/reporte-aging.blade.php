<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de aging consolidado</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #1a2b40; }
        h1 { font-size: 15pt; margin: 0 0 2px 0; }
        .subtitulo { color: #5a6b7d; font-size: 9pt; margin: 0 0 14px 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th { background: #0b1c2c; color: #ffffff; padding: 5px 6px; text-align: left; font-size: 8pt; }
        th.num, td.num { text-align: right; }
        td { border-bottom: 1px solid #d8dde3; padding: 4px 6px; }
        tr.total td { font-weight: bold; background: #eef2f5; border-top: 2px solid #0b1c2c; }
        .nivel { background: #e8f0f8; padding: 1px 4px; border-radius: 2px; font-weight: bold; }
        .pie { color: #8a94a0; font-size: 7.5pt; margin-top: 18px; }
    </style>
</head>
<body>
    <h1>Aging consolidado por cliente y nivel</h1>
    <p class="subtitulo">Generado el {{ now()->format('d/m/Y H:i') }} · Fase 5, RF-REP-01 · Sistema de Cuentas por Cobrar</p>

    <table>
        <thead>
            <tr>
                <th>Cliente</th>
                <th>Nivel</th>
                <th class="num">Facturas</th>
                @foreach ($aging['buckets'] as $bucket)
                    <th class="num">{{ $bucket }}</th>
                @endforeach
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($aging['filas'] as $fila)
                <tr>
                    <td>{{ $fila['nombre'] }}</td>
                    <td><span class="nivel">{{ $fila['nivel'] }}</span></td>
                    <td class="num">{{ $fila['facturas'] }}</td>
                    @foreach ($aging['buckets'] as $bucket)
                        <td class="num">{{ number_format($fila['saldos'][$bucket], 2) }}</td>
                    @endforeach
                    <td class="num">{{ number_format($fila['total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 3 + count($aging['buckets']) + 1 }}">Sin cartera gestionable para los filtros aplicados.</td></tr>
            @endforelse
            @if ($aging['filas']->isNotEmpty())
                <tr class="total">
                    <td>TOTAL</td>
                    <td></td>
                    <td class="num">{{ $aging['totales']['facturas'] }}</td>
                    @foreach ($aging['buckets'] as $bucket)
                        <td class="num">{{ number_format($aging['totales'][$bucket], 2) }}</td>
                    @endforeach
                    <td class="num">{{ number_format($aging['totales']['total'], 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <h2 style="font-size: 11pt; margin: 6px 0 8px 0;">Consolidado por nivel de cobranza</h2>
    <table>
        <thead>
            <tr>
                <th>Nivel</th>
                <th class="num">Clientes</th>
                <th class="num">Facturas</th>
                <th class="num">Saldo total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($aging['por_nivel'] as $fila)
                <tr>
                    <td><span class="nivel">{{ $fila['nivel'] }}</span></td>
                    <td class="num">{{ $fila['clientes'] }}</td>
                    <td class="num">{{ $fila['facturas'] }}</td>
                    <td class="num">{{ number_format($fila['total'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="pie">
        Buckets según los umbrales vigentes en configuración (cartera.aging.*). Los montos están en la moneda de
        la cartera cargada desde el ERP. Documento generado automáticamente; los datos reflejan la última carga
        y el último recálculo de aging ejecutados.
    </p>
</body>
</html>
