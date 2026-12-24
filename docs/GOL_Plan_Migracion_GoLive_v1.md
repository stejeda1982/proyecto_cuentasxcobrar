# GOL v1 — Plan de Migración a Producción y Go-live (Fase 5, T5.8/T5.9)

**Sistema de Gestión de Cuentas por Cobrar** · Referencias: PLN v1 §9 (criterios de go-live §9.6), RUN_Runbook_Operacion_v1.md, SEG_Revision_Seguridad_v1.md, PRB_Pruebas_Carga_v1.md.

## 1. Estado al cierre del desarrollo (24-12-2026)

- **Código:** Fases 0-5 completas en `main`; suite 195/195 (780 aserciones) en SQLite y PostgreSQL 16 real; Pint y PHPStan nivel 4 en verde; CI con 4 gates.
- **Fase 5 en el repo:** módulo Reportes (T5.1-T5.4), pruebas de carga y su evidencia (T5.5), revisión de seguridad con correcciones (T5.6), endurecimiento (T5.7: scheduler y worker en el stack, opcache + cachés en la imagen, Horizon, rate limiting, observabilidad), documentación operativa (T5.8).
- **Fuera del alcance de un entorno de desarrollo y por tanto PENDIENTE de ejecución en producción** (T5.9): aprovisionamiento del servidor, conexiones ERP/LDAP reales, TLS, migración de datos, capacitación presencial, go-live y el hiper-cuidado de 2 semanas. Este documento es el plan ejecutable de ese cierre.

## 2. Prerequisitos del servidor (pasos 1-2 de la ruta de go-live)

1. **Servidor productivo** con Docker; `/opt/cxc` con el repo y `.env` productivo:
   - `APP_KEY` generado (`php artisan key:generate`), `APP_URL` real, `APP_ENV=production`, `APP_DEBUG=false`.
   - `DB_PASSWORD`, `REDIS_PASSWORD` fuertes; `INTEGRACION_ERP_FUENTE=api` + URL/token/client_id/secret del ERP.
   - `LDAP_ENABLED=true` + credenciales de bind del directorio corporativo (o mantener usuarios locales si LDAP aún no está disponible: guardia unificado).
2. **TLS en Nginx**: certificado (interno o Let's Encrypt) → escuchar 443 + redirect 80→443 en `deploy/nginx.conf`; HSTS se activa automáticamente con `APP_ENV=production`.
3. `docker compose up -d --build` → los 7 servicios (incluye scheduler y worker de T5.7).
4. `php artisan migrate --force` (esquemas `public` + `seguridad`; las semillas NO se ejecutan en producción salvo umbrales base — ya vienen en migraciones).
5. **Cambiar de inmediato las contraseñas semilla** (los usuarios de prueba comparten `CxcFase0!2026`) y crear los usuarios operativos reales con sus roles.

## 3. Migración de datos

1. **Carga inicial** del ERP real: validar mapeos (T1.13) contra la respuesta real y ejecutar la primera carga batch; medir duración (< 30 min; evidencia de rendimiento en PRB_Pruebas_Carga_v1.md).
2. **Historia**: si el go-live se adelanta, cargar snapshots históricos del ERP (§9.7) para que DSO/CEI tengan serie desde el día uno; si no, la serie se acumula con la carga diaria (T1.11).
3. **Parámetros de negocio**: definir umbrales de aging/niveles/reparto y catálogo de acciones con la administración de cartera (sección 4 de CAP_Guia_Usuarios_v1.md).

## 4. Checklist de go-live (T5.9)

| # | Ítem | Criterio de salida | Responsable |
|---|---|---|---|
| 1 | Servidor + TLS + 7 servicios arriba | `/up` 200 y tablero sin alertas | Técnico |
| 2 | ERP real conectado | Carga inicial completa, errores explicados, duración < 30 min | Técnico + ERP |
| 3 | Usuarios reales y contraseñas cambiadas | Sin usuarios con contraseña semilla | Técnico |
| 4 | Umbrales y catálogos definidos con el negocio | Configuración revisada y firmada | Adm. cartera |
| 5 | Prueba de restauración de respaldo en entorno espejo | Restauración verificada y documentada | DBA |
| 6 | Pruebas de carga con el volumen real | p95 < 3 s (percentil 95), carga < 30 min | QA/DBA |
| 7 | Revisión de seguridad sin hallazgos críticos abiertos | SEG v1 actualizado con el pen-test del entorno | Líder técnico |
| 8 | Capacitación impartida | Sesiones 1-2 realizadas; guía entregada | Líder técnico |
| 9 | Plan de rollback acordado | Restaurar respaldo anterior + volver a imagen anterior | Técnico |
| 10 | **Go-live** | Sistema en producción con usuarios reales | Todos |

## 5. Soporte hiper-cuidado (2 semanas posteriores)

- **Ritmo:** acompañamiento diario de 30 min (sesión 3 de CAP); monitoreo del tablero y de los logs `request_lento`.
- **Actividades diarias:** revisar carga nocturna y snapshot; revisar cola de errores; responder incidencias de usuarios; registrar ajustes de umbrales solicitados por el negocio.
- **Métricas a vigilar (§9.6):** percentil 95 < 3 s; carga < 30 min; DSO/CEI coherentes con lo esperado por el negocio sobre datos reales; sin incidencias críticas sin resolver.
- **Cierre:** al día 14 sin incidencias críticas se firma el acta de cierre de la Fase 5 y del proyecto; el sistema queda en operación con el runbook (RUN v1) como procedimiento estándar.

## 6. Rollback

1. Detener tráfico (`php artisan down`).
2. Restaurar el último respaldo validado en la base (procedimiento RUN §5).
3. Volver a la imagen anterior (`docker compose up -d app worker scheduler` con el tag previo).
4. Verificar tablero + `/up` y levantar tráfico (`php artisan up`).

La carga nocturna es idempotente (UPSERT, T1.5): tras cualquier rollback, el siguiente ciclo reconstruye el estado desde el ERP sin duplicados.
