<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de indicadores DSO y CEI</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #1a2b40; }
        h1 { font-size: 15pt; margin: 0 0 2px 0; }
        h2 { font-size: 11pt; margin: 18px 0 8px 0; }
        .subtitulo { color: #5a6b7d; font-size: 9pt; margin: 0 0 14px 0; }
        .tarjetas { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin-bottom: 10px; }
        .tarjeta { background: #eef2f5; border: 1px solid #d8dde3; border-radius: 4px; padding: 10px 12px; }
        .tarjeta .valor { font-size: 16pt; font-weight: bold; }
        .tarjeta .etiqueta { color: #5a6b7d; font-size: 8pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0b1c2c; color: #ffffff; padding: 5px 6px; text-align: left; font-size: 8pt; }
        th.num, td.num { text-align: right; }
        td { border-bottom: 1px solid #d8dde3; padding: 4px 6px; }
        .pie { color: #8a94a0; font-size: 7.5pt; margin-top: 18px; }
    </style>
</head>
<body>
    <h1>Indicadores DSO y CEI</h1>
    <p class="subtitulo">Generado el {{ now()->format('d/m/Y H:i') }} · Fase 5, RF-REP-02/03 · Calculados desde los snapshots diarios (T1.11)</p>

    <table class="tarjetas">
        <tr>
            <td class="tarjeta">
                <div class="etiqueta">DSO vigente (días)</div>
                <div class="valor">{{ number_format($dsoActual, 1) }}</div>
            </td>
            <td class="tarjeta">
                <div class="etiqueta">CEI vigente (%)</div>
                <div class="valor">{{ number_format($ceiActual, 2) }}</div>
            </td>
        </tr>
    </table>

    <h2>Serie de DSO por snapshot — ventana móvil de {{ $ventana }} días de facturación</h2>
    <table>
        <thead>
            <tr>
                <th>Fecha snapshot</th>
                <th class="num">Saldo total</th>
                <th class="num">Facturado en la ventana</th>
                <th class="num">DSO (días)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($serieDso as $punto)
                <tr>
                    <td>{{ $punto['fecha'] }}</td>
                    <td class="num">{{ number_format($punto['saldo_total'], 2) }}</td>
                    <td class="num">{{ number_format($punto['facturado_ventana'], 2) }}</td>
                    <td class="num">{{ number_format($punto['dso'], 1) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Sin snapshots con facturación en la ventana: la serie se acumula con la carga diaria.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Serie mensual de CEI</h2>
    <table>
        <thead>
            <tr>
                <th>Mes</th>
                <th class="num">Saldo de apertura</th>
                <th class="num">Cobrado en el mes</th>
                <th class="num">CEI (%)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($serieCei as $punto)
                <tr>
                    <td>{{ $punto['mes'] }}</td>
                    <td class="num">{{ number_format($punto['apertura'], 2) }}</td>
                    <td class="num">{{ number_format($punto['cobrado'], 2) }}</td>
                    <td class="num">{{ number_format($punto['cei'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Sin datos de snapshots.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="pie">
        DSO = saldo_total(f) × V / facturado_V(f). CEI(m) = 100 × cobrado(m) / (apertura(m) + cobrado(m)).
        La apertura toma el snapshot más reciente anterior al inicio del periodo; el cobrado proviene de las
        Cobranzas registradas (tipo «cobranza»). Documento generado automáticamente.
    </p>
</body>
</html>
