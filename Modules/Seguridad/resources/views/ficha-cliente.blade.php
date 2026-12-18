<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ficha de Cliente — Sistema de Gestión de Cuentas por Cobrar</title>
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
                width:100%;max-width:900px;padding:32px;margin:20px 0}
            h1{font-size:28px;color:var(--primary);margin-bottom:16px}
            .sub{font-size:14px;color:var(--muted);margin-bottom:24px}
            .alert{background:#f8f9fa;border:1px solid var(--line);border-radius:8px;padding:20px;margin:20px 0}
            .alert h4{color:var(--primary);margin-top:0;margin-bottom:16px}
            .alert p{color:var(--muted);font-size:14px;margin-bottom:0}
            .row{gap:16px}
            .col{flex:1}
            .note{background:#e9ecef;border:1px solid var(--line);border-radius:8px;padding:16px;margin:20px 0;font-size:14px;color:#6c757d}
            table{width:100%;border-collapse-collapse:separate;border-spacing:0 8px}
            th{padding:8px 12px;color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.08em}
            td{padding:8px 12px;border-top:1px solid var(--line)}
            .footer{margin-top:30px;padding-top:20px;border-top:1px solid var(--line);color:var(--muted);font-size:12px}
        </style>
</head>
<body>
    <div class="card">
        <h1>👤 Ficha de Cliente</h1>
        <p class="sub">Sistema de Gestión de Cuentas por Cobrar</p>
        
        <div class="alert alert-info">
            <h4>📋 Información del Cliente</h4>
            <p>Seleccione un cliente de la cartera para ver sus datos completos.</p>
            <p>Esta pantalla se completará en las fases posteriores con la integración del ERP.</p>
        </div>

        <div class="note">
            <strong>Hito M0.</strong> Autenticación, autorización y auditoría operativa confirmadas. Las pantallas de negocio se habilitarán en fases 1-5.
        </div>

        <div class="footer">
            <strong>Sistema de Gestión de Cuentas por Cobrar</strong> · v1.0 · Acceso restringido a personal autorizado
        </div>
    </div>
</body>
</html>