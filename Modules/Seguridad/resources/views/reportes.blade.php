<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reportes — Sistema de Gestión de Cuentas por Cobrar</title>
    <style>
        :root{
            --primary:#0E3A44;--primary-2:#14637A;--accent:#2E8B96;--accent-soft:#C8DDE2;
            --surface:#F1F5F6;--surface-2:#F7FAFB;--line:#E2E8EA;--ink:#16242A;--muted:#6B7B80;
            --err:#D9534F;--ok:#1E8E5A;
        }
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;
            min-height:100vh;display:flex;align-items:center;justify-content:center;
            background:linear-gradient(135deg,var(--primary) 0%,var(--primary-2) 100%);color:var(--ink)}
            .card{background:#fff;border-radius:10px;box-shadow:0 4px 24px rgba(0,0,0,.25);
                width:100%;max-width:800px;padding:24px;margin:20px 0}
            h1{font-size:24px;color:var(--primary);margin-bottom:8px}
            .sub{font-size:14px;color:var(--muted);margin-bottom:20px}
            .alert{background:#f8f9fa;border:1px solid var(--line);border-radius:8px;padding:16px;margin:16px 0}
            .alert h4{color:var(--primary);margin-top:0;margin-bottom:12px}
            .alert p{color:var(--muted);font-size:14px;margin-bottom:0}
            .menu-item{padding:12px 16px;border:1px solid var(--line);border-radius:6px;margin:8px 0;cursor:pointer;transition:background .2s}
            .menu-item:hover{background:#e9ecef}
            .note{background:#e9ecef;border:1px solid var(--line);border-radius:8px;padding:12px;margin:20px 0;font-size:13px;color:#6c757d}
        </style>
</head>
<body>
    <div class="card">
        <h1>📊 Módulo de Reportes</h1>
        <p class="sub">Sistema de Gestión de Cuentas por Cobrar</p>
        
        <div class="alert alert-info">
            <h4>📈 Reportes Disponibles</h4>
            <p>Seleccione un reporte de la lista siguiente.</p>
            <div class="menu-item" onclick="alert('Reporte de cartera por vencimiento')">Reporte de cartera por vencimiento</div>
            <div class="menu-item" onclick="alert('Reporte de envejecimiento de cartera')">Reporte de envejecimiento de cartera</div>
            <div class="menu-item" onclick="alert('Reporte de cobranzas por cliente')">Reporte de cobranzas por cliente</div>
            <div class="menu-item" onclick="alert('Reporte de promesas de pago')">Reporte de promesas de pago</div>
        </div>

        <div class="note">
            <strong>Hito M0.</strong> Autenticación, autorización y auditoría operativa confirmadas. Los reportes detallados se habilitarán en la Fase 2.
        </div>
    </div>
</body>
</html>