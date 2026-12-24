# CAP v1 — Guía de Usuarios y Capacitación (Fase 5, T5.8)

**Destinatarios:** especialistas de cobranza, supervisores, administración de cartera, analistas de conciliación, administración técnica y auditoría. **Uso:** material base de la capacitación previa al go-live (T5.8) y referencia operativa permanente.

## 1. Cómo entra cada rol

| Rol | Pantallas principales |
|---|---|
| Especialista | Bandeja de cartera (`/cartera/bandeja`) — **solo sus cuentas asignadas** |
| Supervisor | Bandeja consolidada, ficha, conciliaciones, panel de asignación (`/cartera/asignacion`), Reportes (aging, indicadores, tablero) |
| Administración de cartera | Igual que el supervisor + umbrales/catálogos en configuración |
| Analista de conciliación | Conciliaciones y hallazgos (apertura y revisión; cierre solo supervisor) |
| Administración técnica | Tablero de operación (`/reportes/tablero`), bitácora de cargas, cola de errores, Horizon (`/horizon`) |
| Auditor | Consulta de todo lo anterior (sin acciones de negocio) |

## 2. Especialista — bandeja de cartera

1. La bandeja muestra **solo facturas gestionables** (vigentes o vencidas) de sus clientes, ordenadas por urgencia (nivel, días, saldo).
2. Filtros en vivo por **nivel N0-N4**, **bucket de aging** (0-30, 31-60, …) y búsqueda por folio o cliente.
3. En la **ficha de cliente** verá el saldo coherente con el ERP, el aging por factura y el desglose por servicio; desde ahí registra acciones de cobranza y promesas.
4. La **exportación CSV** descarga exactamente la cartera que está viendo con sus filtros.
5. Regla de oro: **una acción por llamada con resultado**; la línea de tiempo del cliente guarda todo con su usuario y fecha.

## 3. Supervisor — gestión y aprobación

1. **Conciliaciones**: abrir con hallazgo; el cierre exige hallazgo documentado y queda **protegido por política** — solo usted cierra.
2. **Promesas de pago**: seguimiento con alertas de vencimiento; incumplidas se marcan una vez al día (idempotente), y puede renegociarlas sin perder la historia.
3. **Asignación**: panel manual (asignar/reasignar con motivo) o distribución masiva por la regla configurada (saldo o número de cuentas); verá la carga de trabajo de cada especialista.
4. **Reportes (Fase 5)**:
   - `/reportes/aging` — aging consolidado por cliente y nivel con exportación **XLSX/PDF**.
   - `/reportes/indicadores` — **DSO** (días promedio de cobranza) y **CEI** (efectividad de cobranza %) desde los snapshots diarios, con serie histórica y comparativo de aging entre fechas.
   - `/reportes/tablero` — estado del pipeline: última carga, errores, alertas.

## 4. Administración de cartera — parámetros que puede afinar

Viven en `seguridad.configuracion` (y se afina **sin desplegar código**):

- `cartera.aging.*` — fronteras de los tramos de aging y niveles N1-N4.
- `cartera.estados.*` — antigüedad mínima para castigar.
- `cartera.bandeja.*` — orden de priorización y tamaño de página.
- `cartera.asignacion.*` — regla de reparto (saldo o número de cuentas).
- Cambios visibles en la siguiente corrida de aging (02:00) o al recalcular (`cartera:recalcular-aging`).

## 5. Administración técnica — operación

- **Cargas**: nocturna automática 01:00; consulta dirigida y reproceso por rango vía API (rangos ≤ 31 días).
- **Cola de errores**: cada fallo llega con causa detallada; se resuelve tras un reproceso exitoso y se reabre si vuelve a fallar.
- **Alertas por correo**: la carga con errores notifica automáticamente a adm_tecnico (T1.8).
- **Horizon** (`/horizon`, si se opera con Redis): tablero de colas solo para su rol.

## 6. Sugerencia de plan de capacitación (2 sesiones + acompañamiento)

| Sesión | Contenido | Duración |
|---|---|---|
| 1 · Especialistas y supervisor | Bandeja, ficha, acciones, promesas, exportación | 2 h + práctica guiada |
| 2 · Supervisor y administración | Asignación, conciliaciones, indicadores, umbrales | 2 h + práctica guiada |
| Hiper-cuidado (2 semanas) | Acompañamiento diario por el equipo técnico, recolección de incidencias y ajustes de configuración | 30 min/día |

**Criterio de éxito (§9.6):** los usuarios capacitados operan el sistema en producción durante el hiper-cuidado sin incidencias críticas.
