# RUN v1 — Runbook de Operación (Fase 5, T5.8)

**Sistema de Gestión de Cuentas por Cobrar** · Monolito modular Laravel (módulos Seguridad, Integración, Cartera, Reportes) · Stack: Nginx 1.27 + PHP-FPM 8.4 + PostgreSQL 16 + Redis 7 + respaldos diarios.

## 1. Topología y servicios

`docker compose up -d --build` levanta **7 servicios**:

| Servicio | Función | Notas |
|---|---|---|
| `app` | PHP-FPM con la aplicación | salud vía `/up` |
| `nginx` | Proxy HTTP :8080→9000 | **TLS pendiente al aprovisionar certificado** |
| `db` | PostgreSQL 16 (esquemas `public`, `seguridad`) | volumen `datos_pg` |
| `redis` | Sesiones/cache en staging | AOF activado |
| `scheduler` | `schedule:run` cada minuto (T5.7) | carga 01:00 · snapshot 01:45 · aging 02:00 |
| `worker` | `queue:work database` (auditoría, alertas) (T5.7) | con `QUEUE_CONNECTION=redis` usar `php artisan horizon` (tablero: `/horizon`, solo adm_tecnico) |
| `backups` | `pg_dump` diario 03:30 UTC + verificación + retención 14 días | volumen `respaldos` |

## 2. Rutina diaria del administrador técnico

1. **Tablero de operación** (`/reportes/tablero`): sin alertas rojas/ámbar. Si hay alerta:
   - «última carga terminó en error» → sección 3.
   - «errores críticos sin resolver» → sección 4.
   - «snapshot de hoy no generado» / «carga no se ejecuta desde…» → verificar servicio `scheduler` (`docker compose ps scheduler`, `docker compose logs --tail=50 scheduler`).
2. **Bitácora de cargas** (`/integracion/fallos` y API): última carga con contadores; duración < 30 min.
3. **Respaldos**: verificar que exista el archivo del día en el volumen `respaldos` y que el log del contenedor no tenga errores.

## 3. Fallo de la carga nocturna (ERP)

1. Identificar el lote en error (bitácora: origen, duración, contadores).
2. Revisar la cola de errores (`integracion_fallos`): categoría, código, mensaje; reprocesar por rango (`/api/v1/integracion/reproceso`, rangos ≤ 31 días).
3. Si el ERP está caído: la carga falla **sin corromper datos** (UPSERT idempotente, T1.5); la aplicación sigue operando con la última carga válida (RNF-DIS-02) y el administrador técnico recibe correo (T1.8). Reintentar con `php artisan integracion:cargar` (o esperar al siguiente ciclo 01:00).
4. Si la cola supera el umbral del tablero (> 50 pendientes), escalar al líder técnico y revisar con el área del ERP el mapeo (T1.13).

## 4. Cola de errores y conciliaciones

- Resolver un fallo solo tras reprocesarlo con éxito (`marcarResuelto`); reabrir si vuelve a fallar (ciclo de vida T1.6).
- Las conciliaciones las cierra **solo el supervisor** (ConciliacionPolicy); el hallazgo se documenta para el ERP sin modificar datos contables.

## 5. Respaldos y restauración (RNF-DIS-03)

- Respaldo diario automático con `pg_restore --list` como verificación de integridad; retención 14 días.
- **Restauración** (entorno espejo): crear BD nueva → `pg_restore -U cxc -d <nueva> <respaldo>` → apuntar `DB_DATABASE` y validar con `php artisan migrate:status` y el tablero.
- La prueba formal de restauración en entorno espejo es requisito de go-live (criterio §4.6; checklist en GOL_Plan_Migracion_GoLive_v1.md).

## 6. Procedimientos de mantenimiento

- **Afinar umbrales** (aging, niveles, castigo, reparto, bandeja): tabla `seguridad.configuracion` o pantallas de administración — **no requiere desplegar código**.
- **Liberar nueva versión**: `docker compose build app && docker compose up -d app scheduler worker` → `php artisan migrate --force` (dentro de `app`) → revisar `/up` y tablero. Las cachés (config/route/view) ya vienen precompiladas en la imagen.
- **Limpiar cartera sintética de pruebas de carga**: el comando `reportes:prueba-carga` limpia sus propios datos al inicio de cada corrida.
- **Logs**: `docker compose logs -f app` (JSON estructurado con `request_id`); los requests > 3 s quedan marcados como `request_lento` (T5.7).

## 7. Contactos y escalación

| Situación | Primera línea | Escalación |
|---|---|---|
| Fallo de carga / cola de errores | Administración técnica (adm_tecnico) | Líder técnico + área del ERP |
| Errores críticos (`bd`/`seguridad`/`transaccional`) | Administración técnica | Líder técnico (inmediato) |
| Rendimiento (alertas de lentitud) | Administración técnica | Líder técnico + DBA |
| Datos de negocio (umbrales, catálogos) | Administración de cartera | Supervisor |
