<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cartera — Sistema de Gestión de Cuentas por Cobrar</title>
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
            .kpi-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin:20px 0}
            .kpi{background:#f8f9fa;border:1px solid var(--line);border-radius:8px;padding:16px}
            .kpi .lbl{font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;margin-bottom:6px}
            .kpi .val{font-size:24px;font-weight:700;color:var(--primary)}
            .note{background:#e9ecef;border:1px solid var(--line);border-radius:8px;padding:12px;margin:16px 0;font-size:13px;color:#6c757d}
        </style>
</head>
<body>
    <div class="card">
        <h1>📋 Módulo de Cartera</h1>
        <p class="sub">Sistema de Gestión de Cuentas por Cobrar</p>
        
        <div class="alert alert-info">
            <h4>📊 Panel de Cartera</h4>
            <p>Estadísticas y listado de cartera por cobrar.</p>
            <div class="row">
                <div class="col-md-4">
                    <div class="card text-white bg-primary mb-3">
                        <div class="card-header">Total Cartera</div>
                        <div class="card-body">
                            <h5 class="card-title">—</h5>
                            <p class="card-text">Cálculos en Fase 2</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-white bg-success mb-3">
                        <div class="card-header">Vencida (+30)</div>
                        <div class="card-body">
                            <h5 class="card-title">—</h5>
                            <p class="card-text">Cálculos en Fase 2</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-white bg-info mb-3">
                        <div class="card-header">DSO Promedio</div>
                        <div class="card-body">
                            <h5 class="card-title">—</h5>
                            <p class="card-text">Cálculos en Fase 2</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="note">
            <strong>Información.</strong> Los indicadores completos se calcularán en la Fase 2 cuando la carga del ERP esté operativa.
        </div>
    </div>
</body>
</html>