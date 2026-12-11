<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asignación — Sistema de Gestión de Cuentas por Cobrar</title>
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
            .list-unstyled{padding-left:0;margin-bottom:0}
            .note{background:#e9ecef;border:1px solid var(--line);border-radius:8px;padding:12px;margin:16px 0;font-size:13px;color:#6c757d}
        </style>
</head>
<body>
    <div class="card">
        <h1>🎯 Módulo de Asignación</h1>
        <p class="sub">Sistema de Gestión de Cuentas por Cobrar</p>
        
        <div class="alert alert-info">
            <h4>📋 Asignaciones</h4>
            <p>Gestión de asignaciones de usuarios y recursos.</p>
            <ul class="list-unstyled">
                <li>👥 Asignación de cobradores</li>
                <li>📊 Distribución de carga de trabajo</li>
                <li>📈 Seguimiento de compromisos</li>
            </ul>
        </div>

        <div class="note">
            <strong>Hito M0.</strong> Autenticación, autorización y auditoría operativa confirmadas. La gestión completa de asignaciones se habilitará en fases posteriores.
        </div>
    </div>
</body>
</html>