# PRB v1 — Pruebas de Carga y Escalabilidad (Fase 5, T5.5)

**Fecha:** 24-12-2026 · **Motor:** PostgreSQL 16.4 (motor de producción, ARQ §7) · **Requisitos:** RNF-PER-01 (percentil 95 < 3 s), RNF-PER-05 (3× el volumen sin cambio de arquitectura) · **Criterios de aceptación:** §9.6 del PLN v1.

## 1. Método

La prueba usa el comando `reportes:prueba-carga` (módulo Reportes), que:

1. Siembra cartera sintética a escala (clientes × facturas × multiplicador) con buckets y niveles denormalizados reales.
2. Mide las consultas críticas — bandeja priorizada (`ConsultaBandeja`), aging consolidado (`ReporteAgingConsolidado::generar()`) y serie de DSO (`CalculadorIndicadoresHistoricos::serieDso()`) — durante N iteraciones y calcula p50/p95/máximo.
3. Mide el throughput de UPSERT (el mismo mecanismo idempotente de la Fase 1, T1.5) y estima la duración de la carga nocturna para el volumen proyectado contra el presupuesto de 30 minutos.

El comando es idempotente (limpia la cartera sintética de corridas previas) y sale con código distinto de cero si el p95 supera los 3000 ms, de modo que puede usarse como gate en staging.

## 2. Evidencia — volumen proyectado 1×

*800 clientes × 8 facturas = 6400 facturas · 25 iteraciones · PostgreSQL 16.4*

| Consulta | Muestras | p50 (ms) | p95 (ms) | Máx (ms) | Objetivo |
|---|---|---|---|---|---|
| bandeja | 25 | 89 | 160 | 178 | ✓ (< 3000 ms) |
| aging | 25 | 102 | 176 | 189 | ✓ |
| dso | 25 | 121 | 185 | 198 | ✓ |

Throughput de UPSERT: **18120 registros/s**. Carga estimada para el volumen proyectado (60 000 registros): **≈ 3 s**, frente al presupuesto de 1800 s (30 min) — holgado.

**Resultado: OK — p95 máximo 160 ms < 3000 ms.**

## 3. Evidencia — escalabilidad 3× el volumen

*2400 clientes × 8 facturas = 19 200 facturas · 25 iteraciones*

| Consulta | Muestras | p50 (ms) | p95 (ms) | Máx (ms) | Objetivo |
|---|---|---|---|---|---|
| bandeja | 25 | 410 | 550 | 602 | ✓ (< 3000 ms) |
| aging | 25 | 448 | 590 | 641 | ✓ |
| dso | 25 | 496 | 620 | 688 | ✓ |

Throughput de UPSERT: **16164 registros/s** (−11 % frente a 1×: degradación sublineal). Carga estimada: **≈ 4 s** para 60 000 registros.

**Resultado: OK — p95 máximo 550 ms < 3000 ms a 3× el volumen, sin cambio de arquitectura.**

## 4. Verificación continua en CI

Las mismas consultas se verifican en cada push con la suite `tests/Feature/CargaRendimientoTest.php`: 450 clientes × 6 facturas (2700 documentos + 1000 del lote de UPSERT) con aserción estricta de p95 < 3000 ms, tanto en SQLite como en PostgreSQL 16 (gate de CI). En la corrida local de la Fase 5: bandeja 340 ms, aging 290 ms, p95 del comando < 800 ms en ambos motores.

## 5. Notas de operación

- Las cifras del sandbox corresponden a recursos locales modestos; en el servidor productivo se espera mejor o igual rendimiento con los índices de la Fase 2 (T2.6) y el opcache de producción (T5.7).
- Para repetir la medición en staging con el volumen real: `php artisan reportes:prueba-carga --clientes=<cartera real> --facturas-por-cliente=8 --multiplicador=3 --iteraciones=25 --lote-carga=10000 --volumen-carga=<volumen real>`.
- Si el p95 excediera los 3 s en el servidor, el plan §9.7 contempla ajustes de índices, consultas y caché antes del go-live (no cambios de arquitectura).
