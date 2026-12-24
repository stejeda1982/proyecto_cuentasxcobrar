# SEG v1 — Revisión de Seguridad y Pen-test Básico (Fase 5, T5.6)

**Fecha:** 24-12-2026 · **Alcance:** revisión del código publicado en main (pre-Fase 5 y Fase 5), correcciones aplicadas y verificación automatizada. **Criterio de aceptación (§9.6):** sin vulnerabilidades críticas o altas sin corregir.

## 1. Hallazgos y correcciones aplicadas

| # | Hallazgo | Severidad | Estado | Corrección |
|---|---|---|---|---|
| 1 | **La API v1 no tenía rate limiting**: el grupo `api` solo incluye `throttle:api` si se registra `withRouting(api:…)`; la aplicación registra sus rutas API por módulos, así que ningún endpoint de `/api/v1` estaba limitado. | **Alta** | **Corregida** | `bootstrap/app.php` activa `$middleware->throttleApi()`; el limiter `api` se define en `ReportesServiceProvider::registrarLimiter()` (240 rpm por usuario/IP, configurable con `REPORTES_API_RPM`). Verificado con pruebas (429 tras el límite). |
| 2 | Ruta muerta del andamio del módulo Seguridad: `Route::apiResource('seguridads', SeguridadController::class)` referenciaba un controlador inexistente (rompía `route:list` y exponía el patrón de andamio). | Baja | **Corregida** | `Modules/Seguridad/routes/api.php` limpio y documentado. |
| 3 | Canal de log `testing` referenciado en `.env.testing` sin existir en `config/logging.php` (fallo silencioso si algún middleware escribe logs en pruebas). | Baja | **Corregida** | Canal `testing` con `NullHandler` añadido. |
| 4 | Headers HTTP endurecidos ausentes (CSP, HSTS, nosniff, frame-options, referrer-policy). | Alta | **Corregida** (pre-Fase 5) | Middleware `SeguridadHeaders` global (código ya en main); verificado en pruebas. |
| 5 | Scheduler y worker de colas ausentes en el stack de despliegue (sin ello no hay carga nocturna ni jobs). | Alta (operativa) | **Corregida** (T5.7) | Servicios `scheduler` y `worker` en `docker-compose.yml`. |

## 2. Controles verificados (pen-test básico automatizado)

Verificados en `tests/Feature/SeguridadFase5Test.php` (se ejecutan en los dos motores):

- **CSP** una sola línea con `default-src 'self'`, **X-Content-Type-Options: nosniff**, **X-Frame-Options: SAMEORIGIN**, **Referrer-Policy: strict-origin-when-cross-origin** en todas las respuestas web.
- **HSTS** solo en producción (no bloquea desarrollo/pruebas).
- **Rate limiting** efectivo en `/api/v1` con respuesta 429 al superar el límite configurado.
- **Inyección SQL/LIKE**: los filtros de búsqueda de la bandeja y del reporte de aging toleran metacaracteres (`%' OR 1=1 --`, `<script>`, `'; DROP TABLE…`; todas las consultas pasan por el Query Builder con bindings).
- **Autorización**: aislamiento por `CuentaPolicy` (403 en ficha ajena) y acceso a Reportes acotado por `rol:` — supervisor, administración de cartera y auditor; el especialista recibe 403 (RF-ASI-05).
- **Secretos**: las credenciales llegan por variables de entorno; los logs redactan datos sensibles (T0.7); el hash de contraseñas nunca se persiste en claro.
- **Auditoría**: los cambios de cartera registran usuario, fecha y valores anteriores/nuevos (T0.5, probado en las suites de Fase 3).

## 3. Dependencias

`composer audit` (advisory database de Packagist) sobre el árbol instalado tras la Fase 5: **«No security vulnerability advisories found»**.

## 4. Pendiente explícito para el go-live (fuera del alcance del sandbox)

- **Pen-test externo** con herramientas dedicadas (OWASP ZAP/Nikto) sobre el entorno de staging con TLS — el PLN lo contempla como verificación formal antes del go-live (T5.6) y el entorno con HTTPS es el paso 2 de la ruta de go-live.
- **TLS/HTTPS** en `deploy/nginx.conf` (hoy escucha solo :80): habilitar 443 + redirect al aprovisionar el certificado (procedimiento en el runbook).
- **Rotación del token de GitHub** usado para publicar (circuló por canal de chat; higiene de seguridad fuera del PLN).
- Cambio de las contraseñas semilla (`CxcFase0!2026`) y creación de los usuarios operativos reales en producción.
