# Sistema de Gestión de Cuentas por Cobrar — Fases 0 a 5

Implementación de las **Fases 0 a 5 del Plan de Desarrollo (PLN v1)**: los cimientos
transversales (T0.1-T0.8: andamiaje Laravel con `laravel-modules`, módulo Seguridad
con autenticación LDAP + usuarios propios, Gates/Policies, auditoría, pipeline CI,
logging estructurado y despliegue base), la **Fase 1 completa** (T1.1-T1.14:
conector REST del ERP con OAuth2, carga batch nocturna idempotente, bitácora de
cargas, cola de errores con ciclo resuelto, alertas por correo, consulta dirigida,
reproceso por rango, snapshot histórico diario, versionado de maestros y mapeo
de campos administrable), la **Fase 2 completa** (T2.1-T2.8: aging por factura
con umbrales externalizados, escalada automática de niveles N0-N4 trazada,
bandeja priorizada con Livewire, ficha de cliente, exportación CSV y máquina de
estados de facturas) y la **Fase 3 completa** (T3.1-T3.7: catálogo administrable
de acciones de cobranza, registro con línea de tiempo del cliente, conciliaciones
con ciclo de vida y hallazgos para el ERP, promesas de pago con seguimiento y
alertas visibles, aprobaciones del supervisor con Policy e indicadores de gestión
con CEI parcial) y la **Fase 4 completa** (T4.1-T4.6: asignación manual y masiva
de clientes a especialistas, reasignación con historial trazado, `CuentaPolicy`
que aísla a cada especialista en sus cuentas, visibilidad de carga de trabajo por
especialista para el supervisor y panel de administración de cartera) y la
**Fase 5 completa** (T5.1-T5.9: módulo Reportes con aging consolidado, indicadores
DSO/CEI calculados desde los snapshots diarios y exportaciones PDF/XLSX, tablero
de operación, pruebas de carga al volumen y a 3× con evidencia, revisión de
seguridad con correcciones — rate limiting de la API, ruta muerta retirada — y
endurecimiento: scheduler y worker de colas en el stack, opcache + cachés
precompiladas, Horizon, observabilidad de requests lentos, runbook, guía de
usuarios y plan de migración/go-live con hiper-cuidado).

Este repositorio contiene la **documentación** del proyecto (carpeta
[`docs/`](docs/)) y el **código** de la aplicación en la raíz.
El pipeline de CI (Pint + PHPStan + Pest en SQLite y PostgreSQL 16) pasa en verde en `main`.

## Documentación del proyecto

| Documento | Contenido | Archivo |
|---|---|---|
| SRS v1 | Requisitos (RF/RNF) y matriz de roles (§2.3) | [`docs/SRS_Sistema_Gestion_Cuentas_por_Cobrar_v1.pdf`](docs/SRS_Sistema_Gestion_Cuentas_por_Cobrar_v1.pdf) |
| ARQ v1 | Monolito modular, capa por módulo, LDAP (§7.1) | [`docs/ARQ_Arquitectura_Tecnica_PHP_v1.pdf`](docs/ARQ_Arquitectura_Tecnica_PHP_v1.pdf) |
| DDB v1 | Esquemas `integracion` y `cartera` (Fase 1) | [`docs/DDB_Modulo_Integracion_PostgreSQL_v1.pdf`](docs/DDB_Modulo_Integracion_PostgreSQL_v1.pdf) |
| PLN v1 | Tareas de la Fase 0 (tabla 5) y criterios §4.6 | [`docs/PLN_Plan_Desarrollo_Fases_v1.pdf`](docs/PLN_Plan_Desarrollo_Fases_v1.pdf) |
| UIS v1 | Pantallas LOG-01/DAS-01 y matriz de permisos (tabla 5) | _no incluido en el repositorio_ |
| PRB v1 | Pruebas de carga al volumen y 3× con evidencia (T5.5) | [`docs/PRB_Pruebas_Carga_v1.md`](docs/PRB_Pruebas_Carga_v1.md) |
| SEG v1 | Revisión de seguridad, hallazgos y correcciones (T5.6) | [`docs/SEG_Revision_Seguridad_v1.md`](docs/SEG_Revision_Seguridad_v1.md) |
| RUN v1 | Runbook de operación (T5.8) | [`docs/RUN_Runbook_Operacion_v1.md`](docs/RUN_Runbook_Operacion_v1.md) |
| CAP v1 | Guía de usuarios y plan de capacitación (T5.8) | [`docs/CAP_Guia_Usuarios_v1.md`](docs/CAP_Guia_Usuarios_v1.md) |
| GOL v1 | Plan de migración, checklist de go-live e hiper-cuidado (T5.8/T5.9) | [`docs/GOL_Plan_Migracion_GoLive_v1.md`](docs/GOL_Plan_Migracion_GoLive_v1.md) |

## Estructura

```
.
├── docs/                        # Documentación del proyecto (SRS, ARQ, DDB, PLN)
├── app/SharedKernel/            # Kernel compartido entre módulos
│   ├── Enums/Rol.php            #   Roles del SRS §2.3
│   ├── Enums/Permiso.php        #   Matriz de permisos (UIS tabla 5)
│   └── ValueObjects/UsuarioId.php
├── Modules/
│   ├── Seguridad/               # Módulo de seguridad (T0.2-T0.5)
│   │   ├── app/Auth/CxcUserProvider.php      # Guardia unificada LDAP+local
│   │   ├── app/Contracts/LdapAuthenticator.php  # Puerto LDAP
│   │   ├── app/Services/LdapRecordAuthenticator.php  # Adaptador LdapRecord
│   │   ├── app/Services/NullLdapAuthenticator.php    # Sin directorio (dev)
│   │   ├── app/Http/Middleware/EnsureRol.php   # rol:supervisor,…
│   │   ├── app/Http/Middleware/AsignarRequestId.php  # T0.7
│   │   ├── app/Observers/AuditoriaObserver.php # T0.5
│   │   ├── app/Listeners/RegistrarAuditoriaLogin.php
│   │   └── database/migrations/ # roles, usuarios, auditoria, configuracion
│   ├── Integracion/             # Fase 1 (T1.1-T1.14): conector ERP, carga batch
│   │   ├── app/Contracts/ErpSourceInterface.php  # Puerto del ERP (T1.1)
│   │   ├── app/Services/ApiErpConnector.php      # REST + OAuth2 (T1.2)
│   │   ├── app/Services/FuenteErpFalsa.php       # Fuente demo determinista
│   │   ├── app/Services/EjecutorCargaErp.php     # Cargas/reprocesos/consultas
│   │   ├── app/Console/Commands/CargarCarteraErp.php      # integracion:cargar (T1.4)
│   │   └── app/Console/Commands/GenerarSnapshotCartera.php # integracion:snapshot (T1.11)
│   ├── Cartera/                 # Fases 2-4: aging, bandeja, cobranza y asignación
│       ├── app/Services/VersionadorMaestros.php       # T1.12, RF-INT-10
│       ├── app/Services/GeneradorSnapshotCartera.php  # T1.11, RF-INT-09
│       ├── app/Services/CalculadorAgingFacturas.php   # T2.1, RF-CAR-01 (buckets externalizados)
│       ├── app/Services/EscaladorNiveles.php          # T2.2, RF-CAR-02 (escalada trazada)
│       ├── app/Services/ConsultaBandeja.php           # T2.3/T2.7: bandeja y exportación compartidas (acotada por rol desde T4.5)
│       ├── app/Services/ExportadorCartera.php         # T2.7, RF-CAR-07 (CSV con BOM)
│       ├── app/Services/RegistradorAcciones.php       # T3.2, RF-COB-02 (catálogo T3.1)
│       ├── app/Services/LineaTiempoCliente.php        # T3.2, RF-COB-03
│       ├── app/Services/GestorConciliaciones.php      # T3.3, RF-COB-04/08
│       ├── app/Services/GestorPromesas.php            # T3.4, RF-COB-05 (alertas)
│       ├── app/Services/CalculadorIndicadores.php     # T3.6, RF-COB-07 (CEI parcial)
│       ├── app/Services/GestorAsignaciones.php        # T4.1-T4.4, RF-ASI-01..04 (dominio de asignación)
│       ├── app/Models/CambioAsignacion.php            # T4.2, RF-ASI-02 (historial de cambios)
│       ├── app/Policies/ConciliacionPolicy.php        # T3.5, RF-COB-06 (solo supervisor)
│       ├── app/Policies/CuentaPolicy.php              # T4.5, RF-ASI-05 (aislamiento por especialista)
│       ├── app/Livewire/BandejaCartera.php            # T2.3, RF-CAR-03 (bandeja en vivo)
│       ├── app/Livewire/FichaCliente.php              # T2.4, RF-CAR-04 (ficha + alertas + 403 T4.5)
│       ├── app/Livewire/PanelAsignacion.php           # T4.1-T4.4 (panel del supervisor)
│       └── app/Console/Commands/RecalcularAgingCartera.php # cartera:recalcular-aging (T2.2)
│   └── Reportes/                # Fase 5 (T5.1-T5.4): reportes, indicadores y tablero
│       ├── app/Services/ReporteAgingConsolidado.php         # T5.1, RF-REP-01 (aging por cliente/nivel)
│       ├── app/Services/CalculadorIndicadoresHistoricos.php # T5.2, RF-REP-02/03/06 (DSO y CEI desde snapshots)
│       ├── app/Services/ExportadorReportes.php              # T5.3, RF-REP-04 (XLSX + PDF)
│       ├── app/Services/TableroOperacion.php                # T5.4, RF-REP-05 (alertas derivadas del estado)
│       ├── app/Livewire/…                                   # ReporteAging · PanelIndicadores · TableroOperacion
│       ├── app/Console/Commands/PruebaCargaReportes.php     # T5.5: reportes:prueba-carga (p95 + throughput)
│       ├── app/Providers/ReportesServiceProvider.php        # T5.6/T5.7: rate limiter de la API v1
│       └── app/Http/Controllers/ExportarReporteController.php
├── tests/Feature/               # Suites Pest: Fase 0 + fases 1-5 (195 tests)
├── app/Http/Middleware/         # SeguridadHeaders (T5.6) + RegistraRequestsLentos (T5.7)
├── config/horizon.php           # T5.7: tablero de colas (con QUEUE_CONNECTION=redis)
├── .github/workflows/ci.yml     # T0.6: Pint → PHPStan → Pest (SQLite + PostgreSQL)
├── docker-compose.yml           # T0.8/T5.7: 7 servicios (app, nginx, db, redis, scheduler, worker, backups)
└── deploy/                      # Dockerfile (opcache + cachés), nginx.conf, respaldo_pg.sh
```

## Base de datos: PostgreSQL

El servidor de base de datos del sistema es **PostgreSQL 16**. Todos los
parámetros de conexión se definen en un único fichero — `.env`, a partir de
la plantilla [`.env.example`](.env.example) — y `config/database.php` (bloque
`pgsql`) los lee en tiempo de ejecución:

| Parámetro | Variable | Valor por defecto | Descripción |
|---|---|---|---|
| Conexión | `DB_CONNECTION` | `pgsql` | Driver activo (`sqlite` para desarrollo sin servidor) |
| Servidor | `DB_HOST` | `127.0.0.1` | Host del servidor PostgreSQL |
| Puerto | `DB_PORT` | `5432` | Puerto del servidor PostgreSQL |
| Base de datos | `DB_DATABASE` | `cxc` | Nombre de la base de datos |
| Usuario | `DB_USERNAME` | `cxc` | Rol de conexión |
| Contraseña | `DB_PASSWORD` | — | Credencial del rol (obligatoria en docker-compose) |
| Esquemas | `DB_SCHEMA` | `public,seguridad` | `search_path`: el primero recibe las tablas nuevas y `migrate:fresh` limpia todos los listados |
| Codificación | `DB_CHARSET` | `utf8` | Conjunto de caracteres de la conexión |
| TLS | `DB_SSLMODE` | `prefer` | Modo SSL de libpq (`require`, `verify-full`, …) |
| Identidad SGBD | `DB_APPLICATION` | `cxc` | `application_name` visible en `pg_stat_activity` |

Organización de esquemas: el módulo **Seguridad** agrupa sus tablas en el
esquema `seguridad` (roles, usuarios, auditoría, configuración) — creado por
sus migraciones con `CREATE SCHEMA IF NOT EXISTS` — mientras que **Cartera**
e **Integración** viven en `public` con prefijo `cartera_`/`integracion_`.
Los nombres se resuelven por driver (trait `UsaTablaPortatil` y helpers de
migración): `seguridad.usuarios` en PostgreSQL, `seguridad_usuarios` en
SQLite. Las FK cruzadas (p. ej. `cartera_cobranzas.usuario_id` →
`seguridad.usuarios`) quedan verificadas por la suite de CI contra el
servidor real (gate «Tests — Pest (PostgreSQL 16)» del CI).

## Puesta en marcha (desarrollo)

Con **PostgreSQL** (recomendado — igual que producción):

```bash
docker compose up -d db redis    # PostgreSQL 16 en 127.0.0.1:5432
cp .env.example .env             # DB_CONNECTION=pgsql ya configurado
php artisan key:generate         # defina DB_PASSWORD (la pide docker-compose)
php artisan migrate --seed       # crea esquemas, tablas, roles y usuarios

php artisan serve                # http://127.0.0.1:8000
```

Sin servidor (rápido, **SQLite**): comente el bloque `pgsql` de `.env` y
descomente `DB_CONNECTION=sqlite` + `DB_DATABASE=database/database.sqlite`;
luego `php artisan migrate --seed`.

### Fase 1 — Operación de la integración ERP

La fuente de datos se elige por entorno con `INTEGRACION_ERP_FUENTE`:
`demo` (FuenteErpFalsa, sin ERP accesible) o `api` (conector REST con OAuth2
`client_credentials` contra `INTEGRACION_ERP_URL`/`INTEGRACION_ERP_TOKEN_URL`).

```bash
php artisan integracion:cargar                # T1.4: carga batch (clientes+facturas+pagos)
php artisan integracion:cargar --entidades=facturas --desde=2026-12-01
php artisan integracion:snapshot               # T1.11: foto diaria de cartera por cliente
php artisan schedule:list                      # 01:00 carga · 01:45 snapshot (dailyAt+withoutOverlapping)
```

API REST (prefijo `/api/v1`, `auth:sanctum`): además de `cargas`, `cargas/{id}`
y `registros`, la Fase 1 completa añade:

| Endpoint | Requisito | Descripción |
|---|---|---|
| `POST /integracion/consulta-dirigida` | RF-INT-07 | Refresco de un cliente/factura durante el día |
| `POST /integracion/reproceso` | RF-INT-08 | Reproceso controlado por rango (≤31 días) |
| `GET/PATCH /integracion/fallos…` | T1.6 | Cola de errores con ciclo resuelto/reabierto |
| CRUD `/integracion/mapeos` | T1.13 | Mapeo de campos ERP administrable |

Garantías del pipeline: UPSERT idempotente por clave natural (`codigo_erp`,
referencia ERP — RF-INT-03), snapshot único por (fecha, cliente) que se
actualiza al rehacer el día, versionado de maestros con vigencia
(RF-INT-10) y alerta por correo a los administradores técnicos cuando una
carga termina con errores (T1.8).

### Fase 2 — Cartera, aging y bandeja

```bash
php artisan cartera:recalcular-aging            # T2.2: aging + escalada N0-N4 con trazabilidad
php artisan cartera:recalcular-aging --cliente=5 # solo las facturas de un cliente
php artisan schedule:list                       # 02:00 recálculo diario (tras carga y snapshot)
```

Pantallas Livewire (middleware `auth`): `cartera/bandeja` (RF-CAR-03: filtros en
vivo por nivel/bucket/búsqueda, orden configurado en `cartera.bandeja.orden` y
paginación configurable) y `cartera/clientes/{cliente}` (RF-CAR-04: ficha con
saldo coherente con el ERP, aging por bucket, desglose por servicio y alertas de
promesas vencidas). Descarga CSV de la cartera filtrada en `cartera/exportar`
(RF-CAR-07, criterio 6.6.5).

Los umbrales de aging, niveles, castigo y bandeja viven en `seguridad.configuracion`
(§6.4 del PLN): afinarlos cambia el comportamiento sin desplegar código.

### Fase 3 — Cobranza y conciliación

- **Acciones de cobranza** (RF-COB-01/02): catálogo administrable en
  `cartera_tipos_accion` (plantillas por tipo, bandera `requiere_monto`, orden y
  estado activo) y registro con trazabilidad total — quién, cuándo y con qué
  resultado.
- **Línea de tiempo del cliente** (RF-COB-03): secuencia cronológica unificada de
  acciones, movimientos, promesas y escaladas de nivel, con usuario y fecha.
- **Conciliaciones** (RF-COB-04/08): ciclo de vida abierta → en revisión →
  cerrada; el cierre exige hallazgo documentado y deja la referencia del ERP; el
  sistema no modifica datos contables.
- **Aprobaciones** (RF-COB-06): `ConciliacionPolicy` — solo el supervisor cierra.
- **Promesas de pago** (RF-COB-05): seguimiento (incumplidas idempotente,
  cumplimiento real, renegociación con historia) y alertas visibles de vencimiento.
- **Indicadores** (RF-COB-07): CEI parcial del periodo, cumplimiento de promesas
  y resumen de acciones (`CalculadorIndicadores`, valores preliminares).

### Fase 4 — Asignación de cartera

- **Asignación y reasignación con historial** (RF-ASI-01/02): `GestorAsignaciones`
  asigna clientes a especialistas activos y cada reasignación cierra la asignación
  vigente («reasignada», con fecha y motivo) y deja el cambio en
  `cartera_cambios_asignacion`: especialista anterior, nuevo, usuario que ejecuta
  y fecha (criterio §8.6-2).
- **Distribución masiva por regla configurada** (RF-ASI-03/06): reparto de los
  clientes sin asignar entre especialistas equilibrando por saldo gestionable o
  por número de cuentas, según la clave `cartera.asignacion.reparto` en
  `seguridad.configuracion` (§8.7 del PLN — criterio §8.6-3).
- **Carga de trabajo por especialista** (RF-ASI-04): clientes asignados, facturas
  gestionables y saldo pendiente, medidos sobre la misma cartera de la bandeja
  (criterio §8.6-4).
- **CuentaPolicy** (RF-ASI-05): el especialista solo ve y gestiona sus cuentas
  asignadas — la ficha de un cliente ajeno responde 403 (criterio §8.6-1) y la
  bandeja/exportación quedan acotadas a su cartera; el supervisor, la
  administración de cartera y el auditor operan la vista consolidada.
- **Panel del supervisor** (`cartera/asignacion`, `rol:supervisor,adm_cartera,adm_tecnico`):
  carga de trabajo por especialista, asignación/reasignación manual con historial,
  distribución masiva con la regla configurada o una puntual, e historial de
  cambios con anterior, nuevo, ejecutor y motivo. Cada acción re-valida la
  autorización porque las actualizaciones Livewire no pasan por el middleware
  de la ruta.

### Fase 5 — Reportes, endurecimiento y go-live

```bash
php artisan reportes:prueba-carga --clientes=800 --facturas-por-cliente=8 \
    --multiplicador=3 --iteraciones=25 --lote-carga=10000 --volumen-carga=60000
# T5.5: siembra cartera sintética (idempotente), mide p50/p95 de las consultas
# críticas y el throughput de UPSERT vs el presupuesto de 30 min. Sale con
# error si el p95 ≥ 3000 ms (RNF-PER-01). Evidencia: docs/PRB_Pruebas_Carga_v1.md
```

Pantallas Livewire (middleware `auth` + `rol:`): `reportes/aging` (RF-REP-01:
aging consolidado por cliente y nivel con exportación XLSX/PDF),
`reportes/indicadores` (RF-REP-02/03/06: **DSO** y **CEI** calculados desde los
snapshots diarios `cartera_snapshots_cartera` — sin recurrir al ERP, como
prevé RF-INT-09 — con serie histórica y comparativo de aging entre fechas) y
`reportes/tablero` (RF-REP-05: última carga del ERP, cola de errores, snapshot
del día, agenda de tareas programadas y alertas derivadas del estado real).
Acceso: supervisor, administración de cartera y auditor; el especialista
recibe 403 (RF-ASI-05).

Endurecimiento (T5.6/T5.7):

- **Rate limiting de la API v1** — `$middleware->throttleApi()` activado
  explícitamente (la API se registra por módulos); limiter `api` configurable
  (`REPORTES_API_RPM`, 240/min por usuario o IP) y probado con 429.
- **Headers de seguridad** (CSP, nosniff, frame-options, referrer-policy;
  HSTS en producción) + retiro de la ruta muerta del andamio de Seguridad.
- **Stack completo de operación** — `docker-compose.yml` incluye ahora los
  servicios `scheduler` (`schedule:run` cada minuto: carga 01:00, snapshot
  01:45, aging 02:00) y `worker` (`queue:work database`; con Redis,
  `php artisan horizon` y su tablero en `/horizon` solo para adm_tecnico).
- **Imagen productiva** — opcache afinado (`validate_timestamps=0`,
  20k ficheros) y cachés de config/ruta/vista precompiladas en el build.
- **Observabilidad** — middleware `RegistraRequestsLentos`: todo request
  por encima de 3 s queda en el log estructurado (`request_lento`).

Documentación operativa (T5.8/T5.9): runbook, guía de usuarios con plan de
capacitación y plan de migración/go-live con checklist e hiper-cuidado de
2 semanas — ver la tabla de documentación.

Usuarios sembrados (contraseña `CxcFase0!2026`, solo entornos de prueba):

| Usuario | Rol | Menú visible |
|---|---|---|
| `admin.tecnico` | Administrador técnico | Integración ERP, Usuarios y parámetros |
| `supervisor` | Supervisor de cobranza | Panel + cartera equipo + aprobaciones + asignación |
| `especialista` | Especialista comercial | Cartera propia, cobranza, reportes propios |
| `auditor` | Auditor / consulta | Solo lectura |

## Verificación

```bash
vendor/bin/pint --test       # Estilo PSR-12
vendor/bin/phpstan analyse   # Análisis estático (nivel 4)
vendor/bin/pest              # Suite completa (SQLite en memoria)

# Suite contra el servidor real (igual que el gate «Tests — Pest (PostgreSQL 16)» del CI):
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=cxc_test \
  DB_USERNAME=cxc DB_PASSWORD=secreto DB_SCHEMA_SEARCH_PATH=public,seguridad vendor/bin/pest
```

Estado verificado: **Pint ✓ (200 archivos) · PHPStan 0 errores (nivel 4) ·
Pest 195/195 (780 aserciones) en SQLite y en PostgreSQL 16**.

Los tests cubren los criterios de aceptación §4.6 del PLN verificables sin
directorio LDAP real (Fase 0) y, desde las fases 1-4, además:

- usuario técnico local inicia sesión con la guardia unificada (T0.3);
- Gates/Policies deniegan 403 al especialista en rutas de administración (T0.4);
- toda modificación auditable queda en `seguridad.auditoria` con valores
  antes/después y sin datos sensibles en claro (T0.5, RNF-SEG-03/05);
- health check `/up` responde 200 (T0.7);
- carga batch E2E desde la fuente demo con un lote por entidad y bitácora
  con origen, duración y contadores (T1.4/T1.5/T1.7);
- idempotencia: reejecutar la carga no duplica clientes/facturas/pagos ni
  re-aplica pagos ya aplicados (RF-INT-03);
- consulta dirigida y reproceso por rango con sus bitácoras (RF-INT-07/08);
- snapshot diario por cliente con tramos y niveles, y purga por retención
  (RF-INT-09);
- versionado de maestros con apertura/cierre de versiones (RF-INT-10);
- mapeo de campos configurable con transformaciones (T1.13);
- alertas de falla por correo a `adm_tecnico` (T1.8);
- conector OAuth2 verificado contra un HTTP falso (T1.2);
- criterio 6.6.1: factura vencida hace 45 días → bucket `31-60` y escalada a `N2`
  con transición trazada (T2.1/T2.2);
- bandeja en vivo: solo gestionables, filtros por nivel/bucket/búsqueda, orden
  configurado y paginación (criterios 6.6.2/6.6.3);
- ficha de cliente con saldo y aging coherentes con el ERP, y exportación CSV de
  la cartera filtrada sin errores (criterios 6.6.4/6.6.5);
- acción registrada aparece en la línea de tiempo con usuario y fecha
  (criterio §7.6-1);
- conciliación abierta → en revisión → cerrada y solo el supervisor la aprueba
  (criterio §7.6-2);
- promesa vencida sin cumplimiento genera alerta visible (criterio §7.6-3);
- toda acción queda en la auditoría con su autor (criterio §7.6-4) y el hallazgo
  se documenta para el ERP sin tocar datos contables (criterio §7.6-5);
- CEI parcial y cumplimiento de promesas calculados sobre el periodo;
- criterio §8.6-1: el especialista que abre la ficha de un cliente ajeno recibe 403
  y ninguna vía (bandeja, exportación, panel) expone cuentas no asignadas;
- criterio §8.6-2: la reasignación cierra la anterior y deja registro del
  especialista anterior, el nuevo, el usuario y la fecha;
- criterio §8.6-3: la asignación masiva distribuye los clientes según la regla
  configurada (saldo o número de cuentas);
- criterio §8.6-4: el supervisor ve la carga de trabajo — saldo y número de
  cuentas — de cada especialista;
- aging consolidado por cliente/nivel excluyendo la cartera no gestionable,
  con filtros de nivel y búsqueda por nombre (T5.1, RF-REP-01);
- DSO del día calculado desde facturación y snapshot (`DSO = saldo × 30 /
  facturado_ventana`) y serie mensual de CEI con apertura desde snapshots
  (`CEI = 100 × cobrado / (apertura + cobrado)`) (T5.2, RF-REP-02/03);
- comparativo de aging entre dos snapshots por tramo con variación
  (T5.2, RF-REP-06);
- exportaciones PDF (`%PDF-` válido) y XLSX (ZIP válido con hojas Aging/
  Por nivel/DSO/CEI) desde los mismos servicios que alimentan las páginas
  (T5.3, RF-REP-04, criterio 6.6.5 análogo);
- tablero de operación con alertas derivadas: carga en error, errores
  críticos sin resolver, snapshot atrasado y cola por encima del umbral;
  al resolver un fallo las alertas altas desaparecen (T5.4, RF-REP-05);
- autorización del módulo Reportes: supervisor/adm_cartera/auditor OK,
  especialista 403 (T5.1-T5.4 + RF-ASI-05);
- headers de seguridad endurecidos con CSP normalizada y sin HSTS fuera de
  producción (T5.6);
- rate limiting de la API v1 con 429 al superar `REPORTES_API_RPM` y paso
  normal dentro del límite (T5.6, RNF-SEG-02);
- resistencia ante entradas maliciosas en los filtros de búsqueda y del
  reporte de aging (T5.6);
- rendimiento: p95 de las consultas críticas < 3 s al volumen de prueba y a
  3× el volumen, con el comando `reportes:prueba-carga` en verde en ambos
  motores (T5.5, RNF-PER-01/05).

## Despliegue (staging)

```bash
cp .env.example .env   # configurar DB_PASSWORD y LDAP_*
docker compose up -d --build   # 7 servicios: app, nginx, db, redis, scheduler, worker, backups
docker compose exec app php artisan migrate --force
```

El servicio `backups` ejecuta `pg_dump` diario con verificación de
integridad (`pg_restore --list`) y retención de 14 días (RNF-DIS-03); el
servicio `scheduler` dispara la carga nocturna, el snapshot y el recálculo
de aging; el `worker` procesa los jobs asíncronos (T5.7). El procedimiento
completo de migración a producción y go-live está en
[`docs/GOL_Plan_Migracion_GoLive_v1.md`](docs/GOL_Plan_Migracion_GoLive_v1.md).

## LDAP en staging/producción

La guardia unificada delega en el directorio corporativo cuando existe un
usuario `origen=ldap`. El adaptador real (`LdapRecordAuthenticator`) requiere
`ext-ldap` y estas variables (credenciales nunca en el código, RNF-SEG-05):

```
LDAP_ENABLED=true
LDAP_HOST=ldap.corporativo.example
LDAP_BASE_DN="dc=corp,dc=example"
LDAP_BIND_DN="cn=cxc,ou=services,dc=corp,dc=example"
LDAP_BIND_PASSWORD=***
```

En desarrollo (`LDAP_ENABLED=false`) el puerto resuelve al adaptador nulo y
el login usa solo usuarios locales, tal como prevé la mitigación del riesgo
T0.3 del PLN («comenzar con usuarios propios y añadir LDAP cuando esté
disponible»).

## Desviaciones respecto al PLN (documentadas)

1. **Laravel 13 en lugar de Laravel 11.** A noviembre de 2026, Laravel 11
   está fuera de su ventana de seguridad y Composer bloquea su instalación
   por avisos PKSA. Se usa la versión estable vigente (13.42); la tarea T0.1
   (andamiaje + laravel-modules + SharedKernel) es idéntica en sustancia.
2. **PHPStan sin plugin de Laravel.** `phpstan-laravel` aún no publica
   versión estable compatible con Laravel 13; se analiza con PHPStan puro
   nivel 4 y anotaciones `@property` en los modelos Eloquent.
3. **Doble motor en los tests.** El ciclo rápido local usa SQLite en
   memoria (migraciones portables: esquema `seguridad.` en PostgreSQL,
   `seguridad_` en SQLite) y el gate `tests-postgres` de CI corre la
   suite completa contra PostgreSQL 16 — el servidor del despliegue
   docker-compose conforme al ARQ — incluidas migraciones, semillas y
   FKs cruzadas entre esquemas.
4. **ext-ldap ausente en el sandbox.** El adaptador LDAP real está
   implementado y referenciado, pero solo se activa con la extensión
   disponible (imagen Docker y CI la incluyen). Los tests ejercitan la
   guardia con usuarios locales.

## Cierre del proyecto (fases 0-5)

Las seis fases del PLN v1 están implementadas y verificadas en este
repositorio: **52/52 tareas técnicas** y 164 de 164 puntos de historia.
Lo que separa al código de estar **operativo en producción** son los pasos
de puesta en marcha que requieren el entorno real — servidor con TLS,
credenciales del ERP y del LDAP corporativo, usuarios operativos y la
capacitación con hiper-cuidado de 2 semanas — y quedan como plan
ejecutable en [`docs/GOL_Plan_Migracion_GoLive_v1.md`](docs/GOL_Plan_Migracion_GoLive_v1.md),
con el procedimiento diario en [`docs/RUN_Runbook_Operacion_v1.md`](docs/RUN_Runbook_Operacion_v1.md).
