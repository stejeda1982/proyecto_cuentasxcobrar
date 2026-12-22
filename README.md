# Sistema de Gestión de Cuentas por Cobrar — Fases 0 a 3

Implementación de las **Fases 0 a 3 del Plan de Desarrollo (PLN v1)**: los cimientos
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
con CEI parcial).

Este repositorio contiene la **documentación** del proyecto (carpeta
[`docs/`](docs/)) y el **código** de la aplicación en la raíz.
El pipeline de CI (Pint + PHPStan + Pest) pasa en verde en `main`.

## Documentación del proyecto

| Documento | Contenido | Archivo |
|---|---|---|
| SRS v1 | Requisitos (RF/RNF) y matriz de roles (§2.3) | [`docs/SRS_Sistema_Gestion_Cuentas_por_Cobrar_v1.pdf`](docs/SRS_Sistema_Gestion_Cuentas_por_Cobrar_v1.pdf) |
| ARQ v1 | Monolito modular, capa por módulo, LDAP (§7.1) | [`docs/ARQ_Arquitectura_Tecnica_PHP_v1.pdf`](docs/ARQ_Arquitectura_Tecnica_PHP_v1.pdf) |
| DDB v1 | Esquemas `integracion` y `cartera` (Fase 1) | [`docs/DDB_Modulo_Integracion_PostgreSQL_v1.pdf`](docs/DDB_Modulo_Integracion_PostgreSQL_v1.pdf) |
| PLN v1 | Tareas de la Fase 0 (tabla 5) y criterios §4.6 | [`docs/PLN_Plan_Desarrollo_Fases_v1.pdf`](docs/PLN_Plan_Desarrollo_Fases_v1.pdf) |
| UIS v1 | Pantallas LOG-01/DAS-01 y matriz de permisos (tabla 5) | _no incluido en el repositorio_ |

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
│   └── Cartera/                 # Fases 2-3: aging, bandeja, cobranza y conciliación
│       ├── app/Services/VersionadorMaestros.php       # T1.12, RF-INT-10
│       ├── app/Services/GeneradorSnapshotCartera.php  # T1.11, RF-INT-09
│       ├── app/Services/CalculadorAgingFacturas.php   # T2.1, RF-CAR-01 (buckets externalizados)
│       ├── app/Services/EscaladorNiveles.php          # T2.2, RF-CAR-02 (escalada trazada)
│       ├── app/Services/ConsultaBandeja.php           # T2.3/T2.7: bandeja y exportación compartidas
│       ├── app/Services/ExportadorCartera.php         # T2.7, RF-CAR-07 (CSV con BOM)
│       ├── app/Services/RegistradorAcciones.php       # T3.2, RF-COB-02 (catálogo T3.1)
│       ├── app/Services/LineaTiempoCliente.php        # T3.2, RF-COB-03
│       ├── app/Services/GestorConciliaciones.php      # T3.3, RF-COB-04/08
│       ├── app/Services/GestorPromesas.php            # T3.4, RF-COB-05 (alertas)
│       ├── app/Services/CalculadorIndicadores.php     # T3.6, RF-COB-07 (CEI parcial)
│       ├── app/Policies/ConciliacionPolicy.php        # T3.5, RF-COB-06 (solo supervisor)
│       ├── app/Livewire/BandejaCartera.php            # T2.3, RF-CAR-03 (bandeja en vivo)
│       ├── app/Livewire/FichaCliente.php              # T2.4, RF-CAR-04 (ficha + alertas)
│       └── app/Console/Commands/RecalcularAgingCartera.php # cartera:recalcular-aging (T2.2)
├── tests/Feature/               # Suites Pest: Fase 0 + fases 1-3 (149 tests)
├── .github/workflows/ci.yml     # T0.6: Pint → PHPStan → Pest
├── docker-compose.yml           # T0.8: Nginx/PHP-FPM/PG16/Redis + respaldos
└── deploy/                      # Dockerfile, nginx.conf, respaldo_pg.sh
```

## Puesta en marcha (desarrollo)

```bash
composer install
cp .env.example .env             # DB_CONNECTION=sqlite para desarrollo local
php artisan key:generate
php artisan migrate --seed       # Crea roles y usuarios de prueba

php artisan serve                # http://127.0.0.1:8000
```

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
```

Estado verificado: **Pint ✓ (172 archivos) · PHPStan 0 errores (app + Seguridad, Cartera e
Integración) · Pest 149/149 (581 aserciones)**.

Los tests cubren los criterios de aceptación §4.6 del PLN verificables sin
directorio LDAP real (Fase 0) y, desde las fases 1-3, además:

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
- CEI parcial y cumplimiento de promesas calculados sobre el periodo.

## Despliegue (staging)

```bash
cp .env.example .env   # configurar DB_PASSWORD y LDAP_*
docker compose up -d --build
docker compose exec app php artisan migrate --force
```

El servicio `backups` ejecuta `pg_dump` diario con verificación de
integridad (`pg_restore --list`) y retención de 14 días (RNF-DIS-03).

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
3. **Entorno de desarrollo sin PostgreSQL.** El sandbox local usa SQLite
   (migraciones portables: esquema `seguridad.` en PostgreSQL,
   `seguridad_` en SQLite). El despliegue docker-compose usa PostgreSQL 16
   conforme al ARQ; el CI provisiona PostgreSQL 16 + Redis como servicios.
4. **ext-ldap ausente en el sandbox.** El adaptador LDAP real está
   implementado y referenciado, pero solo se activa con la extensión
   disponible (imagen Docker y CI la incluyen). Los tests ejercitan la
   guardia con usuarios locales.

## Próximas fases

- **Fase 4** — Asignación (asignación manual y masiva, reasignación con historial,
  `CuentaPolicy` que aísla cada especialista en sus cuentas); **Fase 5** — Reportes
  (DSO/CEI desde snapshots) y endurecimiento.
- La Fase 5 (T5.2) reconstruirá los indicadores históricos directamente
  desde `cartera_snapshots_cartera`, sin recurrir al ERP (RF-INT-09).
