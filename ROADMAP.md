# 🗺️ ROADMAP MAESTRO DE IMPLEMENTACIÓN Y CERTIFICACIÓN — `Senselab_Core_API`

> **Hoja de ruta técnica definitiva (`v5.7.0 → v6.0.0 Enterprise Production Certified` ✅ · Parte II `v6.1.0 → v6.3.0` ✅ · Parte III `v6.4.0 → v7.0.0` Next-Gen Enterprise Platform 📐)**, elaborada a partir de la **[Auditoría Maestra Integral (2026-12-09)](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)**, la **radiografía forense post-GA (16 dic 2026)** y la **auditoría profunda de código `v6.3.0` (30 dic 2026)**.

| Control del Roadmap | Estado Verificado |
|---|---|
| **Fecha de Emisión / Ampliación** | 11 dic 2026 (Parte I) · 16 dic 2026 (Parte II) · 30 dic 2026 (Bloques 8–9) · 01 ene 2027 (Bloques 10–11 `v6.5.0–v6.6.0`) · **01 de enero de 2027 (Bloque 12 `v6.7.0` — `FASE 71` ✅ Gemini Enterprise AI v2, FinOps Durable `B-08`, Colas Async, CreditScoring `5N→4` y Auto-Conciliación IA)** |
| **Versión Base Actual** | `v6.7.0` (**27/30 FASES + `FASE 70.0` COMPLETADAS + Tooling/Gates FASE 65 ✅: Parte I `44–57` ✅ + Parte II `58–64` ✅ + Gates `65` ✅ + Parte III Bloques 9–12 `66–71` ✅ · `72–73` 📐 planificadas** · SSOT SemVer `VERSION=6.7.0` en `25` archivos · **`2,127` tests SQLite (`9,621` assertions, `--fail-on-deprecation`) + `44/44` MySQL 8.0 aislado (`405` assertions, `140` migraciones con rollback)** · **Gemini Native v2 (`systemInstruction`, `responseSchema`, Function Calling, `text-embedding-004`)** · **AI FinOps durable `ai_usage_logs` + cuota atómica (`B-08` ✅) + caché SHA-256** · **Colas `ai` (`ai_batch_jobs`) + `CreditScoring` en 4 queries + Auto-Conciliación Bancos/FE** · **`115/115` OpenAPI Schemas (`100%`) / `496` endpoints** · **PHPStan Nivel 8 Puro (`0` errores, `0` baseline)** · **`100%` `strict_types=1`** · **Pint PSR-12 `0` issues** · **`0` servicios `> 750 LOC`** · **`0` CVEs**) |
| **Fuente Forense Primaria** | [docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) (**74 grupos / 118 hallazgos cerrados**) + Radiografía Post-GA (§12) + Auditoría `v6.3.0` (§18) + **Auditoría Multi-Lenguaje & MySQL 8.0 `v6.5.0` (§18.3)** |
| **Documentación Secundaria (Histórico)** | [docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md](docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md) (Fases 1–43 archivadas íntegras) |
| **Reglas Obligatorias** | [AGENTS.md](AGENTS.md) (Reglas 1–4: Multi-Tenancy, Service Layer, OpenAPI PHP 8, Zero Placeholders) |
| **Calificación Actual → Meta** | 🔴 `5.4 / 10` (`v5.6.1`) → `9.6 / 10` (`v6.0.0`) → `9.75` (`v6.1.0`) → `9.85` (`v6.2.0`) → `9.9` (`v6.3.0`) → `9.95` (`v6.4.0`) → `9.97` (`v6.5.0`) → `9.99` (`v6.6.0`) → 🏆 **`9.995 / 10` (`v6.7.0` ✅)** → 🚀 **`v7.0.0` Enterprise Platform** |
| **Alcance del Roadmap** | **Parte I (`FASES 44–57` ✅, ~302 h)** · **Parte II (`FASES 58–65` ✅ técnico / 🗓️ ventana prod, ~166 h)** · **Parte III (`FASES 66–71` ✅ `v6.4.0–v6.7.0` · `FASES 72–73` 📐 `v6.8.0 → v7.0.0`, ~56 h restantes)** |

---

## 📑 Índice Navegable

### Parte I — Certificación Enterprise GA (`v5.7.0 → v6.0.0` · ✅ 14/14 Completadas)
1. [Resumen Ejecutivo y Trayectoria de Madurez (`v5.6.1 → v6.0.0`)](#1-resumen-ejecutivo-y-trayectoria-de-madurez-v561--v600)
2. [Auditoría Forense de Fases Históricas 1–43 (¿Realmente Están Completas?)](#2-auditoría-forense-de-fases-históricas-143-realmente-están-completas)
3. [Mapa Maestro de las 14 Nuevas Fases (`FASES 44–57`)](#3-mapa-maestro-de-las-14-nuevas-fases-fases-4457)
4. [Bloque 1 — Release `v5.7.0`: Contención de Seguridad, Multi-Tenancy y Supply Chain (`FASES 44–46`)](#4-bloque-1--release-v570-contención-de-seguridad-multi-tenancy-y-supply-chain-fases-4446)
5. [Bloque 2 — Release `v5.8.0`: Hacienda v4.4 Real, Esquema BD CRC y Motor Financiero (`FASES 47–50`)](#5-bloque-2--release-v580-hacienda-v44-real-esquema-bd-crc-y-motor-financiero-fases-4750)
6. [Bloque 3 — Release `v5.9.0`: Colas, Caché, OpenAPI 0-Ghost, Regla 2 y Compliance (`FASES 51–54`)](#6-bloque-3--release-v590-colas-caché-openapi-0-ghost-regla-2-y-compliance-fases-5154)
7. [Bloque 4 — Release `v5.10.0`: QA Honesto, CI MySQL/PG y Dominio Regulatorio CR (`FASES 55–56`)](#7-bloque-4--release-v5100-qa-honesto-ci-mysqlpg-y-dominio-regulatorio-cr-fases-5556)
8. [Bloque 5 — Release `v6.0.0`: FrankenPHP/Octane, Kubernetes, Repo y Certificación GA (`FASE 57`)](#8-bloque-5--release-v600-frankenphpoctane-kubernetes-repo-y-certificación-ga-fase-57)
9. [Matriz de Trazabilidad 100% (74 Grupos de Auditoría + Pendientes Legacy → Fases 44–57)](#9-matriz-de-trazabilidad-100-74-grupos-de-auditoría--pendientes-legacy--fases-4457)
10. [Tablero de KPIs y Criterios de Certificación por Release (`v5.6.1 → v6.0.0`)](#10-tablero-de-kpis-y-criterios-de-certificación-por-release)
11. [Protocolo de Gobernanza Anti-"Teatro de Calidad"](#11-protocolo-de-gobernanza-anti-teatro-de-calidad)

### Parte II — Erradicación de Deuda Técnica y Evolución Post-GA (`v6.1.0 → v6.3.0` · ✅ 7/8 Técnicas + Tooling FASE 65)
12. [Radiografía Forense de la Deuda Técnica Vigente (`v6.0.0 GA` — 16 dic 2026)](#12-radiografía-forense-de-la-deuda-técnica-vigente-v600-ga--16-dic-2026)
13. [Mapa Maestro Post-GA: Bloques 6–8 (`FASES 58–65`)](#13-mapa-maestro-post-ga-bloques-68-fases-5865)
14. [Bloque 6 — Release `v6.1.0`: Erradicación de Deuda Estática, Tipado Estricto y Higiene CI (`FASES 58–60` — Foco Principal)](#14-bloque-6--release-v610-erradicación-de-deuda-estática-tipado-estricto-y-higiene-ci-fases-5860--foco-principal)
15. [Bloque 7 — Release `v6.2.0`: Deuda Estructural, Descomposición de God Services y Unificación HTTP (`FASES 61–63`)](#15-bloque-7--release-v620-deuda-estructural-descomposición-de-god-services-y-unificación-http-fases-6163)
16. [Bloque 8 — Release `v6.3.0` / Pre-`v7.0.0`: OpenTelemetry OTLP, Escalabilidad, Cutover y Sunset (`FASES 64–65`)](#16-bloque-8--release-v630--pre-v700-opentelemetry-otlp-escalabilidad-cutover-y-sunset-fases-6465)
17. [Tablero de KPIs de Deuda Técnica (`v6.0.0 GA → v6.3.0`)](#17-tablero-de-kpis-de-deuda-técnica-v600-ga--v630)

### Parte III — Evolución Next-Gen Enterprise Platform (`v6.4.0 → v7.0.0` · 📐 8 Nuevas Fases `FASES 66–73`)
18. [Auditoría Profunda de Código `v6.3.0` — 12 Defectos Latentes y Oportunidades Arquitectónicas (30 dic 2026)](#18-auditoría-profunda-de-código-v630--12-defectos-latentes-y-oportunidades-arquitectónicas-30-dic-2026)
19. [Mapa Maestro Parte III: Bloques 9–13 (`FASES 66–73`)](#19-mapa-maestro-parte-iii-bloques-913-fases-6673)
20. [Bloque 9 — Release `v6.4.0`: Rescate Forense Contable/Runtime, `MensajeReceptor` v4.4 y Nómina CR Completa (`FASES 66–67`)](#20-bloque-9--release-v640-rescate-forense-contableruntime-mensajereceptor-v44-y-nómina-cr-completa-fases-6667)
21. [Bloque 10 — Release `v6.5.0`: `Idempotency-Key`, Outbox Transaccional, Webhooks v2 y Plataforma B2B (`FASES 68–69`)](#21-bloque-10--release-v650-idempotency-key-outbox-transaccional-webhooks-v2-y-plataforma-b2b-fases-6869)
22. [Bloque 11 — Release `v6.6.0`: Crypto-Agility Operativa, Audit Hash-Chain CNPT y Zero-Trust Auth (`FASE 70`)](#22-bloque-11--release-v660-crypto-agility-operativa-audit-hash-chain-cnpt-y-zero-trust-auth-fase-70)
23. [Bloque 12 — Release `v6.7.0`: Gemini Enterprise AI v2, FinOps Durable y Automatización Bancaria/Fiscal (`FASE 71`)](#23-bloque-12--release-v670-gemini-enterprise-ai-v2-finops-durable-y-automatización-bancariafiscal-fase-71)
24. [Bloque 13 — Release `v6.8.0 → v7.0.0`: Full-Text Search, Streaming Exports, PHPMD Cero-Deuda, Portabilidad SaaS y Sunset `v7.0.0` (`FASES 72–73`)](#24-bloque-13--release-v680--v700-full-text-search-streaming-exports-phpmd-cero-deuda-portabilidad-saas-y-sunset-v700-fases-7273)
25. [Tablero de KPIs Parte III (`v6.3.0 → v7.0.0`)](#25-tablero-de-kpis-parte-iii-v630--v700)

---

## 1. Resumen Ejecutivo y Trayectoria de Madurez (`v5.6.1 → v6.0.0`)

El roadmap histórico ([ROADMAP_LEGACY_V1_V5_2026-12-09.md](docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md)) declaraba **43/43 fases completadas (100%)**. Al auditar exhaustivamente cada fase directamente contra el código fuente, `composer.json`, `routes/api/`, `database/migrations/`, `phpstan.neon`, Docker, Kubernetes y las ejecuciones en vivo (`route:list`, `composer audit`, `pnpm audit`), se comprobó que:

| Categoría de Verificación (Fases Históricas 1–43 + Sub-fases = 49 hitos) | Conteo Real | % | Significado Operativo |
|---|---:|---:|---|
| ✅ **Verificada Completa** | **13** | 26.5% | Implementada fielmente en código y sin defectos estructurales mayores que invaliden su entrega. |
| 🟡 **Completa con Deuda / Regresiones** | **21** | 42.9% | Base construida y operativa, pero la Auditoría Maestra encontró bugs P0/P1, regresiones o cobertura incompleta. |
| 🟠 **Parcialmente Implementada** | **11** | 22.4% | Solo se completó una fracción del alcance prometido o quedan tareas explícitamente pendientes/stubs. |
| 🔴 **No Completada / Fantasma / Rota en Producción** | **4** | 8.2% | Declarada como `✅ COMPLETADA`, pero el artefacto/dependencia no existe (`FASE 18` `/api/v2`, `FASE 22` Horizon/GraphQL/Partitioning/OTel, `FASE 26.1` motor CCSS/SICERE) o falla de raíz en runtime (`FASE 17.1` Swagger auth vacío). |

```mermaid
flowchart LR
    V561["v5.6.1 Baseline\nNota Real: 5.4 / 10\n38 P0 · 39 P1 · 56 CVEs\n(NO APTO PROD)"] --> V570["Release v5.7.0\nFASES 44-46 (~44h)\nSeguridad, Auth/SSO, Tenancy,\nSSRF, Secretos, 0 CVEs\nProyeccion: 7.2 / 10"]
    V570 --> V580["Release v5.8.0\nFASES 47-50 (~88h)\nHacienda v4.4 XSD/XAdES,\nBD CRC 18,2 + RESTRICT,\nContabilidad, CxC/CxP, Stock\nProyeccion: 8.3 / 10"]
    V580 --> V590["Release v5.9.0\nFASES 51-54 (~78h)\nColas Spatie, Redis Dual,\nOpenAPI 0-Ghost, Regla 2,\nIA Segura, GDPR+CNPT\nProyeccion: 9.0 / 10"]
    V590 --> V510["Release v5.10.0\nFASES 55-56 (~56h)\nPHPStan Honesto, CI MySQL/PG,\nPlanilla CCSS CR, Transporte,\nAPIs Publicas CR\nProyeccion: 9.3 / 10"]
    V510 --> V600["Release v6.0.0 GA\nFASE 57 (~34h)\nFrankenPHP/Octane, K8s,\n0 N+1, Git Limpio, Docs\nMeta: 9.5+ / 10 ENTERPRISE"]
```

---

## 2. Auditoría Forense de Fases Históricas 1–43 (¿Realmente Están Completas?)

Esta tabla comprueba **una por una** todas las fases, sub-fases y elementos de deuda técnica del roadmap anterior ([ROADMAP_LEGACY_V1_V5_2026-12-09.md](docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md)) frente a la evidencia directa en el repositorio al **2026-12-09**:

### 2.1 Verificación de Fases 1–22 (`v2.0.0 → v5.0.0`)

| Fase Legacy | Versión | Declarado | Veredicto Forense Real | Evidencia Exacta en Código (`file:line`) | Cierre en Nuevo Roadmap |
|---|---|---|---|---|---|
| **FASE 1** | v2.0.0 | ✅ | 🟡 **Con Deuda / Regresión** | `SecurityHeaders.php` ✅; pero `ThrottleRequestsWithRetryAfter` corre pre-auth + regex `'/'` (`PERF-05`), `HasEncryptedAttributes` tiene 0 usos (`SEC-16`), `AuditObserver` usa `md5(time())` y guard `web` (`SEC-20`). | FASES 51, 53, 54 |
| **FASE 2** | v2.0.0 | ✅ | 🟠 **Parcial** | `HealthCheckController` y `MetricsController` existen, pero `HealthCheckController:146` crashea 500 con Sanctum, `/api/metrics` tiene `throttle:reports` (5/min), `DB::getQueryLog() === 0` y `RequestMetricsMiddleware` tiene lector muerto + explosión de cardinalidad (`PERF-11`). | FASE 54 |
| **FASE 3** | v2.3.0 | ✅ | 🟡 **Con Deuda** | Relaciones y suites base creadas, pero `MetricsControllerTest:59,69` acepta `500`/`503` y `200` sin autenticar (`QA-04`). | FASE 55 |
| **FASE 4** | v2.2.0 | ✅ | 🔴 **Neutralizada (Teatro QA)** | PHPStan Level 8 reporta 0 errores **únicamente** por 42 supresiones comodín en `phpstan.neon:68-114` que anulan Niveles 0–8 (`QA-01`). | FASE 55 |
| **FASE 5** | v2.2.0 | ✅ | 🟠 **Parcial** | `CacheWarmupCommand` escribe 40,000+ claves `catalog:*` que **0 archivos leen** (`PERF-04`); persisten 10 API Resources con trampas N+1 (`PERF-08`). | FASES 51, 57 |
| **FASE 6** | v2.2.0 | ✅ | ✅ **Superada (Retirada)** | Infraestructura CQRS introducida aquí y retirada limpiamente como dead code en `FASE 13` (`app/CQRS/` no existe). | — |
| **Sprint 7.1** | v2.4.0 | ✅ | 🟡 **Con Deuda** | Limpieza parcial realizada; hoy subsisten `61/76` DTOs muertos (80.3%) y `UserFactory` roto (`API-03`, `DB-07`). | FASES 53, 57 |
| **Sprint 7.2** | v2.4.0 | ✅ | 🟡 **Con Deuda** | Suites creadas, pero `FinancialModuleTest:99` acepta `[200, 201, 422]` para asientos desbalanceados (`QA-04`) y corre solo en SQLite (`QA-05`). | FASE 55 |
| **FASE 8** | v2.5.0 | ✅ | ✅ **Verificada** | Los 6 módulos base migrados a Services existen y funcionan como base de la capa de servicios. | — |
| **FASE 9** | v2.6.0 | ✅ | ✅ **Verificada** | Unit tests iniciales de servicios existen (`tests/Unit/` cuenta hoy con 73 archivos / 15,635 LOC). | — |
| **FASE 10** | v2.7.0 | ✅ | 🟡 **Superada / Con Deuda** | CQRS fue retirado en Fase 13; `phpstan-baseline.neon` quedó vacío a costa de trasladar supresiones comodín a `phpstan.neon` (`QA-01`). | FASE 55 |
| **FASE 11** | v2.8.0 | ✅ | 🟡 **Con Deuda** | Tests pre-existentes estabilizados, pero Hacienda FE mantiene defectos P0 en `ClaveNumericaGenerator`, `XadesEpesSigner`, `XmlComprobanteBuilder` y `FirmaDigitalService` (`DOM-01`–`DOM-04`). | FASE 47 |
| **FASE 12** | v2.9.0 | ✅ | 🟡 **Con Deuda** | `0` anotaciones `@test`/`@dataProvider` docblock verificadas ✅; sin embargo `.phpunit.result.cache` reporta `1,779` tests con estado `8` (deprecaciones PHPUnit 11) y 2 bugs FE persisten. | FASES 47, 55 |
| **FASE 13** | v3.0.0 | ✅ | 🟡 **Con Deuda** | `13.1` CQRS eliminado ✅ (`app/CQRS/` inexistente). `13.2` ~7 factories siguen desalineadas y 16 modelos carecen de factory (5 con `use HasFactory` roto, `DB-07`, `QA-04`). | FASES 48, 55 |
| **FASE 14** | v3.1.0 | ✅ | 🟡 **Con Deuda** | Los 21 Feature test files existen ✅, pero persisten brechas críticas en IA (0 tests), Transporte Self-Service (0), Reservas (0), Stripe Webhook (0) y `MultiTenantIsolationTest` solo prueba 2/57 modelos (`QA-03`). | FASE 55 |
| **FASE 14.5** | v3.1.1 | ✅ | 🟠 **Parcial** | `$hidden`, contraseña fuerte y `SESSION_ENCRYPT=true` ✅. **No completado:** `14.5.2` limpieza de historial Git (`BFG`/`git-filter-repo`) quedó pendiente y luego se commitearon contraseñas en `2026_06_15`/`2026_06_16`/`.env.testing`/`init.sql` (`SEC-08`); `HasCacheableQueries` falla en `auth.apikey` (`PERF-04`). | FASES 46, 51 |
| **FASE 15** | v3.2.0 | ✅ | 🟠 **Parcial** | `0` `throw new \Exception()` en `app/Services/` ✅ y 15 excepciones de dominio creadas (3 sin uso). **Incompleto:** `15.3` `bootstrap/app.php` solo renderiza `DomainException`; `15.5` solo **17/109** controladores usan `ApiResponse`, existen **5 formatos de paginación** y **36 controladores** tragan `\Exception` (`API-04`). | FASES 52, 53 |
| **FASE 16** | v3.3.0 | ✅ | 🟡 **Con Deuda** | `BaseService` existe ✅ (aunque `applyOrdering()` es vulnerable a SQLi, `SEC-15`); 20 Services creados, pero `61/76` DTOs son código muerto y aún faltan Services en 24 controladores de negocio (`API-03`). | FASE 53 |
| **FASE 17** | v3.0.1 | ✅ | 🔴 **Regresión / No Completada** | `17.3` `SecurityHeaders` ✅. **NO cumplido:** `17.1` `config/l5-swagger.php:79-84` tiene `'middleware' => ['api' => [], 'docs' => []]` — **Swagger es público sin `auth:sanctum` en producción**; `17.2` existen credenciales hardcoded en migraciones/seeders/scripts (`SEC-08`); `17.4` 35 rutas carecen de `throttle:` y `ThrottleRequestsWithRetryAfter` tiene regex roto (`PERF-05`). | FASES 44, 46, 51 |
| **FASE 18** | v4.0.0 | ✅ | 🔴 **Fantasma (No Implementada)** | Reclamó `18.1` `/api/v1` y `/api/v2`, `18.2` `Controllers/Api/V2/`, `18.3` Resources v2, `18.4` header `application/vnd.senselab.v2+json`, `18.6` Swagger dual v1/v2. **Verificación en código:** **0 archivos `*v2*`**, **0 referencias a `vnd.senselab` o `/v2/`** en todo el repo; solo existe `SunsetMonitorMiddleware` sin políticas activas y 4 esquemas inconexos (`/api`, `/api/v1`, `/api/v5`, `/api/auth/v5`, `API-04`). | FASE 52 |
| **FASE 18.5** | v3.2.1 | ✅ | 🟡 **Con Deuda** | `MasterDataSeeder`/`DemoDataSeeder` ✅, `MigrationRollbackTest` ✅ (en SQLite) y k6 scripts existen ✅. **Deuda:** `18.5.1` usó `decimal(10,2)` que desborda en ₡99.99M (`DB-03`); rollback real falla en MySQL (`2025_11_24_120000:101`) y PG (`DB-02`); `k6-config.js:12` usa password equivocado y no corre en CI (`QA-04`). | FASES 48, 55 |
| **FASE 19** | v4.1.0 | ✅ | 🟠 **Parcial** | Infection, k6, Pact Consumer y `HaciendaSandboxE2ETest` existen. **Incompleto:** `19.2` Pact Provider llama a `/pact/provider-states` (**ruta inexistente**) y no corre en CI; `19.3` Infection excluye `Services/AI`, solo corre Unit y fija `--min-msi=0` en PRs; `19.4` CI jamás corre tests en MySQL/PG, 0 actions fijadas a SHA y `trivy-action@master` (`QA-02`, `QA-04`, `OPS-02`). | FASES 46, 55 |
| **FASE 19.7** | v4.1.0 | ✅ | 🟡 **Con Deuda** | Observers vacíos eliminados ✅, `DataRetentionPolicyFactory`/`GdprDeletionRequestFactory` creadas ✅. **Deuda:** PHPStan 0 errores depende de comodines (`QA-01`) y la mayoría de los 17 DTOs nuevos nunca fueron cableados (80.3% dead code, `API-03`). | FASES 53, 55 |
| **FASE 20** | v4.2.0 | ✅ | 🟡 **Con Deuda** | Modelo `Webhook`/`WebhookLog`, 5 eventos y `DeliverWebhookJob` HMAC existen ✅. **Crítico:** `DeliverWebhookJob` sigue redirects 307 guardando 2,000 bytes internos + SSRF IPv4-only (`SEC-06`), `Webhook.secret` en texto plano (`SEC-16`), `DispatchWebhookListener` síncrono dentro de `DB::transaction()` (`PERF-12`), falta `NotTenantAware` (`PERF-02`). | FASES 45, 51, 53 |
| **FASE 21** | v4.3.0 | ✅ | 🟡 **Con Deuda** | `ReportingService`, `DashboardService`, `ReportExportService`, `ReporteProgramado` existen ✅. **Crítico:** `ReportExportService` colisiona nombres entre tenants (`PERF-10`), `ReportingService::invalidarCache()` nunca invalida por desajuste de clave (`PERF-04`), `DispatchScheduledReportsJob` falla bajo Spatie + `retry_after=90 < 600` (`PERF-02`/`PERF-03`). | FASE 51 |
| **FASE 22** | v5.0.0 | ✅ | 🔴 **Fantasma (4 de 6 Ítems Inexistentes)** | Reclamó `22.1` Repository Pattern (**0 archivos**), `22.2` Read Replicas (`UseReadReplica` **0 usos**, rompe `sticky`, `config/database.php` abre 2× PDO, `DB-10`/`PERF-07`), `22.3` **Laravel Horizon** (**NO instalado en `composer.json`**), `22.4` ETags (elimina `SecurityHeaders` en `304`, `PERF-04`), `22.5` Database Partitioning (**0 `PARTITION BY`**), `22.6` GraphQL Lighthouse (**NO instalado**), `DT-8` OpenTelemetry (**`open-telemetry/sdk` NO instalado**). | FASES 48, 51, 54, 57 |

### 2.2 Verificación de Fases 23–43 (`v5.2.0 → v5.6.1`) y Deuda Técnica `DT-1`–`DT-11`

| Fase Legacy | Versión | Declarado | Veredicto Forense Real | Evidencia Exacta en Código (`file:line`) | Cierre en Nuevo Roadmap |
|---|---|---|---|---|---|
| **FASE 23** | v5.2.0 | ✅ | 🟡 **Regresión (56 CVEs)** | Parches aplicados en ago 2026 quedaron superados: hoy existen **33 CVEs en Composer** (`laravel/framework v12.70.2`, `symfony/* v7.4.22`) y **23 CVEs en pnpm** (`tar@7.5.22` vía `surge`, `OPS-05`). | FASE 46 |
| **FASE 24** | v5.2.1 | ✅ | 🟡 **Con Deuda** | Caddy/Cloudflare/SSO operativos, pero `Caddyfile.production:93-115` omite `@internal_only` y proxya dominios custom a Vite `:5173` (`SEC-12`, `OPS-04`). | FASE 45 |
| **FASE 25** | v5.3.0 | 🚀 Planif. | 🟠 **Parcial** | `TrustCloudflareProxy` y `scripts/pm2_auto_healer.sh` existen ✅. **Roto:** `25.4` proxya a Horizon/Reverb inexistentes; `25.5` `tenant:migrate-all --parallel` ejecuta migraciones concurrentes contra **la misma BD compartida** porque `SwitchTenantDatabaseTask` está comentado (`PERF-12`). | FASES 51, 57 |
| **FASE 25.5** | v5.3.2 | ✅ | 🟠 **Parcial (`25.11` Pendiente)** | `TenantApiKeyService`, `SystemInfoController`, `TenantPortalService`, `export_ts_contracts.mjs` y guard `bcmath` existen ✅. **Pendiente/Roto:** **`25.11` quedó explícitamente `⏳ Pendiente en Host`**; `Dockerfile.frankenphp` activa worker mode sin Octane y como `root` (`PERF-01`/`OPS-01`); `TenantSubscriptionController` retiene bypass simulado Enterprise + header `X-Senselab-Tenant-Id` (`SEC-11`). | FASES 44, 45, 57 |
| **FASE 26** | v5.4.0 | ✅ | 🔴 **26.1 Inexistente; 26.2–26.4 con Bugs P0** | **`26.1` NO EXISTE:** `0` ocurrencias de `10.67`, `26.67`, `37.34` o `sicere` en `app/` (`DOM-12`). `26.2` `OrdenCompraService` sin locks + `producto_id` duplicado recibe 200% (`DOM-10`). `26.3` D-104 toma crédito IVA ilegal de OCs sin conversión FX (`DOM-07`). `26.4` `ConciliacionBancariaService` se auto-concilia e infla `1250,50` 100× (`DOM-08`). | FASES 49, 50, 56 |
| **FASE 27** | v5.4.1 | ✅ | 🟡 **Con Deuda** | Fix de `inventario_productos` + 11 FormRequests realizados ✅. **Deuda:** `Entrada/SalidaInventarioService` sin lock de header + cross-tenant `Producto` update (`DOM-09`), `2025_11_24_120000` rompe rollback en MySQL y falla en PG (`DB-02`), PHPStan 0 errores por comodines (`QA-01`). | FASES 48, 50, 55 |
| **FASE 28** | v5.4.2 | ✅ | 🟡 **Con Deuda** | `QueueObservabilityController` y `transport:release-expired-holds` existen ✅. **Deuda:** `Hacienda/*Job` caen en cola `default`, `retry_after=90 < 120..600`, `0/10` jobs con `NotTenantAware`, `docker-compose.yml` usa `CACHE_DRIVER` en web y Redis `allkeys-lru` compartido (`PERF-02`–`PERF-06`). | FASE 51 |
| **FASE 29** | v5.4.3 | ✅ | 🟠 **Parcial** | `cajas.empresa_id`, `HorarioRuta`, 9 FormRequests y `0` `@OA\` legacy ✅. **Incompleto:** `BelongsToTenant` bypasseable (`SEC-02`), `FeOAuthToken`/`AuditLog`/`Gdpr`/`DataRetentionPolicy`/`NominaEmpleado` sin tenant, `176` ops OpenAPI fantasma (`API-02`), bypass Enterprise aún vivo en `upgradeSubscription()` (`SEC-11`). | FASES 44, 45, 52 |
| **FASE 30** | v5.4.4 | ✅ | ✅ **Verificada (con deuda QA)** | 21 rutas restauradas, `ClienteService`/`ProveedorService` corregidos y guard `ext-ffi` en Pact aplicados ✅ (Pact Provider sigue sin endpoint `/pact/provider-states`, `QA-04`). | FASE 55 |
| **FASE 31** | v5.4.5 | ✅ | 🟡 **Con Deuda** | 39 métodos y 6 Services creados ✅ (`CoreRoutesAndAiIntegrityTest` verifica resolución de clase/método). **Deuda:** no detectó 11 rutas con implicit model binding roto, 2 rutas sombreadas ni `por-vencer/list` → `vencidas()` (`API-01`–`API-03`). | FASE 52 |
| **FASE 32** | v5.4.6 | ✅ | ✅ **Verificada** | Los 9 controladores migraron sus transacciones a Services y FormRequests ✅. | — |
| **FASE 33** | v5.4.7 | ✅ | 🟠 **Parcial** | `0` `DB::beginTransaction()` y `0` `$request->validate()` en controladores ✅. **Falso 100% Regla 2:** permanecen **15 `Validator::make()` inline** en `Api/V1/AI/`, **24 controladores de negocio sin Service**, **26 híbridos** y `18` llamadas `DB::` directas (`API-03`). | FASE 53 |
| **FASE 34** | v5.4.8 | ✅ | ✅ **Verificada** | 8 suites Feature, 4 grupos de rutas montados y fix `BinaryFileResponse` en middlewares verificados en código ✅. | — |
| **FASE 35** | v5.4.9 | ✅ | 🟡 **Con Deuda Crítica RBAC** | `PermisosSeeder` (378) y `RbacConsistencyTest` existen ✅. **Crítico:** sincronizó los 378 permisos a `Administrador` (escalada SSO → `Super Administrador`, `SEC-03`), omitió 84 rutas sin middleware/authorize + 11 `apiResource` `OR` (`SEC-13`), faltan 8 slugs ingleses de `compliance.php`/`HealthCheck` (`SEC-18`). | FASES 44, 53, 54 |
| **FASE 36** | v5.4.10 | ✅ | ✅ **Verificada** | 81/81 Policies registradas en `AuthServiceProvider` ✅ y fixes Carbon 3 / `creado_en` aplicados ✅ (pendiente `AuditoriaActividadController:217-231` `(clone $query)` en MySQL `ONLY_FULL_GROUP_BY`, `QA-05`). | FASE 55 |
| **FASE 37** | v5.4.11 | ✅ | 🟡 **Con Deuda** | 26 Resources corregidos ✅. **Pendiente:** quedaron 2 crashes SQL en `PredictionService.php:585` (`dv.subtotal` → `subtotal_linea`) y `OCRService.php:184` (`num_identificacion` → `numero_identificacion`) (`DOM-15`). | FASE 53 |
| **FASE 38** | v5.4.12 | ✅ | ✅ **Verificada (SQLite)** | 5 reportes de `ChatbotService` corregidos ✅ (restan filtros `eliminado`/`anulada` y guard `$empresaId !== null` en `DOM-15` y certificación real en MySQL `QA-05`). | FASES 53, 55 |
| **FASE 39** | v5.5.0 | ✅ | 🟡 **Con Deuda** | `CostaRicaPublicApiService`, 7 endpoints `/api/cr/*`, `cr:sync-exchange-rate` y tests `Http::fake()` existen ✅. **Deuda:** `forzarRefresco` borra caché antes del fetch, exoneraciones fail-open sin `fechaVencimiento`, sin circuit breaker (`DOM-14`). | FASE 56 |
| **FASE 40** | v5.5.1 | ✅ | ✅ **Verificada** | Validación de exoneraciones, enriquecimiento Hacienda de clientes/proveedores, autohidratación CAByS y estimador RECOPE `bcmath` implementados y cubiertos ✅. | — |
| **FASE 41** | v5.5.2 | ✅ | 🟡 **Con Deuda** | `AresepTransportService`, `BccrIndicadoresService` (`LIBXML_NONET` ✅) y 5 endpoints existen ✅. **Deuda:** token BCCR en GET query string, `AresepTransportService::parseFloat()` 100× en `,dd` y match arbitrario `[0]` (`DOM-14`). | FASE 56 |
| **FASE 42** | v5.6.0 | ✅ | 🟡 **Con Deuda** | `Controller.php` `#[OA\Info]`, disco `'private'`, 6 Resources y `PlanillaCcssService` (CRUD) aplicados ✅. **Deuda:** `SentryService:69` `TypeError`, `HasEncryptedAttributes` sigue con 0 usos, `FeCertificadoDigitalController` desmontado sin rutas (`API-02`), `PeriodoNominaService::procesar()` sigue stub (`DOM-12`). | FASES 52, 54, 56 |
| **FASE 43** | v5.6.1 | ✅ | 🟠 **Parcial** | Varios enlaces de `README.md` corregidos ✅. **Pendiente:** persisten **15 discrepancias mayores** en docs (conteos 88 vs 110, 68 vs 378, paquetes fantasma, 186 env vars faltantes, `AGPL-3.0` vs `MIT`, 3 dominios, `public/docs/api-docs.json` v1.0.0, `DOC-01`). | FASES 52, 57 |
| **DT-1..DT-11** | Varios | ✅ | 🟠 **Parcial** | `DT-2`, `DT-3`, `DT-5`, `DT-6`, `DT-7`, `DT-9` ✅. **No cerrados:** `DT-1` (`ModeloBus` sigue con `$timestamps = false`), `DT-4` (`decimal(10,2)` desborda en CRC), `DT-8` (OpenTelemetry sin SDK), `DT-10` (10 Resources con N+1), `DT-11` (`LogRequest` corre pre-auth con `empresa_id = null`). | FASES 48, 54, 57 |

---

## 3. Mapa Maestro de las 14 Nuevas Fases (`FASES 44–57`)

| Fase | Release | Prioridad | Nombre de la Fase | Horas | Depende de | IDs de Auditoría Cerrados | Nota Proyectada |
|---|---|---|---|:---:|---|---|---:|
| **FASE 44** | `v5.7.0` | ✅ Cerrada | Blindaje de Identidad, OAuth/SSO, RBAC, Swagger Auth y Anti-Fraude | 16 h | — | `SEC-01`, `SEC-03`, `SEC-04`, `SEC-05`, `SEC-11`, `SEC-14`, `SEC-19`, `F17.1` | 6.2 / 10 |
| **FASE 45** | `v5.7.0` | ✅ Cerrada | Cierre Multi-Tenancy (Regla 1), SSRF Cero-Bypass y Perímetro Caddy/CF | 16 h | FASE 44 | `SEC-02`, `SEC-06`, `SEC-12`, `DOM-15 [SSRF/LFI]`, `PERF-01 [hotfix]` | 6.8 / 10 |
| **FASE 46** | `v5.7.0` | ✅ Cerrada | Supply Chain (86 CVEs → 0), Secretos, `.dockerignore` y Deploy Seguro | 12 h | — | `SEC-08`, `OPS-01`, `OPS-02`, `OPS-05`, `F14.5.2`, `F23` | **7.2 / 10** |
| **FASE 47** | `v5.8.0` | ✅ Cerrada | Rescate Integral de Facturación Electrónica Hacienda v4.4 y XAdES-EPES | 30 h | FASE 45 | `DOM-01`, `DOM-02`, `DOM-03`, `DOM-04`, `DB-01`, `DB-08` | 7.6 / 10 |
| **FASE 48** | `v5.8.0` | ✅ Cerrada | Migración Maestra BD: Precisión CRC `18,2`, FKs `RESTRICT` y Traits Core | 22 h | FASE 47 | `DB-02`, `DB-03`, `DB-04`, `DB-05`, `DB-06`, `DB-07`, `DB-09`, `DB-10`, `DT-1` | 7.9 / 10 |
| **FASE 49** | `v5.8.0` | ✅ Cerrada | Integridad Contable, CxC/CxP, Declaraciones D-104/D-151 y Bancos | 22 h | FASE 48 | `DOM-05`, `DOM-06`, `DOM-07`, `DOM-08` | 8.1 / 10 |
| **FASE 50** | `v5.8.0` | ✅ Cerrada | Orquestación Atómica de Inventario, Compras B2B, Ventas y Saldos Bancarios | 16 h | FASE 48 | `DOM-09`, `DOM-10`, `DOM-11`, `SEC-10`, `PERF-09 [locks/float]` | **8.3 / 10** |
| **FASE 51** | `v5.9.0` | ✅ Cerrada | Colas Multi-Tenant, Redis Dual, Caché Seguro y Rate Limiting Post-Auth | 22 h | FASE 45 | `PERF-02`, `PERF-03`, `PERF-04`, `PERF-05`, `PERF-06`, `PERF-10`, `PERF-12`, `SEC-17` | 8.6 / 10 |
| **FASE 52** | `v5.9.0` | ✅ Cerrada | Cero Rutas Rotas, Contratos OpenAPI/TS 0-Ghost y Estandarización REST | 18 h | FASE 47 | `API-01`, `API-02`, `API-04`, `F15.5`, `F18`, `F29`, `F43` | 8.8 / 10 |
| **FASE 53** | `v5.9.0` | ✅ Cerrada | Cierre Real Regla 2 (Services), RBAC 100%, Cifrado en Reposo e IA Segura | 24 h | FASES 44, 52 | `API-03`, `SEC-09`, `SEC-13`, `SEC-15`, `SEC-16`, `SEC-21`, `DOM-15`, `F16/33` | 8.9 / 10 |
| **FASE 54** | `v5.9.0` | ✅ Cerrada | Gobernanza Legal GDPR vs. CNPT (5 Años), `AuditLog` Tenant y Observabilidad | 14 h | FASE 51 | `SEC-07`, `SEC-18`, `SEC-20`, `DOM-16`, `PERF-11`, `DT-8/11` | **9.0 / 10** |
| **FASE 55** | `v5.10.0` | ✅ Cerrada | PHPStan Nivel 8 Honesto, CI MySQL 8/PG y Cobertura Crítica Sin Tautologías | 32 h | FASES 46–54 | `QA-01`, `QA-02`, `QA-03`, `QA-04`, `QA-05`, `F19.2` | 9.2 / 10 |
| **FASE 56** | `v5.10.0` | ✅ Cerrada | Motor Regulatorio Planilla/CCSS CR, Transporte Blindado y APIs Públicas CR | 24 h | FASES 48, 50 | `DOM-12`, `DOM-13`, `DOM-14`, `F26.1` | **9.3 / 10** |
| **FASE 57** | `v6.0.0` | ✅ Cerrada | FrankenPHP/Octane Real, Kubernetes Hardened, 0 N+1, Git Limpio y Docs GA | 34 h | FASES 51–56 | `PERF-01`, `PERF-07`, `PERF-08`, `PERF-09`, `OPS-03`, `OPS-04`, `DOC-01`, `F22`, `F25.11` | **9.6 / 10** |
| | | | **TOTAL ROADMAP `v5.7.0 → v6.0.0`** | **~302 h** | | **74/74 Grupos de Auditoría + 100% Brechas Legacy** | **🏆 GA** |

---

## 4. Bloque 1 — Release `v5.7.0`: Contención de Seguridad, Multi-Tenancy y Supply Chain (`FASES 44–46`)

> **Meta del Release (`v5.7.0` · Días 1–5 · ~44 horas):** Cerrar el **100% de vulnerabilidades de toma de cuenta, fuga cross-tenant, SSRF, fraude de negocio, secretos en Docker/CI y 56 CVEs activos**. Bloqueante obligatorio antes de abrir tráfico productivo.

---

### ✅ FASE 44 — Blindaje de Identidad, OAuth/SSO, RBAC, Swagger Auth y Anti-Fraude (`v5.7.0` — COMPLETADA 2026-12-11)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `16 h` · **Depende de:** Ninguna
- **IDs cerrados:** `SEC-01`, `SEC-03`, `SEC-04`, `SEC-05`, `SEC-11`, `SEC-14`, `SEC-19`, `FASE 17.1`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 2 (Service Layer), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [x] **44.1 Verificación Criptográfica Apple Sign-In (`SEC-01`):** Extraer `App\Services\Auth\AppleOAuthService` e inyectarlo en `app/Http/Controllers/API/AppleAuthController.php:76-99`; verificar firma RS256 contra JWKS oficial de Apple (`https://appleid.apple.com/auth/keys`, cacheado 1 h) usando `firebase/php-jwt`; validar estrictamente `iss === 'https://appleid.apple.com'`, `aud === config('services.apple.client_id')`, `exp` y `email_verified === true`; eliminar el `base64_decode` directo del JWT.
- [x] **44.2 Cierre de Open Redirect OAuth, Intercambio Opaco y MFA en SSO (`SEC-05`, `SEC-19`):** Extraer `App\Services\Auth\OAuthProvisioningService` transaccional compartido por `GoogleAuthController.php:34-187` y `AppleAuthController.php:33-195`; validar `redirect_origin` estrictamente contra `config('cors.allowed_origins')` (`https://` obligatorio en prod); reemplazar `?token=<bearer>` en URL por un código opaco de un solo uso (TTL 60 s, SHA-256 en Redis) canjeable en `POST /api/auth/oauth/exchange`; exigir reto MFA (`MfaService::isEnabled()`) y validar `$usuario->empresa?->activo` tanto en SSO como en `AuthService.php:34-43` y `MfaChallengeService::resolve()`; proteger `AuthController::logout()` (`L164`) contra `TransientToken`.
- [x] **44.3 Segregación RBAC Plataforma vs. Tenant y Anti-Escalada (`SEC-03`):** Separar en `database/seeders/RolesSeeder.php:73-76` los permisos de plataforma (`Super Administrador`) de los permisos de tenant (`Administrador`: retirar `crear/editar/eliminar-roles`, `crear/editar/eliminar-permisos`, `ver/crear/editar/eliminar-empresas`, compliance global); restringir escritura en `RolPolicy` y `PermisoPolicy` únicamente a `Super Administrador`; exigir en `RolUsuarioService.php:43-61` y `UsuarioService.php:110-116` validación `Usuario::where('empresa_id', $actor->empresa_id)->findOrFail()`, prohibición de asignar `Super Administrador` si el actor no lo es, e invalidación inmediata `$usuario->clearPermissionCache()`.
- [x] **44.4 Cierre de Fraude en Transporte Self-Service y Seat Holding (`SEC-04`, `SEC-14`):** Retirar `POST /api/v1/transport/tickets/verify-failed-booking` del grupo público en `routes/api/transporte.php:103-111` (exigir `auth:sanctum` + `permission:editar-rutas` y verificación real server-to-server contra pasarela; eliminar `$estadoCobro = 'confirmado'` hardcodeado en `TransportSelfServiceTicketService.php:308` y fallback `empresa_id = 1` en `L311`); en `changeTrip()` eliminar `horas_minimas_anticipacion` de `ChangeTripRequest.php:25`, quitar `orWhere('id', $codigoBoleto)` (`L58`), exigir `$newTrip->empresa_id === $ticket->empresa_id` (`L102`) y emitir `'PendientePago'` cuando `$diferencia > 0`; en `TransportTripSeatController.php:102,160` eliminar `$validated['user_id']` (usar únicamente `auth('sanctum')->id()`); exigir `token_bloqueo` criptográfico en `TransportSeatHoldingService::releaseSeat()` (`L325-336`) y limitar a máx. 6 asientos activos por sesión/IP por viaje.
- [x] **44.5 Cierre de Bypass Billing/Enterprise y `X-Senselab-Tenant-Id` (`SEC-11`):** Eliminar lectura del header `X-Senselab-Tenant-Id` en `TenantSubscriptionController.php:119-123` (derivar siempre desde `$user->empresa_id`); eliminar el bypass simulado Enterprise (`L27-28, L443-464`) respondiendo `503` si falta `STRIPE_SECRET` fuera de `local`/`testing`; actualizar plan local a `'active'` solo cuando Stripe confirme pago o vía webhook firmado; exigir `STRIPE_WEBHOOK_SECRET` en todo entorno no-`local`/`testing` y usar `Subscription::withoutGlobalScopes()` en `handleStripeWebhook()`; exigir `$subscription->status === 'active'` en `EnforceTenantPlanLimits.php:59` y operación atómica `Cache::lock` / `DB::increment` en `ai_queries_count_current_month`.
- [x] **44.6 Protección de Swagger en Producción (`FASE 17.1` pendiente):** Configurar `config/l5-swagger.php:79-84` para aplicar `auth:sanctum` (o entorno condicional `APP_ENV === 'production' ? ['auth:sanctum'] : []`) en `'api'` y `'docs'`.

#### Criterios de Aceptación (Definition of Done)
- `php artisan test --filter="AppleAuth|GoogleAuth|MfaAuth|RbacEscalation|TransportFraud|SaaSBilling"` 100% en verde con aserciones estrictas (0 `[200, 422]`).
- Un JWT sin firma enviado a `POST /api/apple/callback` retorna `401`; `?redirect_origin=https://evil.example` retorna `422`.
- Un usuario recién registrado por Google SSO recibe `403` al intentar `POST /api/permisos`, `PUT /api/roles/1` o `POST /api/usuarios/{id}/roles` con `Super Administrador`.
- `POST /api/v1/transport/tickets/verify-failed-booking` sin credenciales retorna `401`.
- `GET /api/documentation` en `APP_ENV=production` sin token retorna `401`.

---

### ✅ FASE 45 — Cierre Multi-Tenancy (Regla 1), SSRF Cero-Bypass y Perímetro Caddy/Cloudflare (`v5.7.0` — COMPLETADA 2026-12-11)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `16 h` · **Depende de:** FASE 44
- **IDs cerrados:** `SEC-02`, `SEC-06`, `SEC-12`, `DOM-15 [SSRF/LFI]`, `PERF-01 [Hotfix worker]`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy)

#### Tareas de Implementación
- [x] **45.1 Endurecimiento Definitivo de `BelongsToTenant` y 23 FormRequests (`SEC-02`):** Reescribir `app/Traits/BelongsToTenant.php:12-29` para: (a) calificar columna con `$builder->qualifyColumn('empresa_id')`, (b) fallar cerrado `whereRaw('1 = 0')` en contexto HTTP cuando `resolveTenantId() === null`, (c) **sobrescribir siempre** `$model->setAttribute('empresa_id', $tenantId)` en `creating`, (d) lanzar `MultiTenancyException` si `$model->isDirty('empresa_id')` en `updating`. Removido `'empresa_id'` de los **23 FormRequests** y de `$fillable` en los **55 modelos `BelongsToTenant`** (con `createForTenant()`/`createWithTenant()` para CLI/servicios internos y `Rule::exists()->where('empresa_id', ...)` en FKs de negocio).
- [x] **45.2 Aislamiento de `HeaderSubdomainTenantFinder` y `AuthenticateApiKey` (`SEC-19`):** Agregado `->where('activo', true)` + caché 60 s en `HeaderSubdomainTenantFinder::locateTenant()`; envuelto `AuthenticateApiKey::handle()` en `try { return $next($request); } finally { Empresa::forgetCurrent(); }`.
- [x] **45.3 Blindaje Total Anti-SSRF en Webhooks Core y Portal (`SEC-06`):** Creado `App\Services\Http\SafeWebhookHttpClient` (allowlist de esquema/puerto, resolución completa `DNS_A` + `DNS_AAAA`, bloqueo CIDR exacto incluyendo CGNAT `100.64.0.0/10`, ULA `fc00::/7`, link-local `fe80::/10` e IPv4-mapped `::ffff:0:0/96`, `CURLOPT_RESOLVE` pinning, `withoutRedirecting()` y sanitización de cuerpos no-2xx); unificado `ValidateWebhookUrlRule`, `Store/UpdateTenantWebhookRequest`, `DeliverWebhookJob` y `WebhookService::probar()`.
- [x] **45.4 Cierre de SSRF y Lectura de Archivos Locales (LFI) en Servicios IA (`DOM-15`):** Eliminada descarga `Http::get($url)` y `file_exists()`/`file_get_contents()` arbitrarios en `GeminiService`, `OpenAIService` y `OCRService`; confinamiento estricto a `UploadedFile` o rutas relativas dentro de `Storage::disk('private')` sin `..`; API key de Gemini movida de `?key=` a header `x-goog-api-key`.
- [x] **45.5 Perímetro Caddy `:443`, `TrustCloudflareProxy` y Hotfix `Dockerfile.frankenphp` (`SEC-12`, `PERF-01`):** Añadido snippet `senselab_perimeter_security` (`@internal_only` + strip `CF-Connecting-IP`/`CF-Visitor`/`CF-Ray` fuera de CIDRs Cloudflare) en `api.scisenselab.com` y `:443`, eliminado Vite `:5173`, alineado `on_demand_tls.ask` al listener loopback `127.0.0.1:8000` con `CADDY_ASK_TOKEN`; preservado `ORIG_REMOTE_ADDR` en `TrustCloudflareProxy`, validado peer original + anti-spoofing CF en `ProtectMetricsEndpoint` y `CADDY_ASK_TOKEN` obligatorio fail-closed (`503`/`403`) en `TenantDomainController::caddyAsk()`; `Dockerfile.frankenphp` migrado a usuario `laravel` no-root en modo clásico (Decisión D2).

#### Criterios de Aceptación (Definition of Done)
- Suite `TenantSpoofingAndSsrfTest` verifica: (a) `POST`/`PUT` con `empresa_id` ajeno ignora/rechaza el valor, (b) `http://169.254.169.254`, `http://[::ffff:127.0.0.1]`, redirects `307` hacia `127.0.0.1` y rutas `.env` en OCR son bloqueados con `422`/`DomainException`, (c) `CF-Connecting-IP: 127.0.0.1` desde fuera de rangos Cloudflare no accede a `/api/metrics` ni `/api/internal/caddy/ask`.
- `Dockerfile.frankenphp` arranca como usuario no-root (`whoami != root`) y responde `200` en `/api/health/live` sin crash-loop.

---

### ✅ FASE 46 — Supply Chain (86 CVEs → 0), Secretos, `.dockerignore` y Deploy Seguro (`v5.7.0` — COMPLETADA 2026-12-11)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `12 h` · **Depende de:** Ninguna (ejecutable en paralelo con FASE 44–45)
- **IDs cerrados:** `SEC-08`, `OPS-01`, `OPS-02`, `OPS-05`, `FASE 14.5.2`, `FASE 23`

#### Tareas de Implementación
- [x] **46.1 Remediación de CVEs Activos y Extensiones PHP (`OPS-05`):**
  - [x] *Completado anticipadamente en `v5.6.2` (2026-12-11):* Actualizados `laravel/framework` (`v12.77.0`), `robrichards/xmlseclibs` (`4.0.2` + hardening `FirmaDigitalService::verificarFirma() === 1`), `darkaonline/l5-swagger` (`10.1.0`), `symfony/*` (`v7.4.26` / `filesystem 8.2.1`), `guzzlehttp/guzzle` (`7.18.0`), `phpseclib` (`3.0.59`), `league/commonmark` (`2.10.12`), `nesbot/carbon` (`3.15.2`); retirado el paquete abandonado `doctrine/annotations`; eliminados `surge@0.27.3` y override `tar` en `package.json` (**`86 advisories → 0`**).
  - [x] Declaradas extensiones PHP obligatorias en `composer.json` (`ext-bcmath`, `ext-openssl`, `ext-dom`, `ext-simplexml`, `ext-libxml`, `ext-pdo`, `ext-mbstring`) y sincronizado `composer.lock` (`composer audit --locked` = **0 advisories**, `pnpm audit` = **0 vulnerabilities**).
- [x] **46.2 Blindaje de `.dockerignore` y `Dockerfile` (`OPS-01`):** Endurecido `.dockerignore` bloqueando secretos/certificados/dumps/docs/tests; fijados digests SHA-256 inmutables en `Dockerfile` y `Dockerfile.frankenphp`, purgados `git` y paquetes `*-dev` del stage final, y código solo-lectura (`root:laravel` 755) con escritura exclusiva en `storage/` y `bootstrap/cache/`. Verificado en build real de `Dockerfile.frankenphp` (`whoami === laravel`, `0` archivos `.env`/`.pem`/`.p12`).
- [x] **46.3 Erradicación de Secretos en Código/Migraciones y CLI Seguro (`SEC-08`, `FASE 14.5.2`):** Neutralizadas `2026_06_15_000000_reset_admin_passwords.php` y `2026_06_16_000000_align_production_founder_emails.php` a no-op documentados; creado `php artisan senselab:admin-reset-password` (`AdminResetPasswordCommand`) con validación fuerte y revocación de tokens Sanctum; eliminados los `echo` de contraseñas en `FoundersSeeder.php`; sanitizado `docker/mysql/init.sql` + `docker/mysql/02-grants.sh`; reemplazados `.env.testing`/`.env.docker` trackeados por `.env.testing.example`/`.env.docker.example` (`git rm --cached`). *(Acción operativa D6 en host de producción: rotar contraseñas vivas y `APP_KEY` al desplegar `v5.7.0`.)*
- [x] **46.4 Reparación Crítica de Pipelines CI/CD y Scripts de Deploy (`OPS-02`):** Endurecidos los **9 workflows** en `.github/workflows/*.yml`: exclusión de `.env`, `storage/app/certificates/**` y `storage/app/public/**` en `rsync --delete`, eliminado job `deploy` duplicado en `ci-cd.yml`, dominio corregido a `api.scisenselab.com`/`staging.scisenselab.com` y `NODE_VERSION: '20'`, **100% de actions fijadas a commit SHA de 40 caracteres**, `permissions: contents: read` top-level, gates de `composer audit --locked`, `pnpm audit --audit-level=high`, `gitleaks` y `trivy` (fs + image), creado `.github/dependabot.yml`, y endurecidos `scripts/deploy.sh` (abortar con `exit 1` en fallo PHPUnit + secreto mantenimiento CSPRNG) y `scripts/deploy_gemini_key.sh` (`StrictHostKeyChecking=yes` + transferencia por `stdin` sin `sed` ni `echo` del valor).

#### Criterios de Aceptación (Definition of Done)
- `composer audit --locked` = **0 advisories**; `pnpm audit` = **0 vulnerabilities**.
- `docker build` + inspección de imagen (`docker run --rm --entrypoint sh <img_id> -c 'find / -name "*.pem" -o -name "*.p12" -o -name ".env"'`) retorna vacío.
- `trivy image` sobre la imagen construida reporta 0 secretos detectados y 0 CVEs críticos sin parche.
- Simulación de deploy en staging confirma preservación intacta de `.env`, `APP_KEY` y `storage/app/certificates/`.

---

## 5. Bloque 2 — Release `v5.8.0`: Hacienda v4.4 Real, Esquema BD CRC y Motor Financiero (`FASES 47–50`)

> **Meta del Release (`v5.8.0` · Semanas 2–3 · ~90 horas):** Garantizar que cada factura electrónica sea criptográfica y estructuralmente válida ante el Ministerio de Hacienda v4.4, que el esquema MySQL/PostgreSQL soporte montos empresariales en colones sin desbordamiento ni borrado en cascada, y que los libros contables, CxC/CxP, D-104/D-151, bancos, inventario y ventas mantengan exactitud `bcmath` bajo concurrencia.

---

### ✅ FASE 47 — Rescate Integral de Facturación Electrónica Hacienda v4.4 y XAdES-EPES (`v5.8.0` — COMPLETADA 2026-12-13)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `30 h` · **Depende de:** FASE 45
- **IDs cerrados:** `DOM-01`, `DOM-02`, `DOM-03`, `DOM-04`, `DB-01`, `DB-08`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [x] **47.1 Corrección de Clave Numérica 50 Dígitos (`DOM-01`):** Corregir `app/Services/Hacienda/ClaveNumericaGenerator.php:29-40,102-105,253-262` a `PAIS_COSTA_RICA = '506'`, `LONGITUD_PAIS = 3`, `LONGITUD_FECHA = 6`, `formatearFecha()` → `$fecha->format('dmy')`, y offsets de `validar()`/`extraerInformacion()`; añadir golden fixture con clave oficial de 50 dígitos en `ClaveNumericaGeneratorTest`.
- [x] **47.2 Reescritura Criptográfica de `XadesEpesSigner` (`DOM-02`):** En `app/Services/Hacienda/Xml/XadesEpesSigner.php`: (a) capturar un único `$this->signingTime` inmutable por invocación de `sign()` y reutilizar exactamente el mismo `DOMElement` para `SignedProperties` (construyendo el árbol `<ds:Signature>` dentro de `$this->doc` antes de canonicalizar C14N); (b) reemplazar `DEFAULT_POLICY_URL` placeholder (`DGT-R-000-2024.pdf`) por la resolución vigente `MH-DGT-RES-0027-2024` y `DEFAULT_POLICY_HASH` por el Base64 de los **32 bytes crudos** SHA-256 (44 caracteres, no 88); (c) calcular `<ds:X509SerialNumber>` con `gmp_strval(gmp_init($certInfo['serialNumberHex'], 16), 10)` (eliminando `hexdec()` float overflow); (d) reescribir `escapeRdn()` con `strtr()` sin doble escape; (e) agregar `Id` y `<ds:Reference>` sobre `<ds:KeyInfo>`; (f) pasar `LIBXML_NONET` en todo `loadXML()` y limpiar `$this->privateKey` en `finally`.
- [x] **47.3 Reparación de `FirmaDigitalService` y `XmlComprobanteBuilder` + Validación XSD Oficial (`DOM-03`):** En `FirmaDigitalService.php:175,235-248,360-425,479-528`: implementar conversión real de `.p12` legacy RC2-40 de Hacienda bajo OpenSSL 3 (`proc_open` con `['openssl', 'pkcs12', '-legacy', ...]` pasando PIN vía descriptor `pass:fd`, nunca por argumentos CLI); corregir `$certs['key']` → `$certs['pkey']`; exigir `$empresaId` explícito en `firmar()`; corregir `verificarFirma()` agregando `$objDSig->validateReference()` y `idKeys = ['Id', 'ID']`; pasar `LIBXML_NONET`. En `XmlComprobanteBuilder.php:52,83-88,141-161,248,738,790,974-1199`: ubicar `<ProveedorSistemas>` en posición #2 (con cédula real del proveedor), corregir `<TarifaExonerada>`, `<TotalMontoImpuesto>` (neto de exoneración), añadir soporte completo para tipos `08` (FEC), `09` (FEE) y **`10` (REP — Recibo Electrónico de Pago)**; ejecutar `$comprobante->loadMissing([...])` al inicio de `build()`, migrar acumuladores `(float)` a `bcmath` escala 5, usar `createTextNode()` para todo texto y **validar el XML resultante con `$doc->schemaValidate()` contra los 9 XSD oficiales v4.4 locales antes de firmar**.
- [x] **47.4 Aislamiento Tenant de `FeOAuthToken`, Jobs Hacienda y Consecutivos Únicos (`DOM-04`, `DB-08`):** Crear migración `2026_12_11_000001` añadiendo `empresa_id` (FK `RESTRICT`) a `fe_oauth_tokens`, aplicar `BelongsToTenant` y cast `'encrypted'` a `access_token`/`refresh_token`; corregir `FeOAuthToken::scopeUltimoValido(): Builder` (eliminar `->first()`) y `getProximoExpirarAttribute()` (`<= 45` segundos en vez de `<= 5` minutos); envolver refresh en `Cache::lock("hacienda:oauth:{$empresaId}:{$ambiente}", 15)` y quitar `sleep()` síncrono en `HaciendaApiClient.php:241`. Corregir `EnviarComprobanteJob` (`num_identificacion_dgt`, `Cache::lock` + `lockForUpdate()`, `onQueue('hacienda')`, `\Throwable`, rutas relativas por tenant), `ConsultarEstadoComprobanteJob` (`ind-estado` + `base64_decode($data['respuesta-xml'])`, actualizar BD **antes** de despachar `ProcesarRespuesta`, reemplazar `self::dispatch()` infinito por `$this->release()` con `consultas_estado_count` máximo y `onQueue('hacienda')`), `ProcesarRespuestaHaciendaJob` (`LIBXML_NONET`, eventos/notificaciones reales en `L217-260`, `onQueue('hacienda')`) y `SyncHaciendaJob` (`num_identificacion_dgt`, timeout, claves config reales). Enrutar **100% de consecutivos** (`VentaService`, `ComprobanteElectronicoService::anular()`) por `ConsecutivoFeService::obtenerSiguiente()` (con tope `9999999999` y bloqueo de reset hacia atrás), poner clave de 50 dígitos en `InformacionReferencia.Numero` e impedir notas de crédito duplicadas.
- [x] **47.5 Eliminación del Split-Brain `hacienda_comprobantes` (`DB-01`):** Consolidar `comprobantes_electronicos_fe` como fuente única de verdad añadiendo `venta_id` nullable con FK `RESTRICT` (backfill vía `clave`), migrar `HaciendaController` al nuevo `HaciendaWorkflowService` operando sobre `ComprobanteElectronicoFe`, corregir los códigos DGT (`01`–`10`), y deprecar la tabla duplicada `hacienda_comprobantes` (eliminando el `down()` destructivo `50 → 29` en `2026_04_07_000000`).

#### Criterios de Aceptación (Definition of Done)
- Todos los tipos de documento (`01, 02, 03, 04, 08, 09, 10`) pasan `$doc->schemaValidate()` contra los XSD oficiales de Hacienda v4.4 en PHPUnit.
- Firma XAdES-EPES pasa `verificarFirma()` con `validateReference() === true`, incluso simulando cruce de segundo entre digest y objeto.
- Test multi-tenant confirma que Tenant A y Tenant B mantienen tokens OAuth aislados en `fe_oauth_tokens` y que un token recién creado NO dispara refresh en la siguiente llamada.
- Test de `ConsultarEstadoComprobanteJob` con payload real Hacienda (`ind-estado: aceptado`, `respuesta-xml` base64) actualiza estado, guarda XML en disco por tenant y detiene sondeo al alcanzar el límite máximo.

---

### ✅ FASE 48 — Migración Maestra BD: Precisión CRC `18,2`, FKs `RESTRICT` y Traits Core (`v5.8.0` — COMPLETADA 2026-12-13)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `22 h` · **Depende de:** FASE 47
- **IDs cerrados:** `DB-02`, `DB-03`, `DB-04`, `DB-05`, `DB-06`, `DB-07`, `DB-09`, `DB-10`, `DT-1`

#### Tareas de Implementación
- [x] **48.1 Ampliación Monetaria CRC `decimal(18,2)` y Porcentajes `decimal(5,2)` (`DB-03`):** Creada migración `2026_12_11_000002` forward-safe ampliando todas las 20 columnas `decimal(10,2)` y 5 `decimal(12,2)` monetarias (`ventas.*`, `detalle_asientos.debe/haber`, `pagos.monto` + default `'CRC'`, `pagos_nomina.*`, `tiquetes_detalle.*`, `asientos_bloqueos_temporales.monto_pago`, `rutas.tarifa_base`, `ruta_tarifas_tramos.precio_*`, `deducciones_legales.monto_fijo`, `reservas.monto_total`) a `decimal(18,2)`, y las 6 columnas de porcentaje/tarifa `decimal(4,2)` en `fe_linea_impuestos`, `fe_lineas_detalle` y `fe_surtido_impuesto` a `decimal(5,2)` para admitir exoneraciones del **`100.00%`**.
- [x] **48.2 Conversión de 38+ FKs Fiscales/Contables/Auditoría a `ON DELETE RESTRICT` e Índices Faltantes (`DB-04`):** Migración `2026_12_11_000003` aplicada sobre `ventas`, `detalle_ventas`, `comprobantes_electronicos_fe` + 8 tablas hijas `fe_*`, `consecutivos_fe`, `comprobantes_recibidos_electronicos`, `mensajes_hacienda`, `asientos_contables`, `detalle_asientos`, `declaraciones_tributarias`, `retenciones_impuestos`, `cuentas_por_cobrar/pagar` y sus pagos, `cuentas_bancarias`, `movimientos_bancarios`, `conciliaciones_bancarias`, `periodos_nomina`, `nomina_empleados`, `planillas_ccss`, `ordenes_compra`, `entradas/salidas_inventario`, `auditoria_actividades` y `gdpr_deletion_requests.user_id`. Agregadas FKs+índices faltantes en `pagos`, `pagos_nomina` y `etiquetas.empresa_id`, depurada FK duplicada en `cuentas_contables.cuenta_padre_id` con `UNIQUE` activo en `(empresa_id, codigo)`.
- [x] **48.3 Índice Único Parcial en `tiquetes_detalle` y Soft-Delete Uniques (`DB-05`):** Migración `2026_12_11_000004` reemplaza `unique_horario_asiento` por columna generada `VIRTUAL` en MySQL 8 (compatible con InnoDB + FKs `ON DELETE SET NULL`) e índices únicos parciales nativos en SQLite/PostgreSQL (`active_seat_lock` = `NULL` cuando `eliminado = 1` o `estado IN ('Cancelado','Cambiado','Reembolsado')`, incluyendo tramo `parada_origen_id-parada_destino_id`), desbloqueando reventa de asientos cancelados/cambiados/multitramo; aplicado mismo patrón a `usuarios.email`, `url_shorter_db(empresa_id, slug)`, `productos(empresa_id, codigo)` y `ruta_paradas(ruta_id, orden)`.
- [x] **48.4 Corrección de `config/database.php`, `my.cnf` y Migraciones Multi-DB (`DB-02`, `DB-10`):** Eliminados `'read' => []` / `'write' => []` incondicionales en `config/database.php` (spread condicional cuando `DB_READ_WRITE_SPLIT=true`) y fijado `'engine' => 'InnoDB'`; actualizado `docker/mysql/my.cnf` a `innodb_flush_log_at_trx_commit = 1` y `sync_binlog = 1`; corregida `2025_11_24_120000_add_foreign_keys_and_missing_indexes.php` (portable MySQL/PG/SQLite + rollback limpio) y eliminados 3 índices duplicados de `2025_11_24_065646`.
- [x] **48.5 Corrección Masiva de Modelos, Traits Core y 15 Factories Faltantes (`DB-06`, `DB-07`, `DB-09`, `DT-1`):**
  - `Configuracion`: añadidas columnas `activo`/`eliminado` en `000003` y corregido `boot()` (`when($configuracion->exists, ...)`).
  - `HasCustomSoftDeletes` + `CustomSoftDeletingScope`: reescrito con macros de Builder (`onDelete()`, `withTrashed()`, `onlyTrashed()`, `withoutTrashed()`, `restore()`, `forceDelete()`), persistencia de `deleted_by`, restauración de `activo = true` y `$this->exists = true`; actualizado `BaseService::eliminar()` y controladores/servicios para invocar `$model->delete()`.
  - `HasAuditFields` y `AuditoriaActividad`: eliminado doble `json_encode()`, filtrados `creado_en`/`actualizado_en`, ampliados 13 campos sensibles y eliminado `empresa_id ?? 1`.
  - Corregidos 29 modelos (`HasActiveScope` con `getActiveColumn()` para `'activa'` en 3 y retiro en 5; añadido `HasCustomSoftDeletes` a 10 modelos; 4 pivotes con `withTimestamps('creado_en', 'actualizado_en')`; `$fillable` en `BusUnidad`; removido `'eliminado'` de `$fillable` en 6+ modelos; `$table = 'reservas'` en `Reserva`; timestamps en `ModeloBus`; eliminados `UsuarioRol` y `UserFactory` muertos; creadas las **15 factories faltantes** y corregido `EmpresaFactory` con códigos DGT de 2 chars).

#### Criterios de Aceptación (Definition of Done)
- `migrate --force`, 4 suites de endurecimiento y `migrate:rollback --step=7 && migrate --force` verdes en **MySQL 8.0** (BD temporal aislada) y **SQLite**.
- Test en MySQL inserta venta y asiento de **₡250,000,000.00** y exoneración de **`100.00%`** sin error `1264`.
- Test confirma que `Model::where('id', $id)->delete()` realiza soft-delete (fila preservada con `eliminado = true`), que intentar `DELETE FROM empresas` con ventas falla por FK `RESTRICT`, y que un asiento cancelado/cambiado en `tiquetes_detalle` puede revenderse inmediatamente.

---

### ✅ FASE 49 — Integridad Contable, CxC/CxP, Declaraciones D-104/D-151 y Conciliación Bancaria (`v5.8.0` — COMPLETADA 2026-12-13)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `22 h` · **Depende de:** FASE 48
- **IDs cerrados:** `DOM-05`, `DOM-06`, `DOM-07`, `DOM-08`

#### Tareas de Implementación
- [x] **49.1 Sincronización Atómica de `monto_pendiente` y Anti-Sobrepago (`DOM-05`):** Refactorizados `PagoService`, `PagoCuentaCobrarService` y `PagoCuentaPagarService` con `lockForUpdate()`, validación `bcmath` anti-sobrepago (`422`), sincronización atómica de `monto_pagado`/`monto_pendiente`/`estado` (con reversión a `'Pendiente'`/`'Vencida'`), `eliminar()` idempotente, `PagoRecibidoEvent` vía `DB::afterCommit()`, y bloqueo de mutación directa de saldos en `CuentaPorCobrarService`/`CuentaPorPagarService::actualizar()` + hooks `saving()`.
- [x] **49.2 Inmutabilidad de Partida Doble en `AsientoContableService` (`DOM-06`):** Exigidas ≥ 2 líneas no negativas sobre cuentas hoja (`permite_movimientos`) del mismo tenant con balance `bcmath` exacto bajo lock; bloqueada fijación de `'estado' => 'Mayorizado'` en `crear()`/`actualizar()`; `409 Conflict` al editar/borrar `Mayorizado` o en períodos cerrados (`contabilidad.periodo_cerrado_hasta`); implementado `reversar()` + endpoint `POST /api/asientos-contables/{id}/reversar` (`ReversarAsientoContableRequest` + OpenAPI `#[OA\Post]`); migración `2026_12_11_000005` (`secuencias_contables`) con secuencia bloqueada por año de `fecha_asiento` y `int $empresaId` obligatorio.
- [x] **49.3 Corrección Tributaria D-104 y D-151 (`DOM-07`):** En `TaxReportingService`: débito D-104 basado en `ComprobanteElectronicoFe` aceptados sin clamp a `0.00` en NC; crédito exclusivamente en `ComprobanteRecibidoElectronico` aceptados (respetando `condicion_impuesto` y `monto_impuesto_acreditable`, columnas añadidas en `000006`) y FEC `'08'` excluyendo `OrdenCompra` (Ley 9635 Art. 16); conversión USD→CRC `bcmath`, buckets separados (`Exento`, `Exonerado`, `No Sujeto`, `Exportación`), arrastre de `saldo_a_favor`, bloqueo `409` en declaraciones enviadas/aceptadas; D-151 excluyendo FE (DGT-R-071-2019), umbral ₡50,000 en servicios `SP`/`A`/`M`/`I`, sumas `bcadd()` y neutralización anti-CSV injection.
- [x] **49.4 Rediseño de Conciliación Bancaria SINPE/ACH (`DOM-08`):** Migración `2026_12_11_000006` crea tabla `extractos_bancarios_lineas` y modelo `ExtractoBancarioLinea` (+ factory), eliminando la auto-conciliación CSV; hash único con `line_seq`; `normalizarMonto("1250,50") === '1250.50'` y `normalizarFecha("09/12/2026 14:30") === '2026-12-09'`; coincidencia de dirección en Pase 1; tolerancias `bcmath`, `lockForUpdate()`, saldo contable histórico a `periodo_fin` y validación cross-tenant en `conciliarManual()`.

#### Criterios de Aceptación (Definition of Done)
- Suite financiera en MySQL 8 verifica: pagar el 100% de una CxC deja `monto_pendiente === '0.00'` y `estado === 'Pagada Totalmente'`; eliminar ese pago restaura `monto_pendiente === monto_original` y `estado === 'Pendiente'`; intento de editar/borrar asiento `Mayorizado` lanza `409 Conflict`.
- Test D-104 con facturas en USD (`tipo_cambio = 510.00`) + Notas de Crédito + Órdenes de Compra comprueba conversión exacta `bcmath` a CRC y exclusión de OCs del crédito fiscal.
- Test CSV bancario con `"1250,50"` y `"09/12/2026 14:30"` produce `1250.50` y `2026-12-09`, sin auto-conciliarse contra sí mismo.

---

### ✅ FASE 50 — Orquestación Atómica de Inventario, Compras B2B, Ventas y Saldos Bancarios (`v5.8.0` — COMPLETADA 2026-12-13)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `16 h` · **Depende de:** FASE 48
- **IDs cerrados:** `DOM-09`, `DOM-10`, `DOM-11`, `SEC-10`, `PERF-09 [MovimientoBancario/float]`

#### Tareas de Implementación
- [x] **50.1 Bloqueo de Encabezados e Idempotencia en Inventario (`DOM-09`, `SEC-10`):** Migración `2026_12_11_000007` amplía `inventario_productos.costo_promedio` y `productos.precio_compra` a `decimal(18,4)`; `EntradaInventarioService` y `SalidaInventarioService` bloquean encabezados con `lockForUpdate()`, exigen estado `'pendiente'`/`'borrador'` (`409` en duplicados/cancelados/procesados inmutables), ordenan bloqueos por `producto_id ASC`, aplican costo promedio ponderado `bcmath` a 4 decimales, filtran `where('empresa_id', ...)` en `Producto` y despachan `InventarioBajoEvent` vía `DB::afterCommit()`.
- [x] **50.2 Blindaje de Órdenes de Compra y Kardex (`DOM-10`, `SEC-10`):** En `OrdenCompraService`: bloqueos `lockForUpdate()` en `OrdenCompra` e `InventarioProducto` ordenados por `producto_id`, agregación de `producto_id` duplicados contra pendiente (`422`), `where('empresa_id', $empresaId)` en actualización de `Producto`, aritmética `bcmath` en `crear()`/`recibir()`/`obtenerKardexProducto()`, exigencia explícita de cuenta IVA (sin capitalizar IVA al costo), asiento `'Mayorizado'`, replay de Kardex iniciando en `0.0000`, costo promedio ponderado por stock multi-almacén y secuencia bloqueada en `generarNumeroOrden()`.
- [x] **50.3 Orquestación Completa y Atómica de `VentaService` (`DOM-11`):** Eliminada cédula ficticia `'310112345678'`, corregidos `$cliente->numero_identificacion`, `estado_venta` y `monto_total_venta` en `generarReportePdf()`; validación agregada de stock bajo `lockForUpdate()` por `producto_id ASC`; cálculos `bcmath`; generación atómica de `SalidaInventario`, `CuentaPorCobrar` (crédito), `AsientoContable` `'Mayorizado'`, y `ComprobanteElectronicoFe` completo (`FeLineaDetalle`, `FeLineaImpuesto`, `FeLineaDescuento`, `FeMedioPago`, `ConsecutivoFeService::obtenerSiguiente()`) con dispatch `DB::afterCommit()` de `EnviarComprobanteJob` cuando exista certificado activo; `anular()` idempotente bajo lock restaurando stock, cancelando CxC, generando contra-asiento y emitiendo Nota de Crédito `'03'` con clave de 50 dígitos.
- [x] **50.4 Bloqueo Bancario y Alcance de `EmpresaController::index()` (`SEC-10`, `PERF-09`):** Agregado `lockForUpdate()` sobre `CuentaBancaria` + aritmética `bcmath` + `eliminar()` idempotente en `MovimientoBancarioService`; restringido `EmpresaController::index()` a `where('id', $user->empresa_id)` salvo `Super Administrador` con clave de caché aislada por tenant/rol y búsqueda corregida sobre `num_identificacion_dgt`.

#### Criterios de Aceptación (Definition of Done)
- Tests de concurrencia/idempotencia demuestran: 0 stock negativo, 0 doble recepción en OC (incluso enviando el mismo `producto_id` dos veces en `items`), `generarReportePdf()` retornando PDF válido con montos reales, y `VentaService::anular()` revirtiendo inventario + CxC + asiento + creando NC tipo `03`.
- `GET /api/empresas` autenticado como `Administrador` de Tenant A retorna únicamente la empresa A.

---

## 6. Bloque 3 — Release `v5.9.0`: Colas, Caché, OpenAPI 0-Ghost, Regla 2 y Compliance (`FASES 51–54`)

> **Meta del Release (`v5.9.0` · Semanas 4–5 · ~78 horas):** Eliminar fallas operativas de colas/Redis/caché/rate-limiting, erradicar el 100% de rutas rotas y contratos OpenAPI/TS fantasma, cerrar las violaciones reales de Regla 2 y RBAC, asegurar el módulo de IA y alinear GDPR con la retención fiscal costarricense.

---

### ✅ FASE 51 — Colas Multi-Tenant, Redis Dual, Caché Seguro y Rate Limiting Post-Auth (`v5.9.0` — COMPLETADA 2026-12-14)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `22 h` · **Depende de:** FASE 45
- **IDs cerrados:** `PERF-02`, `PERF-03`, `PERF-04`, `PERF-05`, `PERF-06`, `PERF-10`, `PERF-12`, `SEC-17`

#### Tareas de Implementación
- [x] **51.1 Compatibilidad Spatie Multitenancy y `retry_after`/`after_commit` en Colas (`PERF-02`, `PERF-03`):** Implementar `Spatie\Multitenancy\Jobs\NotTenantAware` en los jobs globales o con `$empresaId` explícito (`CleanCacheJob`, `DispatchScheduledReportsJob`, `DeliverWebhookJob`, `GeneratePdfReportJob`, `ProcessImportJob`, `SendEmailJob`, `SyncHaciendaJob`) y contexto tenant explícito con `makeCurrent()`/`forgetCurrent()` en `try/finally` para los 3 `Hacienda/*Job`; elevar `retry_after` en `config/queue.php:43,71` a **`660`** (`> max($timeout) = 600`) y fijar `'after_commit' => true` (`L44,L73`); separar workers dedicados para colas largas (`reports,imports`) vs. rápidas (`hacienda,webhooks,emails,default`); convertir `DispatchScheduledReportsJob` a fan-out de 1 job por reporte; reescribir `ProcessImportJob` con lectura por stream `fgetcsv()` en chunks de 500 filas e idempotencia; mover `DispatchWebhookListener` a `ShouldQueue` (`after_commit`).
- [x] **51.2 Separación de Redis Dual y Corrección de `CACHE_STORE` (`PERF-04`, `PERF-06`):** Dividir Redis en `docker-compose.yml` y `docker/redis/` en **2 instancias aisladas**: `redis-cache` (`allkeys-lru`, `requirepass`, red interna) y `redis-queue` (**`noeviction`**, AOF habilitado, `requirepass`, red interna); quitar puertos `0.0.0.0` expuestos (`3306`, `33061`, `6379`) en perfiles de staging/producción; reemplazar `CACHE_DRIVER=redis` por `CACHE_STORE=redis` en `docker-compose.yml:50` y `docker-compose.staging.yml:24`; agregar servicios `queue` y `scheduler` a `docker-compose.staging.yml`.
- [x] **51.3 Erradicación de Envenenamiento `tenant_0:*`, `Cache::flush()` y Escrituras Muertas (`PERF-04`, `PERF-10`):** En `HasCacheableQueries.php:38-67,140-145`: resolver tenant desde `auth('sanctum')->user()?->empresa_id ?? app(config('multitenancy.current_tenant_container_key'))?->getKey()` y **omitir caché cuando el tenant sea `null`/`0`**; incluir rol/sucursal y whitelist+`ksort()` de parámetros (frenando cache-key bombing); cachear arrays/DTOs en lugar de `JsonResponse`; sustituir los 3 `Cache::flush()` (`PermissionService.php:133`, `ProductoObserver.php:96`, `CleanCacheJob.php:73`) por versionado de claves por tenant (`tenant:{id}:v{ver}:...`) compatible con todos los drivers; corregir `ProductoObserver` (usar `$producto->empresa_id`), `PermisoObserver` (invalidar usuarios del rol), `ReportingService::invalidarCache()` y `DashboardService::invalidarCache()`; retirar la escritura muerta de 40,000 claves `catalog:*` en `CacheWarmupCommand.php:219-238`. Corregir `ReportExportService.php:99-103` incluyendo `empresa_id` + `Str::uuid()` y disco compartido S3/MinIO/volumen común (cerrando fuga cross-tenant de archivos).
- [x] **51.4 Rate Limiting Post-Auth Atómico, `ETagMiddleware` y Scheduler (`PERF-05`, `PERF-12`, `SEC-17`):** Eliminar `ThrottleRequestsWithRetryAfter` del stack global pre-auth (`bootstrap/app.php:110`), eliminar `ThrottleApiRequests` (código muerto) y la doble capa con `throttleApi()` (`L137`); consolidar en limitadores nombrados de Laravel (`Illuminate\Cache\RateLimiter` con Lua atómico en Redis — eliminando condición de carrera `TTL = -1` y el bug de barra inicial `'/'`), aplicados a las 35 rutas actualmente sin throttle (`OAuth`, `GDPR`, `Compliance`, `Reservas`, `IA`); reemplazar `usleep()` en `app/Services/Hacienda/RateLimiter.php:59-67` por middleware de job `Redis::throttle('hacienda')` + `$this->release()`; reordenar `ETagMiddleware` después de `SecurityHeaders` en `bootstrap/app.php:126-133` y añadir `Vary: Authorization, X-Empresa-Id, Origin`; agregar `->onOneServer()` a todas las tareas de `routes/console.php`; añadir guardia de seguridad en `TenantMigrateAllCommand --parallel` (impedir ejecución paralela sobre BD compartida) y restringir comandos dev (`FixModelTimestamps`, `InstallSecurityFeatures`) a `app()->isLocal()`.

#### Criterios de Aceptación (Definition of Done)
- Todos los 10 jobs despachados desde CLI/scheduler y Sanctum ejecutan sin `CurrentTenantCouldNotBeDeterminedInTenantAwareJob`.
- Test de caché en ruta `auth.apikey` verifica que Tenant A y Tenant B jamás colisionan en `tenant_0:*`.
- Test de concurrencia en `ReportExportService` confirma nombres únicos aislados por `empresa_id` + UUID.
- Respuestas `304 Not Modified` preservan `Strict-Transport-Security`, `Content-Security-Policy` y `X-Frame-Options`.
- 0 llamadas a `Cache::flush()` en todo `app/`.

---

### ✅ FASE 52 — Cero Rutas Rotas, Contratos OpenAPI/TS 0-Ghost y Estandarización REST (`v5.9.0` — COMPLETADA 2026-12-14)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `18 h` · **Depende de:** FASE 47
- **IDs cerrados:** `API-01`, `API-02`, `API-04`, `FASE 15.5`, `FASE 18`, `FASE 29`, `FASE 43`
- **Reglas impactadas:** Regla 3 (OpenAPI/Swagger Activa)

#### Tareas de Implementación
- [x] **52.1 Corrección de los 14 Fallos de Enrutamiento en Vivo (`API-01`, `API-02`, `API-03`):**
  - Añadir `->parameters([...])` explícitos a `deducciones-legales` (`deduccionLegal`), `mensajes-hacienda` (`mensajeHacienda`), `codigos-actividad-economica` (`codigoActividadEconomica`), corregir `GET /api/v1/hacienda/{haciendaComprobante}` (`fe.php:127`) y `RolUsuarioController::destroy(int $usuario, int $rol)` (`core.php:93`) — cerrando los **11 implicit route-model bindings rotos** — y normalizar los otros 19 parámetros mal singularizados (`{horarios_rutum}`, `{buses_unidade}`, etc.).
  - Mover `GET /api/entidad-etiquetas/por-entidad` antes de `/{entidadEtiqueta}` (`routes/api/catalogos.php:108-120`) y `PUT /api/configuraciones/actualizar-multiples` antes de `/{configuracion}` (`routes/api/configuracion.php:40-50`) — desbloqueando las **2 rutas 100% sombreadas**.
  - Implementar `CuentaPorCobrarService::porVencer()` y enlazarlo a `GET /api/cuentas-por-cobrar/por-vencer/list` (`routes/api/ventas.php:77`).
  - Quitar `GET` de `Route::match(['get','post'], '/tenant/security/mfa-setup')` (`tenant.php:70`, solo `POST`) y eliminar las 4 escrituras DB dentro de `GET /api/v5/user/profile`.
- [x] **52.2 Eliminación de 176 Operaciones OpenAPI Fantasma, Colisiones §4.7.9 y Spec Obsoleto `v1.0.0` (`API-02`):**
  - Borrar `public/docs/api-docs.json` (congelado en `v1.0.0`), `public/docs/index.html` y `public/docs/index.php` para que Nginx/Caddy no sombreen la ruta dinámica `/docs` de L5-Swagger.
  - Alinear los `#[OA\*]` de los 20+ controladores que usan slugs singulares (`/api/cuenta-bancaria` → `/api/cuentas-bancarias`, `/api/consecutivo-fe` → `/api/consecutivos-fe`, `/api/planilla-ccss` → `/api/planillas-ccss`, etc.) y sub-rutas desalineadas con las URIs reales de `routes/api/*.php`.
  - Montar formalmente (o archivar según decisión de negocio) los 3 controladores desmontados (`AuditoriaActividadController`, `FeCertificadoDigitalController`, `NotificacionController`) y las 15 acciones sueltas con `#[OA\*]`; corregir los 5 verbos erróneos (`CabyController`, `ConfiguracionController`, `EntradaInventarioController`); resolver las **2 colisiones de plantillas OpenAPI §4.7.9** (`/api/cabys/{codigo}` vs `{id}`, `/api/empresas/{id}` vs `{empresa}`); declarar `security: [['apiKey' => []]]` en `GET /api/v5/api-keys/verify`.
  - Actualizar `scripts/export_ts_contracts.mjs:135-145` para que `SenselabPaginatedResponse<T>` refleje el contrato real de paginación y regenerar `storage/api-docs/api-docs.json` + `docs/api/senselab-api.types.d.ts`.
  - Crear **`tests/Feature/Contracts/OpenApiRouterParityTest.php`** que falle en CI si `ghost_ops > 0`, `path_collisions > 0` o `undocumented_non_patch_ops > 0`.
- [x] **52.3 Decisión Formal de Versionado API y Estandarización de Respuestas/Excepciones (`API-04`, `FASE 15.5`, `FASE 18`):**
  - Documentar un ADR formal cerrando el vacío de `FASE 18`: retirar las rutas accidentales `/api/auth/v5/*` (`routes/api/auth.php:53-54`), activar cabeceras RFC 8594 `Deprecation`/`Sunset` vía `SunsetMonitorMiddleware` en los 21 grupos de alias duplicados (definiendo una URL canónica única por recurso) y retirar la promesa no implementada de `/api/v2` y GraphQL.
  - Centralizar en `bootstrap/app.php:139-160` el renderizado JSON uniforme `{ success: false, message, code, errors?, trace_id }` para `ValidationException`, `AuthenticationException`, `AuthorizationException`, `ModelNotFoundException`, `NotFoundHttpException` y `ThrottleRequestsException`; retirar los bloques `catch (\Exception)` en los 36 controladores que convierten 404/403/422 en 500; migrar `HaciendaController` de `Api\V1\ApiController` a `Controller` + `ApiResponse`, eliminando `ApiController.php` y `ApiConstants.php`; unificar el formato de paginación y retirar las 3 excepciones muertas.

#### Criterios de Aceptación (Definition of Done)
- `OpenApiRouterParityTest` pasa con **`0` operaciones fantasma**, **`0` colisiones OpenAPI §4.7.9** y **`0` rutas vivas no-PATCH sin documentar**.
- `php artisan route:cache` verde; tests de las 11 rutas reparadas confirman retorno `404` ante ID inexistente y mutación/revocación real ante ID válido (ej. `DELETE /api/usuarios/{u}/roles/{r}` revoca realmente el rol en BD).
- `GET /docs/api-docs.json` devuelve la versión actual sincronizada (no `v1.0.0`).

---

### ✅ FASE 53 — Cierre Real Regla 2 (Services), RBAC 100%, Cifrado en Reposo e IA Segura (`v5.9.0` — COMPLETADA 2026-12-14)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `24 h` · **Depende de:** FASES 44, 52
- **IDs cerrados:** `API-03`, `SEC-09`, `SEC-13`, `SEC-15`, `SEC-16`, `SEC-21`, `DOM-15`, `FASE 16`, `FASE 33`
- **Reglas impactadas:** Regla 1, Regla 2, Regla 4

#### Tareas de Implementación
- [x] **53.1 Refactorización Completa del Módulo IA + Privacidad y Cuotas (`SEC-09`, `DOM-15`):**
  - Crear `15` `FormRequest` dedicados eliminando los últimos **`15` `Validator::make()` inline** en `AnomalyController`, `CabysController`, `ContentController` y `CreditController`.
  - Crear `App\Services\AI\ContentContextService` eliminando los `12` `DB::table()` en `ContentController` y `CabysController`, sustituyendo la tabla inexistente `facturas` por `Venta`/`CuentaPorCobrar` con `BelongsToTenant`, corrigiendo nombres de columnas (`num_identificacion_dgt`, `numero_identificacion`, `categoria_id`, `cabys_id`, `precio_venta`), y eliminando el placeholder de `ContentGeneratorService.php:294` (inyectando IBAN real de `CuentaBancaria`) y el XSS `nl2br($content)` (`L170`).
  - Corregir los 2 crashes SQL restantes: `PredictionService.php:585` (`dv.subtotal` → `dv.subtotal_linea`), `PredictionService.php:670` (`sum('stock_actual')`), `OCRService.php:184` (`num_identificacion` → `numero_identificacion`), y filtros `eliminado = false`/`estado_venta != 'anulada'` + guardia estricta `$empresaId !== null` en `ChatbotService`.
  - Unificar el contrato `AIServiceInterface::chat()` (`content` y `system_prompt` idénticos en `GeminiService` y `OpenAIService`); implementar capa de **redacción/tokenización de PII** + bandera de consentimiento por tenant (`empresas.ai_data_processing_consent`) + endpoint enterprise zero-retention (prohibir Gemini Free Tier en `APP_ENV=production`); implementar cuota mensual de tokens por tenant en Redis + circuit breaker + delimitadores anti-prompt-injection y quitar roles controlables del historial en `ChatbotController.php:106`.
- [x] **53.2 Extracción de Services para los 24 Controladores de Negocio Tier C1 y Limpieza de Híbridos (`API-03`, `FASE 33`):**
  - Extraer Services dedicados y transaccionales para los controladores críticos sin Service: `TenantSubscriptionService`, `GdprComplianceService`, `CuentaBancariaService` (transacción `es_principal`), `EntidadEtiquetaService` (transacción `sincronizar`), `TipoCuentaService`, `DetalleAsientoService`, `DeclaracionTributariaService`, `ConfiguracionService`, `RetencionImpuestoService`, `AuditoriaActividadService`, `UrlShortenerService`, `DetallePresupuestoService`, `CargoService`, `ZonaGeograficaService`, `PermisoService`, `TipoClienteService`, `TipoComprobanteFeService`, `InventarioProductoService`, `LogAccesoSistemaService`, `CodigoActividadEconomicaService`, `DeduccionLegalService`, `ReporteProgramadoService`.
  - Limpiar escrituras/consultas directas en `ComprobanteElectronicoController`, `CabyController`, `PagoNominaController`, `VentaController:182` y `ComplianceDashboardController:237`; retirar los **59 DTOs código muerto** (conservando los 17 DTOs activos).
- [x] **53.3 Cierre RBAC 100%, Anti-SQLi en `sort_by`, Cifrado en Reposo y Hardening Menor (`SEC-13`, `SEC-15`, `SEC-16`, `SEC-21`):**
  - Proteger con `permission:` por verbo HTTP (y `$this->authorize()`) las ~70 rutas administrativas/financieras/IA hoy sin RBAC (`routes/api/ai.php`, `TenantPortalController`, `InventarioController::cancelar*`, `PresupuestoController::activar/finalizar/activos/resumen`, `CuentaPorCobrar/PagarController`, `PagoController::resumenPorFormaPago`, `TipoCuentaController`); dividir todos los `apiResource` y listas `OR` en middlewares granulares por verbo HTTP; eliminar notación con punto legacy en `routes/api/`.
  - Añadir whitelist `$sortableFields` estricta en `BaseService::applyOrdering()` (`L234-240`), `CuentaPorCobrarService`, `CuentaPorPagarService`, `ComprobanteElectronicoService` y `CabysCatalogoService`.
  - Aplicar casts nativos `'encrypted'` de Laravel en `Webhook` (`secret`), `CuentaBancaria` (`numero_cuenta`, `iban`), `FeCertificadoDigital` (`password_encrypted`) y `FeOAuthToken` (con migración de cifrado de filas existentes en chunks y blind-index `iban_hash`/`numero_cuenta_hash`); corregir orden de cifrado en `ConfiguracionApi` mediante evento `saving`; corregir `StoreFeCertificadoDigitalRequest.php:15` (`hasPermissionTo` → `hasPermission`); retirar traits muertos `EncryptsAttributes` y `HasEncryptedAttributes`.
  - Cerrar `SEC-21`: eliminar orígenes `localhost` en fallback `config/cors.php` cuando `APP_ENV=production`, subir entropía de `TenantApiKeyService` a `random_bytes(32)` (256 bits), endurecer `BasePolicy::ownsResource()` con `array_key_exists` + cast `(int)`, y corregir `eliminado = true` en `UsuarioService`, `CargoService` y `PermisoService`.

#### Criterios de Aceptación (Definition of Done)
- Escáner automatizado verifica: **`0` `Validator::make()`**, **`0` `DB::table()`**, **`0` `DB::beginTransaction()`** y **`0` escrituras Eloquent directas** en `app/Http/Controllers/`.
- `RbacConsistencyTest` ampliado verifica que el **100%** de rutas financieras, portal e IA rechazan con `403` a un usuario sin el permiso específico.
- Test verifica que `sort_by=password_hash` o `sort_by=id->test` es ignorado/rechazado y que `Webhook.secret`/`CuentaBancaria.iban` se almacenan cifrados en MySQL.

---

### ✅ FASE 54 — Gobernanza Legal GDPR vs. CNPT (5 Años), `AuditLog` Tenant y Observabilidad Real (`v5.9.0` — COMPLETADA 2026-12-14)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `14 h` · **Depende de:** FASE 51
- **IDs cerrados:** `SEC-07`, `SEC-18`, `SEC-20`, `DOM-16`, `PERF-11`, `DT-8`, `DT-11`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [x] **54.1 Multi-Tenancy y Legal Hold CNPT (5–10 Años) en GDPR y Retención (`SEC-07`, `SEC-18`, `DOM-16`):**
  - Migración agregando `empresa_id` (FK `RESTRICT`) y `BelongsToTenant` a `audit_logs`, `gdpr_deletion_requests` y `data_retention_policies` (con backfill desde `usuarios.empresa_id`).
  - Implementar `App\Support\Compliance\StatutoryRetentionRegistry` bloqueando `hard_delete` y exigiendo `retention_days >= 1826` (5 años; configurable a `3653` bajo auditoría) sobre todas las tablas fiscales/contables/auditoría; dividir automáticamente solicitudes GDPR `all`/`invoices` en borrado/anonimización inmediata de PII no estatutaria + aviso formal GDPR Art. 17(3)(b) de retención legal sobre documentos fiscales.
  - Reescribir `DataRetentionPolicy` con lista blanca estática de tablas/columnas y validación de `ALLOWED_OPERATORS` en `executeHardDelete`/`executeSoftDelete`/`executeAnonymize` (cerrando SQLi); reemplazar `MD5(id)` por seudónimos CSPRNG (`bin2hex(random_bytes(8))`); implementar `ExecuteApprovedGdprRequestsJob` programado y `executeArchive()` real hacia disco cifrado S3/private; impedir a `CleanCacheJob::cleanOldLogs()` borrar `auditoria_actividad` a los 90 días (respetar 5 años y usar chunks de 1,000 filas).
  - Unificar los 8 slugs ingleses de `routes/api/compliance.php` y `HealthCheckController` con `PermisosSeeder`; cambiar `hasRole('admin')` en `GdprController` a Policies + `empresa_id`; usar `hash_equals()` y máximo 5 intentos OTP en `verifyIdentity()`.
- [x] **54.2 Observabilidad, Métricas, Health Checks y Logging Post-Auth (`SEC-20`, `PERF-11`, `DT-8`, `DT-11`):**
  - Corregir `HealthCheckController.php:146` (`auth('sanctum')->user()`), ejecutar `SELECT 1` real en `readiness()`, fallar `503` si Redis es crítico y eliminar fuga de `database.host`/`redis_host` (`L179,185`).
  - Quitar `throttle:reports` de `/api/metrics` (`routes/api/observabilidad.php:47-49`), conectar `MetricsController` a Redis DB 1 (`cache`) y a las métricas reales de colas (`QueueObservabilityService`); reescribir `RequestMetricsMiddleware` usando `$request->route()?->uri() ?? 'unmatched'` con contadores atómicos Redis (erradicando explosión de cardinalidad y el lector muerto).
  - Consolidar `TracingMiddleware` y `LogRequest` con un solo `X-Trace-Id` W3C, registrando `user_id`/`empresa_id` en fase `terminate()` post-`auth:sanctum` (`DT-11`), emitiendo a `php://stderr` (`stderr_json`), redactando query params sensibles (`token`, `code`, `api_key`, `password`, `email`) y haciendo `Log::flushSharedContext()`.
  - Corregir `AuditObserver`: usar `auth('sanctum')->user()`, `$user->nombre`, `$model->empresa_id`, `Str::uuid()` (eliminar `md5(time())`), ampliar `$sensitiveFields` y cachear `DataRetentionPolicy`.
  - Corregir `SentryService.php:69` (`\Sentry\Severity`), añadir clave `'enabled'` en `config/sentry.php`, y documentar trazado W3C ligero en `config/tracing.php` eliminando claves fantasma de OpenTelemetry (`DT-8`).

#### Criterios de Aceptación (Definition of Done)
- Tests confirman: (a) crear política `hard_delete` o `retention_days < 1826` sobre `comprobantes_electronicos_fe`/`ventas`/`asientos_contables` lanza `DomainException`, (b) operadores/tablas fuera de whitelist son rechazados, (c) Tenant A no puede ver ni aprobar `AuditLog`/`GdprDeletionRequest` de Tenant B.
- `GET /api/health/details` autenticado con Sanctum retorna `200`; `GET /api/metrics` soporta scraping cada 15 s sin `429` y expone latencias/colas reales.
- Logs de `security`/`audit` incluyen `empresa_id` y `user_id` reales y **0** query strings con `token=`/`code=`.

---

## 7. Bloque 4 — Release `v5.10.0`: QA Honesto, CI MySQL/PG y Dominio Regulatorio CR (`FASES 55–56`)

> **Meta del Release (`v5.10.0` · Semanas 5–6 · ~56 horas):** Desmantelar el "Teatro de Calidad" restaurando PHPStan Level 8 real y CI sobre MySQL 8.0/PostgreSQL, cubrir los módulos críticos hoy sin pruebas y entregar el motor regulatorio completo de Planilla/CCSS, Transporte y APIs Públicas de Costa Rica.

---

### ✅ FASE 55 — PHPStan Nivel 8 Honesto, CI MySQL 8/PG y Cobertura Crítica Sin Tautologías (`v5.10.0` — COMPLETADA 2026-12-15)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `32 h` · **Depende de:** FASES 46–54
- **IDs cerrados:** `QA-01`, `QA-02`, `QA-03`, `QA-04`, `QA-05`, `FASE 19.2`, `FASE 14`, `FASE 30`

#### Tareas de Implementación
- [x] **55.1 Restauración Real de PHPStan Level 8 (`QA-01`):** Eliminadas de `phpstan.neon` y `phpstan-no-baseline.neon` todas las supresiones comodín (`0` entradas en `ignoreErrors`), activado `reportUnmatchedIgnoredErrors: true`, corregidos más de `550` errores reales y bugs vivos en producción (`ReservaPolicy`, `BaseService::eliminar()`, `ContentGeneratorService`, `AuthController`, etc.), y sellado `phpstan-baseline.neon` transparente con límite decreciente (`3,190` techo en `scripts/check-phpstan-baseline.php` y `AntigravityRulesComplianceTest`).
- [x] **55.2 Matriz CI Real en MySQL 8.0 y PostgreSQL 16 (`QA-05`):** Creados `phpunit.mysql.xml` y `phpunit.pgsql.xml` (con `APP_ENV=testing force="true"`), actualizados `.github/workflows/tests.yml` y `ci-cd.yml` para correr la suite en SQLite, **MySQL 8.0** y **PostgreSQL 16** con `--fail-on-deprecation`, y verificado en MySQL 8.0 real (`123/123` tests, `1,012` aserciones, `129` migraciones + rollback/re-migración, detectando y corrigiendo bugs estrictos reales de `DECIMAL` y `ENUM`).
- [x] **55.3 Reparación de SonarQube, Infection, Formateador y `Makefile` (`QA-02`):** Eliminado `sed` roto y `phpcpd` abandonado en `code-analysis.yml`, unificado el formateador a `laravel/pint` (`pint.json` y retiro de `friendsofphp/php-cs-fixer` + `.php-cs-fixer.php`), actualizado `sonar-project.properties` (`5.10.0`, sin `sonar.test.exclusions=tests/**`), ampliado `infection.json5` a `Services/AI`, `Policies`, `Multitenancy` y `Jobs` con `--min-msi=60`, añadidos targets `phpstan`, `phpstan-baseline-check`, `cs-check`, `cs-fix`, `test-mysql`, `test-pgsql` al `Makefile` y optimizado `.github/dependabot.yml`.
- [x] **55.4 Cobertura de Puntos Ciegos y Eliminación de Tautologías (`QA-03`, `QA-04`, `FASE 19.2`):**
  - Eliminadas las 15 aserciones permisivas tautológicas en `FinancialModuleTest`, `MetricsControllerTest`, `MultiTenantIsolationTest`, `TenantSpoofingAndSsrfTest`, `CoreHardeningAndPortalTest` y `ConsecutivoFeServiceTest` (protegidas con guardián en `AntigravityRulesComplianceTest`); ampliado **`MultiTenantIsolationTest`** con `#[DataProvider]` certificando **`63/63` modelos `BelongsToTenant`**.
  - Creadas 4 nuevas suites de puntos ciegos (`AiModuleComprehensiveTest`, `TransportSelfServiceAndReservasTest`, `StripeWebhookAndBillingTest`, `CoreFinancialAndAuditStatsTest`).
  - Migrado `tests/TestCase.php` para delegar en `PermisosSeeder`, eliminados `rand()` flaky y parámetros nullable implícitos PHP 8.4 (`0` deprecaciones PHPUnit 11), reparadas todas las factories (**`109/109` verificadas** + fixes ENUM MySQL 8 en `AsientoContableFactory` y `MensajeHaciendaFactory`), implementado `/pact/provider-states` en entorno `testing` (`PactProviderStateService`/`Controller`) y alineado `tests/Load/k6-config.js`.

#### Criterios de Aceptación (Definition of Done)
- ✅ Suite completa en SQLite (`1,970` passed, `0` failed, `0` deprecaciones) y verificación real en **MySQL 8.0** (`123/123` passed, `1,012` aserciones, `0` deprecaciones).
- ✅ `phpstan.neon` contiene **0** comodines de Nivel 0–8, `reportUnmatchedIgnoredErrors: true` y `[OK] No errors` global sobre `897` archivos (`baseline = 3,190 / 3,190 max`).
- ✅ `MultiTenantIsolationTest` certifica **`63/63` modelos `BelongsToTenant`**; `0` ocurrencias de `assertContains($status, [200, 201, 422])` en `tests/`.

---

### ✅ FASE 56 — Motor Regulatorio Planilla/CCSS CR, Transporte Blindado y APIs Públicas CR (`v5.10.0` — COMPLETADA 2026-12-15)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `24 h` · **Depende de:** FASES 48, 50
- **IDs cerrados:** `DOM-12`, `DOM-13`, `DOM-14`, `FASE 26.1`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [x] **56.1 Motor Regulatorio de Planilla, CCSS, Impuesto al Salario y SICERE (`DOM-12`, `FASE 26.1` real):**
  - Creada migración reversible portable `2026_12_15_000001_create_parametros_planilla_and_tenant_nomina` (`parametros_planilla` con `decimal(8,4)` / `decimal(18,2)`, `nomina_empleados.empresa_id` + FK `RESTRICT` + backfill, `deducciones_legales.porcentaje_base` `decimal(6,3)`), modelo `ParametroPlanilla` y `ParametrosPlanillaCrSeeder` con tasas oficiales vigentes CCSS obrera `10.67%`, patronal `26.67%`, INS `1.00%`, 5 tramos Art. 33 LISR, créditos familiares Art. 34, aguinaldo, vacaciones, horas extra y tabla de cesantía Art. 29.
  - Implementado `CostaRicaPayrollCalculatorService` 100% en `bcmath` conducido por BD + `SicereExportService` y endpoint documentado `GET /api/planillas-ccss/{planillaCcss}/sicere` (`text/plain` + `X-SICERE-SHA256`).
  - Cableado `PeriodoNominaService::procesar()` atómico bajo `DB::transaction()` + `lockForUpdate()` generando `NominaEmpleado`, `PagoNomina`, `PlanillaCcss` y `AsientoContable` balanceado; bloqueos de inmutabilidad en `PeriodoNominaService`, `NominaEmpleadoService`, `PlanillaCcssService` y `PagoNominaService`; `BelongsToTenant` + validación de salario neto `>= 0` en `NominaEmpleado`.
- [x] **56.2 Blindaje Completo de Concurrencia y Estados en Transporte (`DOM-13`):**
  - Unificado `TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO = ['Cancelado', 'Cambiado', 'Reembolsado']` en `TransportSeatHoldingService`, `TransportSelfServiceTicketService`, `HorarioRutaService`, `TiqueteDetalleService`, `TiqueteDetalleController` y `StoreTiqueteDetalleRequest`.
  - Reescrito `TransportSelfServiceTicketService::changeTrip()` 100% dentro de `DB::transaction()` con `lockForUpdate()` sobre boleto origen y ambos `HorarioRuta` en orden determinístico ascendente, validación de asiento físico en bus destino, ajuste atómico de `asientos_disponibles` y emisión/persistencia de **Nota de Crédito Electrónica real (`ComprobanteElectronicoFe` tipo `03` + `FeLineaDetalle` + `FeInformacionReferencia`)** en lugar del array ficticio `'NC-TIG-...'`.
  - Endurecido `TiqueteDetalleService` (`crear()` con `lockForUpdate()`, respeto a `AsientoBloqueoTemporal` ajenos `409`, `asientos_disponibles > 0`, `createForTenant()`; `cancelar()` idempotente bloqueando `'Usado'` y respetando tope de capacidad; extracción de `mapaAsientos()` desde controlador).
- [x] **56.3 Resiliencia y Precisión en APIs Públicas de Costa Rica (`DOM-14`):**
  - Creado `ExternalApiCircuitBreaker` compartido en caché/Redis e integrado con `connectTimeout(3)` en `BccrIndicadoresService`, `AresepTransportService` y `CostaRicaPublicApiService`.
  - `BccrIndicadoresService`: migrado a `asForm()->post()` (cero credenciales en URL/logs), validación estricta `/^\d{1,10}$/` y tope de 365 días, y `TipoCambioHistorial::upsert()` atómico.
  - `AresepTransportService`: `public static parseFloat()` seguro para formato decimal CR (`"450,00"` → `'450.00'`, `"₡1.250,50"` → `'1250.50'`) y emparejamiento exacto de `codigo_ruta` / `descripcion_ruta` sin fuzzy fallback en `auditarTarifaRuta()`.
  - `CostaRicaPublicApiService`: eliminados los 5 `Cache::forget()` prematuros antes del fetch (preservando caché ante caídas 5xx), `consultarExoneracion()` fail-closed (`vigente = false` si falta `fechaVencimiento`) y `TipoCambioHistorial::upsert()` atómico.

#### Criterios de Aceptación (Definition of Done)
- ✅ `CostaRicaPayrollCalculatorTest` valida cálculos exactos en `bcmath`, archivo plano SICERE con SHA-256 y `AsientoContable` balanceado desde `PeriodoNominaService::procesar()` en SQLite y MySQL 8.0.
- ✅ `TransportConcurrencyAndStateTest` verifica reventa tras `'Cambiado'`/`'Reembolsado'`, no-clonación, emisión de `ComprobanteElectronicoFe` tipo `'03'` real y respeto a `AsientoBloqueoTemporal`.
- ✅ `CostaRicaPublicApisHardeningTest` certifica `AresepTransportService::parseFloat("450,00") === '450.00'`, BCCR vía `POST` sin credenciales en URL, exoneraciones fail-closed, preservación de caché en 5xx y apertura de Circuit Breaker tras 5 fallos.

---

## 8. Bloque 5 — Release `v6.0.0`: FrankenPHP/Octane, Kubernetes, Repo y Certificación GA (`FASE 57`)

> **Meta del Release (`v6.0.0 Enterprise Production Certified` · Semana 7 · ~34 horas):** Alcanzar rendimiento horizontal certificado sin fugas de estado, manifiestos Kubernetes listos para cluster real, cero N+1 en Resources, repositorio Git limpio sin `vendor/` ni conflictos legales y certificación completa del Checklist Go/No-Go.

---

### ✅ FASE 57 — Runtime FrankenPHP/Octane Real, Kubernetes Hardened, 0 N+1, Git Limpio y Certificación GA (`v6.0.0 GA` — COMPLETADA 2026-12-15)

- **Prioridad:** MEDIA-ALTA (P2) · **Esfuerzo:** `34 h` · **Depende de:** FASES 51–56
- **IDs cerrados:** `PERF-01`, `PERF-07`, `PERF-08`, `PERF-09`, `OPS-03`, `OPS-04`, `DOC-01`, `FASE 22`, `FASE 25.11`, `FASE 43`

#### Tareas de Implementación
- [x] **57.1 Runtime FrankenPHP + `laravel/octane` y Endurecimiento Caddy/Nginx/PHP (`PERF-01`, `OPS-04`, `FASE 25.11`):**
  - Instalado `laravel/octane v2.28.0` (y parcheados 3 avisos Composer recientes → `0` CVEs), publicado `config/octane.php` (`OCTANE_SERVER=frankenphp`) con `App\Listeners\Octane\ResetSenselabRequestState` + `FlushAuthenticationState` en `RequestTerminated`/`TaskTerminated`/`TickTerminated`/`OperationTerminated` (limpiando Spatie `currentTenant`, `Log::flushSharedContext()`, `Context::flush()`, `SentryService::resetRequestScope()` e instancias IA `AnomalyDetectionService`/`ChatbotService`); retirado `\Monolog\Processor\UidProcessor` de `config/logging.php`; preempaquetado `public/frankenphp-worker.php`; activado `octane:frankenphp` en `Dockerfile.frankenphp` como usuario `laravel` (`uid=1000`, `0` secretos en imagen, `50/50` requests en vivo OK) y certificado con `OctaneMultiTenantIsolationTest`.
  - Retirados proxies fantasma Reverb/Horizon (`:8081`) en `docker/caddy/Caddyfile.{production,tunnel}` alineándolos a upstream FrankenPHP/Octane `:8000`; retirado `/phpmyadmin/` del vhost principal en `docker/nginx/default.conf` (preservando cabeceras de seguridad en estáticos); retirados `~E_STRICT` y `opcache.fast_shutdown` de `docker/php/php.ini`.
- [x] **57.2 Endurecimiento Integral de Kubernetes (`OPS-03`):**
  - Implementado comando real `php artisan queue:health` (`QueueHealthCommand`), verificado en `QueueHealthAndKubernetesTest`; divididos workers K8s en `senselab-core-queue-fast` (`hacienda,webhooks,emails,default`) y `senselab-core-queue-heavy` (`reports,imports,maintenance`, `terminationGracePeriodSeconds: 660`) con PVC y `livenessProbe` `queue:health`.
  - Resuelta ruptura DNS de `namePrefix` en `kubernetes/overlays/{development,production}/kustomization.yaml` (validados con **Kustomize v5.4.3**); alineado `configmap.yaml` a `CACHE_STORE=redis`, `api.scisenselab.com`, Redis Dual y variables reales de `config/hacienda.php`; eliminado `kubernetes/base/secret.yaml` en favor de `external-secret.yaml`.
  - Reemplazado sidecar Nginx EOL + PHP-FPM en `base/deployment.yaml` por contenedor único FrankenPHP/Octane con `securityContext` completo (`runAsNonRoot`, `readOnlyRootFilesystem`, `allowPrivilegeEscalation: false`, `capabilities.drop: [ALL]`), `ServiceAccount` (`automountServiceAccountToken: false`), `PodDisruptionBudget`, `NetworkPolicy`, StatefulSets con `volumeClaimTemplates` (`ReadWriteOnce`, Redis Dual con `requirepass`), `spec.ingressClassName: nginx` + bloqueo `403` de `/api/metrics*`/`/api/internal/*` y CronJob `senselab-mysql-encrypted-backup`.
- [x] **57.3 Eliminación de 10 Trampas N+1, Queries Acotados y Cierre Formal `FASE 22` (`PERF-07`, `PERF-08`, `PERF-09`, `FASE 22`):**
  - Protegidas con `whenLoaded()` / `relationLoaded()` y anotadas con `@mixin` todas las relaciones anidadas en los **10 API Resources verificados** (`Notificacion`, `HorarioRuta`, `TipoCuenta`, `TiqueteDetalle`, `SalidaInventario`, `EntradaInventario`, `DetalleSalidaInventario`, `DetalleEntradaInventario`, `PagoNomina`, `DetallePresupuesto`), certificados bajo excepción real `LazyLoadingViolationException` en `ResourcesZeroNPlusOneTest`.
  - Optimizados en SQL (`GROUP BY`/agregados condicionales/`HAVING`) y `chunkById(500)` + `bcmath`: `TaxReportingService` (barrido anual único en `resumenAnualTributario()` + `chunkById` en D-104/D-151), `AnomalyDetectionService`, `ChatbotService`, `ComplianceDashboardService`, `ReportingService` (1 sola consulta P&L) y `NominaEmpleadoService`.
  - Cerrada formalmente `FASE 22` vía **[ADR-003](docs/architecture/ADR-003-runtime-queues-scalability-v6.md)**: retirados `app/Traits/UseReadReplica.php`, `tests/Unit/Traits/UseReadReplicaTest.php`, conexión duplicada `mysql_read` y `config/horizon.php` (Decisiones D2 & D3).
- [x] **57.4 Saneamiento Git, Licencia Propietaria (estado histórico, migrado a Apache-2.0 el 2026-12-18) y Sincronización Documental Total (`OPS-04`, `DOC-01`, `FASE 43`):**
  - Descomentado `/vendor` en `.gitignore` y des-rastreados todos los archivos de `vendor/` (`git ls-files vendor/ | wc -l === 0`, preservando `vendor/` intacto en disco); retirados los 7 PDFs binarios de raíz (`0` PDFs en raíz).
  - Completado `.env.example` al **`100%` (`312/312` variables `env()` de `config/*.php`, `0` faltantes)** sin contraseñas ni certificados personales; unificada la licencia a **Proprietary** al cierre de esta fase (posteriormente migrada a Apache-2.0; los metadatos reflejan actualmente Apache-2.0); unificado dominio `api.scisenselab.com` en todo el repositorio.
  - Sincronizados `README.md`, `ESTADO_ACTUAL_PROYECTO.md`, `SECURITY.md`, `docs/KNOWN_WARNINGS.md`, `docs/INDICE_AUDITORIAS.md`, `docs/README.md`, `docs/PENDIENTES_PROYECTO.md`, `ROADMAP.md` y `CHANGELOG.md` con conteos deterministas y emitida el acta **[docs/CERTIFICACION_V6_GA_GO_NOGO.md](docs/CERTIFICACION_V6_GA_GO_NOGO.md)**.

#### Criterios de Aceptación (Definition of Done)
- ✅ `kustomize build kubernetes/overlays/{production,development}` (Kustomize v5.4.3) válido sin errores ni warnings obsoletos.
- ✅ `git ls-files vendor/ | wc -l` = **`0`** y `git ls-files '*.pdf' | wc -l` = **`0`**.
- ✅ `Dockerfile.frankenphp` no-root (`uid=1000`), `0` secretos en imagen, `50/50` requests en vivo con Octane + `OctaneMultiTenantIsolationTest` + `ResourcesZeroNPlusOneTest` (`LazyLoadingViolationException`) 100% en verde.
- ✅ **100%** del Checklist Go/No-Go verificado y certificado en [docs/CERTIFICACION_V6_GA_GO_NOGO.md](docs/CERTIFICACION_V6_GA_GO_NOGO.md).

---

## 9. Matriz de Trazabilidad 100% (74 Grupos de Auditoría + Pendientes Legacy → Fases 44–57)

| Bloque de Auditoría | IDs Verificados (`AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md`) | Fase(s) Destino en Este Roadmap | Cobertura |
|---|---|---|:---:|
| **Seguridad (`SEC-01`–`SEC-21`)** | `SEC-01,03,04,05,11,14,19` → **F44** · `SEC-02,06,12` → **F45** · `SEC-08` → **F46** · `SEC-10` → **F50** · `SEC-17` → **F51** · `SEC-09,13,15,16,21` → **F53** · `SEC-07,18,20` → **F54** | FASES 44, 45, 46, 50, 51, 53, 54 | **21 / 21 (100%)** |
| **Base de Datos (`DB-01`–`DB-10`)** | `DB-01,08` → **F47** · `DB-02,03,04,05,06,07,09,10` → **F48** | FASES 47, 48 | **10 / 10 (100%)** |
| **API / OpenAPI (`API-01`–`API-04`)** | `API-01,02,04` → **F52** · `API-03` → **F52, F53** | FASES 52, 53 | **4 / 4 (100%)** |
| **Dominio ERP CR (`DOM-01`–`DOM-16`)** | `DOM-01,02,03,04` → **F47** · `DOM-05,06,07,08` → **F49** · `DOM-09,10,11` → **F50** · `DOM-15` → **F45, F53** · `DOM-16` → **F54** · `DOM-12,13,14` → **F56** | FASES 45, 47, 49, 50, 53, 54, 56 | **16 / 16 (100%)** |
| **Performance / Colas (`PERF-01`–`PERF-12`)** | `PERF-01` → **F45, F57** · `PERF-02,03,04,05,06,10,12` → **F51** · `PERF-11` → **F54** · `PERF-07,08,09` → **F50, F57** | FASES 45, 50, 51, 54, 57 | **12 / 12 (100%)** |
| **Testing / QA (`QA-01`–`QA-05`)** | `QA-01,02,03,04,05` → **F55** | FASE 55 | **5 / 5 (100%)** |
| **DevOps / Supply Chain (`OPS-01`–`OPS-05`)** | `OPS-01,02,05` → **F46** · `OPS-03,04` → **F57** | FASES 46, 57 | **5 / 5 (100%)** |
| **Documentación (`DOC-01`)** | `DOC-01` → **F57** (y contratos OpenAPI/TS en **F52**) | FASES 52, 57 | **1 / 1 (100%)** |
| **Brechas Legacy Fases 1–43** | `F14.5.2` (BFG) → **F46** · `F15.5` (Envelope) → **F52** · `F17.1` (Swagger auth) → **F44** · `F18` (Versionado) → **F52** · `F19.2` (Pact) → **F55** · `F22` (Replicas/Horizon/OTel/Part.) → **F54, F57** · `F25.11` (Host Docker) → **F57** · `F26.1` (CCSS/SICERE) → **F56** · `DT-1` (`ModeloBus`) → **F48** | FASES 44–57 | **100% Cubiertas** |
| **TOTAL GENERAL** | **74 Grupos de Auditoría (`118` hallazgos) + 100% Fases Legacy Incompletas** | **FASES 44–57** | **✅ 100.0%** |

---

## 10. Tablero de KPIs y Criterios de Certificación por Release

| Indicador Clave (KPI) | Baseline `v5.6.1` (Hoy) | Meta `v5.7.0` | Meta `v5.8.0` | Meta `v5.9.0` | Meta `v5.10.0` | Meta `v6.0.0` GA |
|---|---:|---:|---:|---:|---:|---:|
| **Calificación Forense Global** | `5.4 / 10` | `7.2 / 10` | `8.3 / 10` | `9.0 / 10` | `9.3 / 10` | **`≥ 9.5 / 10`** |
| **Hallazgos P0 Críticos Abiertos** | `38` | `20` | `6` | `1` | `0` | **`0`** |
| **CVEs Activos (`composer` + `pnpm`)** | `56` (`33`+`23`) | **`0`** | `0` | `0` | `0` | **`0`** |
| **Bypass Auth / SSRF / Multi-Tenant P0** | `6` | **`0`** | `0` | `0` | `0` | **`0`** |
| **XML Hacienda v4.4 válidos XSD + XAdES** | `0%` | `0%` | **`100%`** | `100%` | `100%` | **`100%`** |
| **Columnas Monetarias CRC `decimal(10,2)`** | `20` | `20` | **`0`** (`18,2`) | `0` | `0` | **`0`** |
| **FKs Fiscales con `ON DELETE CASCADE`** | `35+` | `35+` | **`0`** (`RESTRICT`) | `0` | `0` | **`0`** |
| **Operaciones OpenAPI Fantasma (404/405)** | `176` (`25.7%`) | `176` | `176` | **`0`** | `0` | **`0`** |
| **Controladores Cumpliendo Regla 2 (Thin)** | `51.4%` (`56/109`) | `55%` | `60%` | **`100%`** | `100%` | **`100%`** |
| **Rutas Autenticadas Sensibles Sin RBAC** | `~70` | `~55` | `~55` | **`0`** | `0` | **`0`** |
| **Jobs Compatibles con Spatie + `retry_after`** | `0 / 10` | `0 / 10` | `3 / 10` | **`10 / 10`** | `10 / 10` | **`10 / 10`** |
| **Supresiones Comodín Nivel 0–8 en `phpstan.neon`** | `10+` (`42` total) | `10+` | `10+` | `10+` | **`0`** | **`0`** |
| **Tests CI Ejecutados en MySQL 8.0 Real** | `0%` (solo SQLite) | `0%` | `0%` | `0%` | **`100%`** | **`100%`** |
| **Modelos `BelongsToTenant` en Test Aislamiento** | `2 / 57` | `15 / 57` | `25 / 57` | `40 / 57` | **`57 / 57`** | **`57 / 57`** |
| **API Resources con Trampas N+1** | `10 / 81` | `10` | `10` | `10` | `10` | **`0 / 81`** |
| **Archivos `vendor/` Rastreados en Git** | `15,368` (`242 MB`) | `15,368` | `15,368` | `15,368` | `15,368` | **`0`** |

---

## 11. Protocolo de Gobernanza Anti-"Teatro de Calidad"

Para impedir que vuelvan a aparecer brechas entre lo marcado como `✅ COMPLETADA` y la realidad del código, **ninguna fase (44–57) puede marcarse como completada sin cumplir las 6 reglas de cierre**:

1. **Prueba de Comando Real Obligatoria:** Cada cierre de fase debe incluir en el PR la salida verificable de los comandos relevantes (`php artisan test` en MySQL 8, `./vendor/bin/phpstan analyse`, `composer audit`, `pnpm audit`, `OpenApiRouterParityTest`, `kubectl kustomize`).
2. **Prohibición Absoluta de Aserciones Permisivas:** Queda prohibido aprobar PRs que contengan `assertContains($status, [200, 201, 422])`, `assertGreaterThanOrEqual(0, ...)` o `assertTrue(true)` como verificación de negocio o seguridad.
3. **Prohibición de Comodines en `phpstan.neon`:** Ningún PR puede agregar regex genéricos a `ignoreErrors` ni desactivar `reportUnmatchedIgnoredErrors: true`.
4. **Cero Paquetes o Features Fantasma:** Está terminantemente prohibido marcar como implementada una herramienta (`Horizon`, `Octane`, `OpenTelemetry`, `GraphQL`, `/api/v2`, `SICERE`) salvo que su paquete exista en `composer.json` y tenga tests ejecutables en CI.
5. **Cumplimiento Continuo de las 4 Reglas de Antigravity:** Todo endpoint nuevo/editado requiere `BelongsToTenant` (si aplica), delegación en `Service` + `FormRequest`, atributos PHP 8 `#[OA\*]` verificados por `OpenApiRouterParityTest`, y cero placeholders/mocks en producción.
6. **Actualización Atómica de Documentación:** Cada release (`v5.7.0` → `v6.0.0`) actualiza simultáneamente este `ROADMAP.md`, `CHANGELOG.md` y `ESTADO_ACTUAL_PROYECTO.md` usando únicamente conteos obtenidos por script determinista.

---

# PARTE II — ROADMAP POST-GA: ERRADICACIÓN DE DEUDA TÉCNICA Y EVOLUCIÓN (`v6.1.0 → v6.3.0`)

> **Principio rector:** Con la seguridad P0, Hacienda v4.4, precisión financiera CRC, aislamiento multi-tenant (`63/63`), runtime FrankenPHP/Octane, Kubernetes endurecido y SSOT SemVer ya certificados en **`v6.0.0 GA` (`9.6 / 10`)**, el siguiente ciclo prioriza **eliminar de raíz la deuda técnica estructural, estática y de CI** antes de introducir nuevas capacidades de observabilidad avanzada y escalabilidad horizontal.

---

## 12. Radiografía Forense de la Deuda Técnica Vigente (`v6.0.0 GA` — 16 dic 2026)

Medición directa ejecutada sobre el código fuente en `v6.0.0 GA` (`3c2cbf07`, PHP `8.4.28` en Docker):

### 12.1 Inventario Cuantificado por Dimensión

| Código | Dimensión de Deuda Técnica | Medición Real en `v6.0.0 GA` | Impacto en Mantenibilidad / Riesgo | Fase Destino |
|---|---|---|---|---|
| **TD-01** | **Deuda Estática `phpstan-baseline.neon`** | **`3,034` errores** en `899` archivos (`1,329` Resources · `835` Models · `519` Services · `255` Controllers · `96` capas periféricas) | Oculta regresiones de tipado en archivos legados tocados parcialmente y bloquea la eliminación definitiva del baseline | **FASES 58, 60** |
| **TD-02** | **Ausencia de `declare(strict_types=1);`** | **`719 / 899` archivos (`80.0%`)** en `app/` sin modo estricto (`180` con `strict_types`, `20.0%`) | Permite coerción silenciosa `string ↔ int/float` en capas de dominio, riesgo en cálculos fiscales/financieros | **FASE 59** |
| **TD-03** | **Deriva PSR-12 (Laravel Pint)** | **`317` archivos** con issues de estilo en `app/` (`899`) + **`72` archivos** en `tests/` (`217`) | Diffs ruidosos en PRs; CI solo corre Pint sobre archivos cambiados o 2 subcarpetas en `push` | **FASE 59** |
| **TD-04** | **Desalineación de Workflows CI & Metadatos** | `phpstan.yml` invoca `phpstan-no-baseline.neon`; `ci-cd.yml`/`code-analysis.yml` no validan Pint global; `ParametroPlanilla` es el único modelo (`1/110`) sin factory; `composer.json`/`package.json` mezclan `SenseLab-dev` vs `jeremy-sud` y `senselab.com` vs `scisenselab.com`; `KNOWN_WARNINGS.md` conserva cifras `v5.10.0` | Falsos rojos en workflow `phpstan.yml`, drift silencioso de formato y fricción operativa | **FASE 59** |
| **TD-05** | **"God Services" y Modelos Gordos (`>= 500 LOC`)** | **`31` archivos `>= 500 LOC`** en `app/` — top 5: `XmlComprobanteBuilder` (`1,723`), `VentaService` (`1,244`), `OrdenCompraService` (`1,023`), `TaxReportingService` (`1,015`), `PredictionService` (`916`); `DataRetentionPolicy` (`583 LOC`) mezcla modelo + motor de ejecución | Alta carga cognitiva, cambios acoplados de alto riesgo y baja testabilidad unitaria aislada | **FASE 61** |
| **TD-06** | **Dualidad de Namespaces HTTP (`API/` vs `Api/V1/`)** | Conviven `Controllers/API/` (`94`), `Controllers/Api/V1/` (`5`: `HaciendaController` + 4 IA), raíz (`11`) y `Testing/` (`1`) | Riesgo de colisión/confusión case-sensitive en Linux vs macOS/Windows y reglas de autoload inconsistentes | **FASE 62** |
| **TD-07** | **Fragmentación de Envelopes HTTP (`ApiResponse`)** | Solo **`10` controladores** usan helpers de `ApiResponse`; **`95`** construyen `response()->json(...)` manualmente | Variación entre `{success, data}`, `{status: 'success', data}` y formatos de paginación para frontends | **FASE 62** |
| **TD-08** | **Telemetría Pre-Sunset de Alias Deprecados (`ADR-002`)** | **`14` patrones deprecados** en `SunsetMonitorMiddleware` (Sunset `2027-03-14`) sin contadores Prometheus ni endpoint de diagnóstico | Imposible certificar tráfico cero por inquilino/alias antes de apagar las rutas legadas | **FASE 62** |
| **TD-09** | **Legado Retirable y Brechas QA Avanzadas** | Tabla `hacienda_comprobantes` deprecada desde FASE 47; Pact PHP requiere `ext-ffi` (causa de tests skipped en Docker); k6 fuera de CI staging; Mutation Testing MSI mínimo en `60%` | Código/esquema muerto arrastrado y verificación de contratos/rendimiento manual | **FASES 60, 63** |
| **TD-10** | **Diferidos `ADR-003` & Deuda Operativa de Producción** | `OpenTelemetry SDK` OTLP/HTTP y `Database Partitioning` (`PARTITION BY`) diferidos en ADR-003; host vivo `api.scisenselab.com` aún en PHP-FPM/Nginx (cutover FrankenPHP/Octane + rotación D6 pendientes); `0` tags SemVer en `origin` (solo `v1.0.0` local) | Observabilidad limitada a logs/trazas ligeras y brecha entre runtime certificado y host vivo | **FASES 64, 65** |

### 12.2 Desglose Exacto de `phpstan-baseline.neon` (`3,034` errores)

| Capa / Directorio | Errores | % del Total | Causa Dominante Verificada | Meta `v6.1.0` |
|---|---:|---:|---|---:|
| `app/Http/Resources` | **1,329** | 43.8% | `property.notFound` por ausencia de `@mixin \App\Models\...` en ~71 Resources | **`0`** (`FASE 58`) |
| `app/Models` | **835** | 27.5% | `missingType.generics` en relaciones (`BelongsTo`/`HasMany`/`HasOne`/`BelongsToMany`), scopes `Builder<static>` y `HasFactory` | **`0`** (`FASES 58/60`) |
| `app/Services` | **519** | 17.1% | `argument.type` (`numeric-string` en `bcmath`), `property.nonObject` (`XmlComprobanteBuilder`: `128`, `VentaService`: `64`, `OrdenCompraService`: `57`, `Pago*Service`: `76`) | **`0`** (`FASE 60`) |
| `app/Http/Controllers` | **255** | 8.4% | Tipos de retorno / propiedades de modelos y requests sin estrechar | **`0`** (`FASE 60`) |
| **10 Capas Periféricas** (`Requests` `38`, `Policies` `32`, `Console` `9`, `Scopes` `6`, `Rules` `4`, `Jobs` `2`, `Traits` `2`, `Middleware` `1`, `Observers` `1`, `Providers` `1`) | **96** | 3.2% | Anotaciones de genéricos y chequeos de nulabilidad | **`0`** (`FASE 58`) |
| **TOTAL BASELINE** | **`3,034`** | **100.0%** | **`1,432` `property.notFound` · `877` `missingType.generics` · `473` `argument.type` · `146` `property.nonObject` · `106` otros** | **`0` (Baseline eliminado)** |

---

## 13. Mapa Maestro Post-GA: Bloques 6–8 (`FASES 58–65`)

```mermaid
flowchart LR
    V600["v6.0.0 GA Certificado\nNota: 9.6 / 10\nPHPStan Baseline: 3,034\nstrict_types: 20% | Pint: 389"] --> V610["Bloque 6 - v6.1.0\nFASES 58-60 (~58h)\nFOCO #1: DEUDA TECNICA\nBaseline 3,034 -> 0\nstrict_types 100% | Pint 0\nCI Reparado | MSI >= 75%"]
    V610 --> V620["Bloque 7 - v6.2.0\nFASES 61-63 (~58h)\nDEUDA ESTRUCTURAL & API\nDescomposicion God Services\nApi/V1 -> API | ApiResponse\nTelemetria Pre-Sunset ADR-002\nRetiro Legado & Pact/k6 CI"]
    V620 --> V630["Bloque 8 - v6.3.0 / Pre-v7\nFASES 64-65 (~50h)\nOBSERVABILIDAD & OPERACION\nOpenTelemetry OTLP/HTTP\nPartitioning & Cold Archive\nCutover Octane | Tags | Sunset"]
```

| Fase | Bloque / Release | Prioridad | Nombre de la Fase | Esfuerzo | Depende de | IDs de Deuda Cerrados |
|---|---|---|---|:---:|---|---|
| **FASE 58** | Bloque 6 (`v6.1.0`) | ✅ **COMPLETADA** | Reducción Masiva `phpstan-baseline.neon` Oleada 1: `Resources`, Capas Periféricas y `Models` (`3,034 → 596`, `-80.4%`) | 20 h | `v6.0.0 GA` | `TD-01 [Oleada 1]` |
| **FASE 59** | Bloque 6 (`v6.1.0`) | ✅ **COMPLETADA** | `declare(strict_types=1)` al `100%`, Pint PSR-12 Global (`0` issues), Reparación CI y Saneamiento de Metadatos | 16 h | FASE 58 | `TD-02`, `TD-03`, `TD-04` |
| **FASE 60** | Bloque 6 (`v6.1.0`) | ✅ **COMPLETADA** | Erradicación Total `phpstan-baseline.neon` (`595 → 0`: `Services` + `Controllers`), Retiro Traits Muertos y Mutation Testing **`86.73% MSI`** | 22 h | FASE 59 | `TD-01 [Cierre 0]`, `TD-09 [MSI]` |
| **FASE 61** | Bloque 7 (`v6.2.0`) | ✅ **COMPLETADA** | Descomposición Modular de "God Services" (`XmlComprobanteBuilder`, `Venta`, `OrdenCompra`, `TaxReporting`, `Prediction`, Tier 2 `>750 LOC` y `DataRetentionPolicy`) | 26 h | FASE 60 | `TD-05` |
| **FASE 62** | Bloque 7 (`v6.2.0`) | ✅ **COMPLETADA** | Consolidación `Api/V1` → `API`, Adopción Uniforme `ApiResponse` y Telemetría Pre-Sunset (`ADR-002`) | 18 h | FASE 60 | `TD-06`, `TD-07`, `TD-08` |
| **FASE 63** | Bloque 7 (`v6.2.0`) | ✅ **COMPLETADA** | Retiro de Tabla Legada `hacienda_comprobantes`, Pact CI (`ext-ffi`), k6 Automatizado en Staging y Limpieza Tests Skipped | 14 h | FASES 61, 62 | `TD-09` |
| **FASE 64** | Bloque 8 (`v6.3.0`) | ✅ **COMPLETADA** | OpenTelemetry SDK + Exportador OTLP/HTTP Real (`traceparent` W3C) y Archivado Frío Cifrado S3 + Read/Write Split | 28 h | FASE 62 | `TD-10 [ADR-003]` |
| **FASE 65** | Bloque 8 (`v6.3.0` / `v7.0.0`) | 🗓️ **EN VENTANA OPERATIVA** *(tooling/gates ✅)* | Cutover Productivo FrankenPHP/Octane (`api.scisenselab.com`), Rotación D6, Tags SemVer Git y Apagado Sunset (`2027-03-14`) | 22 h | FASES 62, 64 | `TD-10 [Operación]`, `ADR-002 [Sunset]` |
| | | | **TOTAL ROADMAP POST-GA (`v6.1.0 → v6.3.0`)** | **~166 h** | | **10/10 Dimensiones de Deuda Técnica (`TD-01`–`TD-10`)** |

---

## 14. Bloque 6 — Release `v6.1.0`: Erradicación de Deuda Estática, Tipado Estricto y Higiene CI (`FASES 58–60` — Foco Principal)

> **Meta del Release (`v6.1.0` · Foco Exclusivo en Deuda Técnica · ~58 horas):** Eliminar el **100% de la deuda estática (`phpstan-baseline.neon` de `3,034 → 0`)**, llevar `declare(strict_types=1);` de `20% → 100%`, erradicar los `389` issues de formato Pint PSR-12, reparar todos los workflows CI desalineados y elevar el Mutation Testing (`MSI ≥ 75%`) en el núcleo financiero/fiscal — **sin introducir cambios rupturistas en contratos HTTP**.

---

### ✅ FASE 58 — Reducción Masiva `phpstan-baseline.neon` Oleada 1: `Resources`, Capas Periféricas y `Models` (`v6.1.0` — COMPLETADA 2026-12-16)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `20 h` · **Depende de:** `v6.0.0 GA`
- **IDs cerrados:** `TD-01 [Oleada 1: 3,034 → 596, reducción -80.4%]`
- **Reglas impactadas:** Regla 4 (Zero Placeholders) + Protocolo Anti-Comodines PHPStan L8

#### Tareas Completadas
- [x] **58.1 Cero Errores en `app/Http/Resources` (`1,329 → 0`, `-43.8%` del baseline):**
  - Añadido `@mixin \App\Models\<Modelo>` exacto en los 70+ API Resources restantes (y `LengthAwarePaginator` en `HaciendaComprobanteCollection`), guardas de nulabilidad en `whenLoaded()`, casts explícitos en `number_format()` / `str_pad()` / `json_decode()`, y acceso seguro vía `getAttribute()` en atributos legados y timestamps `creado_en`/`actualizado_en` para preservar al 100% los contratos JSON.
  - Mantenidas intactas la estructura JSON serializada y las guardas `whenLoaded()` / `relationLoaded()` verificadas por `ResourcesZeroNPlusOneTest`.
- [x] **58.2 Capas Periféricas a CERO Errores de Tipado (`96 → 2` avisos `trait.unused`, `0` errores de tipado):**
  - Llevadas a `0` absoluto: `app/Http/Requests` (`38 → 0`), `app/Policies` (`32 → 0`), `app/Console/Commands` (`9 → 0`), `app/Scopes` (`6 → 0`, corrigiendo bug real en `CustomSoftDeletingScope::addWithTrashed(false)`), `app/Rules` (`4 → 0`), `app/Jobs` (`2 → 0`), `app/Http/Middleware` (`1 → 0`), `app/Observers` (`1 → 0`) y `app/Providers` (`1 → 0`).
  - Limpiados los errores de tipado en `app/Traits` (`BelongsToTenant`, `HasPermissionCache` + `Usuario::loadPermissionsFromDatabase()`, `HasCacheableQueries`); únicamente permanecen 2 avisos `trait.unused` (`HasAuditableEvents` opt-in y `HasSafeErrorHandling` legado a retirar en FASE 60/62).
- [x] **58.3 Genéricos Eloquent y PHPDocs Reales en `app/Models` (`835 → 0`, superando la meta `≤ 120`):**
  - Tipadas 552 relaciones y scopes locales en 102 modelos con genéricos estándar Larastan (`BelongsTo<Related, $this>`, `HasMany<Related, $this>`, `HasOne<Related, $this>`, `BelongsToMany<Related, $this>`, `MorphTo<Model, $this>`, `Builder<static>`) y corregidos los 30 errores restantes en 15 modelos (incluyendo nulabilidad de cadena padre en `CuentaContable`), reduciendo adicionalmente `app/Services` de `519 → 344` (`-175`) por inferencia de tipos.
- [x] **58.4 Ratchet Intermedio:** Regenerado `phpstan-baseline.neon` (`3,034 → 596` errores) y rebajado `MAX_ALLOWED_BASELINE_ERRORS` en `scripts/check-phpstan-baseline.php` y `AntigravityRulesComplianceTest` de `3,034` → **`596`** (muy por debajo del techo `≤ 900`).

#### Criterios de Aceptación (Definition of Done)
- ✅ `phpstan-baseline.neon` contiene **`0` entradas** en `app/Http/Resources/`, `app/Models/`, `app/Http/Requests/`, `app/Policies/`, `app/Console/`, `app/Scopes/`, `app/Rules/`, `app/Jobs/`, `app/Http/Middleware/`, `app/Observers/` y `app/Providers/` (y `0` errores de tipado en `app/Traits/`).
- ✅ `vendor/bin/phpstan analyse --memory-limit=2G` retorna `[OK] No errors` con `0` comodines y techo rebajado a **`596`**.
- ✅ Suite completa PHPUnit (`--fail-on-deprecation`) 100% en verde.

---

### ✅ FASE 59 — `declare(strict_types=1)` al `100%`, Pint PSR-12 Global y Saneamiento CI/Metadatos (`v6.1.0` — COMPLETADA 2026-12-16)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `16 h` · **Depende de:** FASE 58
- **IDs cerrados:** `TD-02`, `TD-03`, `TD-04`

#### Tareas Completadas
- [x] **59.1 Adopción Progresiva de `declare(strict_types=1);` al `100%` en `app/` (`180 → 899/899` archivos):**
  - Activado `declare(strict_types=1);` en los `719` archivos restantes de `app/` por oleadas (`Wave A`: `563` archivos en Models, Requests, Resources, Policies, DTOs, Traits, etc.; `Wave B`: `156` archivos en Services y Controllers), capturando y corrigiendo 6 coerciones implícitas `Stringable → string` en `ComprobanteElectronicoCreateDTO` y `WebhookCreateDTO` + 2 coerciones reales en runtime (`RutaService::calcularTarifa()` y `EncryptionService::decrypt()`).
  - Añadido guardián automatizado `all_app_php_files_declare_strict_types` (y `all_eloquent_models_have_matching_factories`) en `tests/Architecture/AntigravityRulesComplianceTest.php`.
- [x] **59.2 Limpieza Total PSR-12 con Laravel Pint (`544` issues corregidos en `1,481` archivos → `0` issues):**
  - Ejecutado `vendor/bin/pint app/ tests/ database/ config/ routes/ scripts/` dejando `1,481 / 1,481` archivos en estado `PASS (0 style issues)`.
  - Actualizados `.github/workflows/ci-cd.yml` y `.github/workflows/code-analysis.yml` para exigir `vendor/bin/pint --test app/ tests/ database/ config/ routes/ scripts/` en todo `push` y `pull_request` (retirando el alcance parcial `app/Services/Payroll app/Services/Http`).
- [x] **59.3 Reparación de `.github/workflows/phpstan.yml`, `ParametroPlanillaFactory` y Metadatos:**
  - Reparado `.github/workflows/phpstan.yml` para ejecutar `php scripts/check-phpstan-baseline.php` + `vendor/bin/phpstan analyse --configuration=phpstan.neon --memory-limit=2G` como gate real y mantener el reporte/métricas sin baseline únicamente como artefacto informativo (`continue-on-error: true`).
  - Creado `database/factories/ParametroPlanillaFactory.php` y añadido `HasFactory` con genérico en `App\Models\ParametroPlanilla`, alcanzando **`110/110` modelos con factory verificada** (`CostaRicaPayrollCalculatorTest::parametro_planilla_factory_creates_valid_regulatory_records` + `AntigravityRulesComplianceTest`).
  - Unificadas las URLs en `composer.json` y `package.json` (`https://scisenselab.com` y `https://github.com/jeremy-sud/Senselab_Core_API`) y actualizado `docs/KNOWN_WARNINGS.md` con métricas actuales de `v6.0.0 GA` / FASES 58–59.

#### Criterios de Aceptación (Definition of Done)
- ✅ `docker compose exec -T php vendor/bin/pint --test app/ tests/ database/ config/ routes/ scripts/` retorna `PASS (0 style issues)` sobre `1,481` archivos.
- ✅ `100%` (`899/899`) de archivos en `app/` declaran `declare(strict_types=1);`, blindado por `AntigravityRulesComplianceTest`.
- ✅ `110/110` modelos poseen factory correspondiente en `database/factories/` verificada por tests automatizados.

---

### ✅ FASE 60 — Erradicación Total `phpstan-baseline.neon` (`595 → 0`) y Mutation Testing `MSI ≥ 75%` (`v6.1.0` — COMPLETADA 2026-12-20)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `22 h` · **Depende de:** FASE 59
- **IDs cerrados:** `TD-01 [Cierre definitivo: 3,034 → 0 baseline]`, `TD-09 [Mutation Testing 86.73% MSI]`

#### Tareas Completadas
- [x] **60.1 Cero Errores en `app/Services` (`343 → 0`):**
  - Creado helper estricto de precisión arbitraria `App\Support\Money\BcMath` (`decimal()`, `round()`, `abs()` retornando `numeric-string`), delegando aritmética financiera/fiscal en los 13 servicios monetarios/inventario/Hacienda (`AsientoContableService`, `ConciliacionBancariaService`, `EntradaInventarioService`, `SalidaInventarioService`, `MovimientoBancarioService`, `OrdenCompraService`, `VentaService`, `PagoCuentaCobrarService`, `PagoCuentaPagarService`, `PagoService`, `TaxReportingService`, `XmlComprobanteBuilder`, `TipoCambioHistorialService`).
  - Corregidos los remanentes de tipado estricto en `BaseService`, servicios de IA (`CabysClassifierService`, `ContentGeneratorService`, `CreditScoringService`, `GeminiService`, `OCRService`, `PredictionService`), seguridad/auth (`MfaService`, `TotpService`, `SafeWebhookHttpClient`), Hacienda (`ComprobanteRecibidoElectronicoService`, `XadesEpesSigner`) y el resto de servicios ERP.
- [x] **60.2 Cero Errores en `app/Http/Controllers` (`250 → 0`) y Retiro de Traits Muertos (`2 → 0`):**
  - Añadido helper `Controller::authenticatedUser(?Request $request = null): Usuario` (lanza `AuthenticationException`), ampliado `ApiResponse::paginatedResponse()` a `Illuminate\Contracts\Pagination\LengthAwarePaginator` y añadido `@template TModel of Model` en `HasEmpresaContext::scopeEmpresa()`.
  - Migrados 18 controladores tenant-scoped a `resolveEmpresaOrFail()`, 17 controladores a `authenticatedUser()` y tipados los 9 controladores de casos borde (`Prediction`, `DetalleEntrada/SalidaInventario`, `DetallePresupuesto`, `TenantPortal`, `TransportSelfServiceTicket`, `TransportTripSeat`, `ComprobanteElectronico`, `Gdpr`).
  - Retirados los 2 traits muertos sin uso (`HasSafeErrorHandling` sustituido por `ApiResponse` y `HasAuditableEvents` sustituido por `HasAuditFields`), actualizados `InstallSecurityFeatures` y tests (`AuditGranularTest`, `StructuredLoggingTest`, `AntigravityRulesComplianceTest`).
- [x] **60.3 Eliminación Definitiva de `phpstan-baseline.neon` (`MAX_ALLOWED_BASELINE_ERRORS = 0`):**
  - Eliminado `phpstan-baseline.neon` del repositorio y retirado su `include` de `phpstan.neon`.
  - Actualizados `scripts/check-phpstan-baseline.php`, `tests/Architecture/AntigravityRulesComplianceTest.php` y `.github/workflows/phpstan.yml` para prohibir `phpstan-baseline.neon`, `ignoreErrors:` y cualquier comodín (`MAX_ALLOWED_BASELINE_ERRORS = 0`).
  - Verificado `vendor/bin/phpstan analyse --configuration=phpstan.neon --memory-limit=2G` con **`[OK] No errors`** en PHPStan Nivel 8 puro sobre `898` archivos.
- [x] **60.4 Endurecimiento de Mutation Testing (`Infection PHP`) en Núcleo Crítico (`86.73% MSI`):**
  - Corregido esquema `@conditional_negotiation` en `infection.json5`, añadido `app/Support/Money` y elevados umbrales en `infection.json5`, `.github/workflows/mutation-testing.yml` y `Makefile` a **`--min-msi=75 --min-covered-msi=85`**.
  - Creadas/endurecidas 9 suites unitarias deterministas (`BcMathTest`, `BasePolicyTest`, `TotpServiceTest`, `ClaveNumericaGeneratorTest`, `RateLimiterTest`, `SafeWebhookHttpClientTest` con verificación real de `CURLOPT_RESOLVE`/`CURLOPT_PROTOCOLS`/`CURLOPT_REDIR_PROTOCOLS`, `ExternalApiCircuitBreakerTest`, `CrIdentificacionTest`, `CrTelefonoTest`).
  - Ejecución real verificada con `Infection 0.32.7 + PCOV`: **`647 / 746` mutantes eliminados, `100%` cobertura, `86.73% MSI` / `86.73% Covered MSI`** (`BcMath` `100%`, `BasePolicy` `94.3%`, `CrTelefono` `91.7%`, `TotpService` `88.0%`, `RateLimiter` `88.0%`, `CrIdentificacion` `87.5%`, `ClaveNumericaGenerator` `87.1%`, `SafeWebhookHttpClient` `81.0%`).
- [x] **60.5 Cierre SemVer `v6.1.0` y Parcheo Supply Chain (`0` CVEs):**
  - Remediados 28 advisories de Composer (`guzzlehttp/guzzle 7.19.1`, `symfony/* 7.4.27`, `symfony/psr-http-message-bridge 8.2.2`) y 1 CVE crítico de pnpm (`vite 7.3.8`) → **`composer audit --locked` = `0` / `pnpm audit` = `0`**.
  - Ejecutado `make version-bump VERSION=6.1.0` sincronizando `25` archivos SSOT/runtime/infra + regeneración de OpenAPI `v6.1.0` y contratos TypeScript (`34 schemas, 455 endpoints`), validado con Quality Gate completo en Docker.

#### Criterios de Aceptación (Definition of Done)
- ✅ **`phpstan-baseline.neon` eliminado (`0` errores)** — `vendor/bin/phpstan analyse --configuration=phpstan.neon` = `[OK] No errors` en Nivel 8 puro (`0` baseline, `0` comodines).
- ✅ Mutation Testing Infection alcanza **`86.73% MSI` / `86.73% Covered MSI`** (`100%` cobertura) en el núcleo crítico, superando `≥ 75%` / `≥ 85%`.
- ✅ `php scripts/check-version-consistency.php` valida **`6.1.0`** en `25` archivos, `composer audit --locked` y `pnpm audit` = **`0` CVEs**, Pint PSR-12 **`PASS (1,486 archivos)`**, `route:cache` OK y suite PHPUnit completa (`--fail-on-deprecation`) 100% en verde.

---

## 15. Bloque 7 — Release `v6.2.0`: Deuda Estructural, Descomposición de God Services y Unificación HTTP (`FASES 61–63`)

> **Meta del Release (`v6.2.0` · ~58 horas):** Atacar la deuda arquitectónica interna que impacta la velocidad de evolución: descomponer los servicios monolíticos de >1,000 LOC, eliminar la dualidad de namespaces y envelopes HTTP, instrumentar telemetría real para el Sunset de alias `ADR-002`, y retirar código/tablas legadas.

---

### ✅ FASE 61 — Descomposición Modular de "God Services" y Modelos Gordos (`v6.2.0` — COMPLETADA 2026-12-29)

- **Prioridad:** MEDIA-ALTA (P2) · **Esfuerzo:** `26 h` · **Depende de:** FASE 60
- **IDs cerrados:** `TD-05`

#### Tareas Completadas
- [x] **61.1 Modularización de `XmlComprobanteBuilder` (`1,714 → 183 LOC`):**
  - Extraídos 8 builders cohesivos bajo `app/Services/Hacienda/Xml/Sections/`: `XmlNodeFactory` (`158`), `XsdSchemaValidator` (`148`), `EmisorReceptorSectionBuilder` (`265`), `ImpuestoLineaSectionBuilder` (`329`), `RepReciboPagoSectionBuilder` (`61`), `DetalleLineaSectionBuilder` (`250`), `ResumenFacturaSectionBuilder` (`198`) e `InformacionReferenciaSectionBuilder` (`137`), manteniendo 100% validación contra los 9 XSD v4.4.
- [x] **61.2 Descomposición de Orquestadores ERP (`VentaService` `1,243 → 395`, `OrdenCompraService` `1,024 → 314`, `TaxReportingService` `993 → 105`):**
  - `VentaService`: separados `VentaAccountingRecorder`, `VentaElectronicInvoiceOrchestrator`, `VentaPdfReportBuilder`, `VentaCancellationService` y `VentaStockDetailProcessor` bajo `app/Services/Ventas/`.
  - `OrdenCompraService`: extraídos `OrdenCompraReceptionService` y `KardexReplayService` bajo `app/Services/Compras/`.
  - `TaxReportingService`: separados `TaxCurrencyConverter`, `DeclaracionD104Calculator`, `DeclaracionD151Exporter` y `ResumenAnualTributarioAggregator` bajo `app/Services/Tax/`.
- [x] **61.3 Adelgazamiento de `DataRetentionPolicy` (`619 → 198 LOC`) y `PredictionService` (`915 → 95 LOC`):**
  - Extraído motor de ejecución (`execute`, `executeHardDelete`, `executeSoftDelete`, `executeAnonymize`, `executeArchive`, `validatePolicyRules`, `getAffectedRecordsCount`) hacia `App\Services\Compliance\DataRetentionExecutionService` e inyectado en `ComplianceDashboardService`, dejando el modelo `DataRetentionPolicy` limpio en `198 LOC`.
  - Dividido `PredictionService` en `DemandForecastCalculator` y `InventoryAlertAnalyzer` bajo `app/Services/AI/Prediction/`.
- [x] **61.4 Descomposición Tier 2 de los 5 servicios restantes `> 750 LOC` (`0` servicios `> 750 LOC` en todo `app/Services/`):**
  - `CostaRicaPublicApiService` (`825 → 356 LOC` → `HaciendaCatalogAndRateClient` + `RecopePublicApiClient`), `TransportSelfServiceTicketService` (`815 → 427 LOC` → `TransportCreditNoteIssuer` + `TransportFailedBookingVerifier`), `FirmaDigitalService` (`785 → 423 LOC` → `Pkcs12CertificateLoader`), `XadesEpesSigner` (`763 → 355 LOC` → `XadesCertificateHelper` + `XadesSignedPropertiesBuilder`) y `ConciliacionBancariaService` (`759 → 548 LOC` → `BankStatementCsvParser`).

#### Criterios de Aceptación (Definition of Done)
- ✅ **`0` servicios en `app/Services/` superan `750 LOC`** (todos los servicios refactorizados quedaron `≤ 548 LOC`); `DataRetentionPolicy` modelo = **`198 LOC` (`< 200 LOC`)**, blindado en `AntigravityRulesComplianceTest`.
- ✅ `100%` de tests financieros, Hacienda XSD/XAdES, inventario, compliance GDPR/CNPT, transporte, APIs CR e IA en verde en SQLite y MySQL 8.0 preservando compatibilidad de constructores.

---

### ✅ FASE 62 — Consolidación `Api/V1` → `API`, Uniformidad `ApiResponse` y Telemetría Pre-Sunset (`v6.2.0` — COMPLETADA 2026-12-29)

- **Prioridad:** MEDIA-ALTA (P2) · **Esfuerzo:** `18 h` · **Depende de:** FASE 60
- **IDs cerrados:** `TD-06`, `TD-07`, `TD-08`
- **Reglas impactadas:** Regla 2 (Service Layer), Regla 3 (OpenAPI/Swagger)

#### Tareas Completadas
- [x] **62.1 Unificación de Namespace de Controladores (`Api/V1/` → `API/`):**
  - Migradas las 5 clases de `app/Http/Controllers/Api/V1/` (`HaciendaController` y los 4 controladores IA `AnomalyController`, `CabysController`, `ContentController`, `CreditController`) al árbol único `app/Http/Controllers/API/` manteniendo intactas las URIs HTTP canónicas `/api/v1/hacienda/*` y `/api/ai/*`, actualizando `routes/api/{fe,ai}.php`, `phpmd.baseline.xml` y tests.
  - Eliminada la carpeta `app/Http/Controllers/Api/` (erradicando el riesgo case-sensitive en Linux) y blindado vía `AntigravityRulesComplianceTest`.
- [x] **62.2 Estandarización Progresiva de `ApiResponse` (sin breaking changes):**
  - Extendido `ApiResponse::successResponse()` con parámetro opcional `array $meta = []` y adoptados los helpers uniformes en los 4 controladores IA consolidados, `QueueObservabilityController` y `DeprecationObservabilityController` preservando compatibilidad retroactiva de claves JSON.
- [x] **62.3 Telemetría Pre-Sunset de los 14 Alias Deprecados (`ADR-002`):**
  - Creado `App\Services\Observability\DeprecationTelemetryService` con cardinalidad estrictamente acotada a `SunsetMonitorMiddleware::DEPRECATED_ALIASES` (`14` patrones) sobre Redis DB 1 (`HINCRBY`/`SADD`/`HSET`, TTL 30 días, fallback `Cache`) y conectado en modo fail-open a `SunsetMonitorMiddleware`.
  - Publicadas métricas Prometheus `senselab_api_deprecated_requests_total{instance,alias,successor}` y `senselab_api_deprecated_days_until_sunset{instance,sunset_date}` en `MetricsController` (`GET /api/metrics`).
  - Creado `App\Http\Controllers\API\DeprecationObservabilityController` (`GET /api/observabilidad/deprecations`, protegido por `auth:sanctum` + `throttle:60,1` + `permission:ver-configuracion` + `#[OA\Get]`), regenerados OpenAPI/TS (`456` endpoints) y cubierto con `DeprecationTelemetryTest` y `DeprecationTelemetryServiceTest`.

#### Criterios de Aceptación (Definition of Done)
- ✅ `0` archivos bajo `app/Http/Controllers/Api/` (`100` controladores en árbol único `API/`).
- ✅ `GET /api/metrics` y `GET /api/observabilidad/deprecations` reportan en tiempo real hits por alias, conteo de tenants activos y días restantes pre-Sunset (`2027-03-14`).
- ✅ `OpenApiRouterParityTest` pasa con `0` ops fantasma y `0` colisiones (`456` paths / `681` ops / `34` schemas).

---

### ✅ FASE 63 — Retiro Limpio de Legado y Automatización QA Avanzada (`v6.2.0` — COMPLETADA 2026-12-29)

- **Prioridad:** MEDIA (P2) · **Esfuerzo:** `14 h` · **Depende de:** FASES 61, 62
- **IDs cerrados:** `TD-09`

#### Tareas Completadas
- [x] **63.1 Retiro Seguro de la Tabla Legada `hacienda_comprobantes`:**
  - Creada migración reversible multi-DB `database/migrations/2026_12_29_000001_drop_legacy_hacienda_comprobantes_table.php` con backfill defensivo hacia `comprobantes_electronicos_fe` antes de `Schema::dropIfExists('hacienda_comprobantes')` y recreación completa en `down()` (verificada en SQLite y MySQL 8.0).
  - Eliminados `app/Models/HaciendaComprobante.php`, `database/factories/HaciendaComprobanteFactory.php`, `app/Http/Resources/Api/` y `app/Http/Requests/Api/`, limpiadas referencias en `config/audit.php`, `InstallSecurityFeatures`, `HaciendaIntegrationTest`, `SchemaIntegrityHardeningTest` y blindado el retiro en `AntigravityRulesComplianceTest`.
- [x] **63.2 Habilitación Pact Provider CI (`ext-ffi`) y k6 Programado en Staging:**
  - Actualizado `.github/workflows/contract-tests.yml` agregando el job `provider-verification` con PHP 8.4 + `ext-ffi` (`ffi.enable=true`), servidor efímero `:8080`, descarga de artefactos Pact y ejecución `Contract-Provider --fail-on-skipped` (todas las actions fijadas a SHA de 40 caracteres).
  - Creado `.github/workflows/load-smoke-staging.yml` (programado 2 veces por semana + `workflow_dispatch`) ejecutando `grafana/k6:0.55.0` sobre `tests/Load/smoke-test.js` contra staging con degradación controlada si faltan secrets.
- [x] **63.3 Auditoría y Limpieza de Tests Skipped:**
  - Eliminados comentarios `markTestSkipped` obsoletos en `FacturacionElectronicaE2ECasosEdgeTest.php` y convertidos `envio_a_hacienda_retorna_respuesta_exitosa` y `consulta_estado_comprobante_enviado` en `FacturacionElectronicaE2ETest.php` a pruebas deterministas con `Http::fake()` ejercitando `HaciendaApiClient` real (`35 → 33` skipped totales; solo permanecen Pact sin `ext-ffi` local y Sandbox Hacienda sin credenciales).

#### Criterios de Aceptación (Definition of Done)
- ✅ `contract-tests.yml` ejecuta Pact Consumer + Provider con `ext-ffi` exclusivo en CI (`--fail-on-skipped`) y `load-smoke-staging.yml` automatiza k6 smoke.
- ✅ `0` referencias activas a `hacienda_comprobantes` / `HaciendaComprobante` en `app/` y migración de retiro verificada reversible en SQLite y MySQL 8.0.

---

## 16. Bloque 8 — Release `v6.3.0` / Pre-`v7.0.0`: OpenTelemetry OTLP, Escalabilidad, Cutover y Sunset (`FASES 64–65`)

> **Meta del Release (`v6.3.0` → preparación `v7.0.0` · ~50 horas):** Cerrar formalmente los dos diferidos de [ADR-003](docs/architecture/ADR-003-runtime-queues-scalability-v6.md), ejecutar el cutover controlado del host productivo a FrankenPHP/Octane, normalizar tags SemVer en Git y completar el apagado planificado de alias deprecados (`2027-03-14`).

---

### ✅ FASE 64 — OpenTelemetry SDK OTLP/HTTP Real y Escalabilidad de Datos (`v6.3.0` — COMPLETADA 2026-12-30)

- **Prioridad:** MEDIA (P3) · **Esfuerzo:** `28 h` · **Depende de:** FASE 62
- **IDs cerrados:** `TD-10 [Cierre definitivo diferidos ADR-003]`

#### Tareas Completadas
- [x] **64.1 OpenTelemetry SDK + Exportador OTLP/HTTP Real (`ADR-003`):**
  - Instalados `open-telemetry/sdk ^1.21` (`1.21.0`) y `open-telemetry/exporter-otlp ^1.8` (`1.8.0`) sobre transporte OTLP/HTTP `application/json` (PSR-18/Guzzle, sin `ext-grpc` ni `ext-protobuf`, **`0 CVEs`**).
  - Creado `App\Services\Observability\OpenTelemetryTracerService` con soporte W3C `traceparent`/`tracestate` integrado en `TracingMiddleware` y `config/cors.php`, atributos normalizados (`http.request.method`, `http.route`, `http.response.status_code`, `senselab.api.version`, `senselab.tenant.id`, `senselab.api.deprecated`, `senselab.api.successor`), redacción PII, fail-open garantizado y limpieza de scope en `ResetSenselabRequestState` (FrankenPHP/Octane).
  - Sincronizados `config/tracing.php`, `.env.example` (`100%`), `kubernetes/base/configmap.yaml` y `ADR-003`; certificado con `OpenTelemetryTracingTest` sobre `InMemoryExporter` real.
- [x] **64.2 Estrategia de Escalabilidad de Datos — Archivado Frío Cifrado S3 & Read/Write Split (`ADR-003`):**
  - Creados `config/cold_archive.php`, `App\Services\Compliance\ColdArchiveService`, `ColdArchiveCommand` (`compliance:cold-archive`, programado mensual en `routes/console.php` con `onOneServer()`) y `ColdRestoreCommand` (`compliance:cold-restore`) para `audit_logs`, `auditoria_actividades` y `webhook_logs` en formato NDJSON gzip + AES-256-CBC + manifiesto SHA-256 con restauración idempotente verificada, preservando FKs `RESTRICT` en MySQL 8.0 y bloqueando purgas `< 1,826` días en tablas estatutarias CNPT (5 años).
  - Creado benchmark reproducible k6 `tests/Load/load-read-write-split.js` y validada la configuración nativa `DB_READ_WRITE_SPLIT=true` (`sticky => true`) en `ColdArchiveAndScalabilityTest` (SQLite y MySQL 8.0 real).

#### Criterios de Aceptación (Definition of Done)
- ✅ `OpenTelemetryTracingTest` certifica exportación de spans OTel con `traceparent` W3C, `0` PII, modo fail-open y aislamiento Octane; `composer audit --locked` y `pnpm audit` = `0` CVEs.
- ✅ `ColdArchiveAndScalabilityTest` verifica archivado cifrado, checksum SHA-256, detección de manipulación, restauración idempotente y piso legal CNPT (`1,826` días) en SQLite y MySQL 8.0 sin violar FKs `RESTRICT`.

---

### 🗓️ FASE 65 — Cutover Operativo FrankenPHP/Octane, Etiquetado Git y Apagado Sunset (`v6.3.0` / `v7.0.0` — TOOLING LISTO; VENTANA OPERATIVA PENDIENTE)

- **Prioridad:** OPERATIVA / PROGRAMADA (P3) · **Esfuerzo:** `22 h` · **Depende de:** FASES 62, 64
- **IDs cerrados/habilitados:** `TD-10 [Tooling & Runbook ✅]`, `ADR-002 [Gate Pre-Sunset ✅ · Fecha Sunset 2027-03-14]`

#### Tareas Completadas (Código, Gates y Runbooks) & Hitos de Ventana Operativa
- [x] **65.0 Blindaje de Seguridad GitHub (`#191` & Secret Scanning `#3`) y Tooling Operativo:**
  - Creado `.github/secret_scanning.yml` (`paths-ignore: vendor/**, node_modules/**`) y guardián automatizado `v63_secret_scanning_hygiene_and_vendor_exclusion_hold()` en `AntigravityRulesComplianceTest`.
  - Creado `php artisan ops:verify-cutover-readiness` (`VerifyCutoverReadinessCommand`) verificando 8 pre-condiciones técnicas de FrankenPHP/Octane + OTel + AES-256 + `APP_PREVIOUS_KEYS`.
  - Creado `php artisan api:sunset-readiness` (`SunsetReadinessCommand`) como gate automatizado contractual pre-`v7.0.0` (exige fecha `>= 2027-03-14T23:59:59Z` y `0` hits en los 14 alias).
  - Publicado runbook operativo completo [docs/guides/RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md](docs/guides/RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md) y certificado con `OperationalReadinessCommandsTest`.
- [ ] **65.1 Normalización de Tags SemVer en `origin` & Poda de Ramas Obsoletas *(acción manual tras merge PR a `main`)*:**
  - Fusionar PR a `main` (cierra Dependabot `#191`), cerrar alerta Secret Scanning `#3` como *"Used in tests"* en GitHub UI, podar ramas antiguas `release/v5.*` y publicar tag anotado `v6.3.0`.
- [ ] **65.2 Cutover Controlado del Host Productivo (`api.scisenselab.com`) a FrankenPHP/Octane + Rotación D6 *(ventana de mantenimiento programada)*:**
  - Ejecutar el runbook `RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md` en ventana controlada (canary `:8001`, switch Caddy, monitoreo 72 h, rollback `< 30 s`, rotación `APP_KEY` vía `APP_PREVIOUS_KEYS`, BD/Redis y `senselab:admin-reset-password`).
- [ ] **65.3 Apagado Definitivo de Alias Deprecados (`2027-03-14` → `v7.0.0` — *programado por calendario*):**
  - Ejecutar `php artisan api:sunset-readiness` a partir del `2027-03-14T23:59:59Z`; solo con `can_remove_aliases: true` (`0` hits durante ≥ 30 días), retirar los 14 alias heredados y liberar `v7.0.0`.

#### Criterios de Aceptación (Definition of Done)
- ✅ Pre-condiciones técnicas (`ops:verify-cutover-readiness`), gate Sunset (`api:sunset-readiness`) y runbook de cutover/D6 implementados y certificados por tests.
- 🗓️ Ejecución en host vivo (`65.2`) y apagado de alias (`65.3`) sujetos a ventana de mantenimiento aprobada y fecha contractual `2027-03-14`.

---

## 17. Tablero de KPIs de Deuda Técnica (`v6.0.0 GA → v6.3.0`)

| Indicador de Deuda Técnica | Baseline `v6.0.0 GA` | Logrado `v6.1.0` (Bloque 6 ✅) | Logrado `v6.2.0` (Bloque 7 ✅) | Logrado `v6.3.0` (Bloque 8 ✅) |
|---|---:|---:|---:|---:|
| **Errores en `phpstan-baseline.neon` (L8, 0 comodines)** | `3,034` | ✅ **`0` (eliminado)** | ✅ **`0` (L8 puro)** | ✅ **`0` (L8 puro)** |
| **Archivos en `app/` con `declare(strict_types=1);`** | `180 / 899` (`20.0%`) | ✅ **`100%` (`898/898`)** | ✅ **`100%` (`926/926`)** | ✅ **`100%` (`932/932`)** |
| **Issues de estilo PSR-12 (`Pint` en `app/` + `tests/` + resto)** | `389` (`317` + `72`) | ✅ **`0` (`1,486` archivos, gate CI)** | ✅ **`0` (`1,521` archivos)** | ✅ **`0` (`1,531` archivos)** |
| **Modelos con Factory verificada** | `109 / 110` | ✅ **`110 / 110`** | ✅ **`109 / 109`** *(legado retirado)* | ✅ **`109 / 109`** |
| **Mutation Score Indicator (`Infection`, núcleo crítico)** | `≥ 60%` | ✅ **`86.73%` (`100%` cov.)** | ✅ **`86.73%` (`≥ 75%` gate)** | ✅ **`86.73%` (`≥ 75%` gate)** |
| **Servicios monolíticos `> 750 LOC`** | `8` (`max 1,723`) | `8` | ✅ **`0` (refactorizados `≤ 548`)** | ✅ **`0`** |
| **Dualidad de carpetas `Controllers/Api/` vs `API/`** | `5` en `Api/V1/` | `5` | ✅ **`0` (árbol único `API/`)** | ✅ **`0` (árbol único `API/`)** |
| **Telemetría en vivo de los 14 alias Sunset (`ADR-002`)** | `0%` | `0%` | ✅ **`100%` (Prometheus + API)** | ✅ **`100%` + `api:sunset-readiness`** |
| **Tabla legada `hacienda_comprobantes` activa** | Sí (deprecada) | Sí | ✅ **`No` (retirada reversible)** | ✅ **`No`** |
| **OpenTelemetry OTLP/HTTP Real (`ADR-003`)** | Diferido (`W3C` ligero) | Diferido | Diferido | ✅ **Activo (`OTLP/HTTP` + `traceparent`)** |
| **Archivado Frío Cifrado S3 & Read/Write Split (`ADR-003`)** | Diferido | Diferido | Diferido | ✅ **Activo (`ColdArchiveService` + k6)** |
| **Cutover Octane prod, Tags `origin` & Sunset `2027-03-14`** | `0` tags / PHP-FPM | Opcional | Opcional | 🗓️ **Tooling/Runbook ✅ (ventana prod)** |
| **Calificación Técnica Global** | `9.6 / 10` | ✅ **`9.75 / 10`** | ✅ **`9.85 / 10`** | ✅ **`9.9 / 10`** |

---

# PARTE III — EVOLUCIÓN NEXT-GEN ENTERPRISE PLATFORM (`v6.4.0 → v7.0.0` · `FASES 66–73`)

> **Propósito:** Tras completar la erradicación de deuda técnica (`v6.1.0 → v6.3.0`), una inspección forense exhaustiva de los `932` archivos PHP de `app/` (30 de diciembre de 2026) reveló **12 defectos latentes en producción** y **oportunidades estructurales de alto valor** en Hacienda CR, Contabilidad/Nómina, resiliencia API, Crypto-Agility, IA Enterprise y rendimiento. La Parte III convierte esos hallazgos en **5 nuevos bloques (`FASES 66–73`)** rumbo a **`v7.0.0`**.

---

## 18. Auditoría Profunda de Código `v6.3.0` — 12 Defectos Latentes y Oportunidades Arquitectónicas (30 dic 2026)

### 18.1 Defectos Latentes Verificados en Código (`file:line`)

| # | Severidad | Evidencia Exacta (`file:line`) | Impacto Real en Runtime | Fase Destino |
|---|---|---|---|---|
| **B-01** | 🔴 **P0** | `ComprobanteRecibidoElectronicoService.php:19-156`, `StoreComprobanteRecibidoElectronicoRequest.php:28`, `ComprobanteRecibidoElectronicoResource.php:45-103` | Consulta/escribe **9 columnas y 2 FKs inexistentes** en `comprobantes_recibidos_electronicos` (`fecha_recepcion_sistema`, `confirmado_usuario`, `estado_hacienda`, etc.) y nunca genera/firma/envía `MensajeReceptor` v4.4 (`05`/`06`/`07`) pese a tener `MensajeReceptor_V4.4.xsd` en `resources/schemas/`. | **FASE 67** |
| **B-02** | 🟠 **P1** | `ReportingService.php:284` | `consolidarEstadoResultados()` filtra `estado = 'Confirmado'` mientras `AsientoContableService` mayoriza con `'Mayorizado'` (y omite `eliminado = 0`) → **P&L devuelve `₡0.00`** para asientos contabilizados. | **FASE 66** |
| **B-03** | 🟠 **P1** | `ReportingService.php:66-105,221` + `CuentaContable.php:265` | `balanceGeneral()` ignora `$filtro->fechaFin` y lee `cuentas_contables.saldo_actual`, pero `actualizarSaldo()` tiene **0 invocadores**; `flujoCaja()` (`L116-152`) no excluye ventas anuladas/eliminadas y duplica cobros. | **FASE 66** |
| **B-04** | 🟠 **P1** | `DetalleAsientoService.php:80,106,140` | `porCuenta()`, `libroMayor()` y `balanceComprobacion()` ejecutan `whereBetween('fecha', ...)` sobre `asientos_contables`, cuya columna real es `fecha_asiento` → **SQL 500** al filtrar por fechas; además agrega con `(float)` en vez de `bcmath`. | **FASE 66** |
| **B-05** | 🟠 **P1** | `ReportExportService.php:37,111` + `ReporteController.php:57-66` | Faltan las vistas Blade `reports.{estado_resultados,balance_general,flujo_caja}` (500 al exportar PDF); `response()->download(fullPath(...))` rompe con `EXPORTS_DISK=s3`; exportación CSV sin sanitización anti-fórmulas. | **FASE 66** |
| **B-06** | 🟠 **P1** | `ResetSenselabRequestState.php:71` + `CreditScoringService.php:26` | El listener de Octane limpia `AnomalyDetectionService` y `ChatbotService`, pero **filtra `CreditScoringService::$empresaId`** entre requests y omite `EncryptionService::resetEncrypter()`. | **FASE 66** |
| **B-07** | 🟠 **P1** | `AuditObserver.php:197`, `AuditService.php:103`, `AiQuotaGuardService.php:71`, `GdprComplianceService.php:41,85,284,333`, `EmpleadoService.php:138`, `EncryptionService.php:576`, `ComplianceDashboardService.php:368` | Llamadas sin caché a `Schema::hasColumn()`/`Schema::hasTable()` en rutas calientes (disparan consultas a `information_schema` en cada escritura auditada o llamada IA). | **FASE 66** |
| **B-08** | 🟠 **P1** | `AiQuotaGuardService.php:119-135` + `GeminiService.php:141,211,294` | Contabilidad de cuota IA no atómica (`Cache::get`+`put`) en Redis volátil y `'cost' => 0.00` hardcoded (contradice el modo Enterprise pago de producción). | **FASE 71** |
| **B-09** | 🟡 **P2** | `ChatbotService.php:165,183-216` | `detectIntent()` emite `'search'` pero `fetchRelevantData()` carece de `case 'search':`, descartando silenciosamente búsquedas de productos/clientes. | **FASE 66 / 71** |
| **B-10** | 🟡 **P2** | `GeneratePdfReportJob.php:96,128,213` & `ProcessImportJob.php` | 0 invocadores, vista `reports.ventas` inexistente, URL de descarga `/api/reports/download/*` inexistente, y `Usuario::find()` sin `withoutGlobalScopes()` en `failed()`. | **FASE 66 / 72** |
| **B-11** | 🟡 **P2** | `CacheWarmupCommand.php:225,278` | Cron diario `05:00` precarga 11 catálogos (`10k+` CABYS) en `catalog:v*:{key}:all` con **0 lectores** en `app/` y `showStats()` consulta clave distinta. | **FASE 66** |
| **B-12** | 🟡 **P2** | `TenantSubscriptionService.php:93-98,104` | Violación Regla 4: devuelve `'linked_platforms'` y `'billing_period' => 'annual'` hardcodeados en vez de consultar los registros reales de OAuth/suscripción. | **FASE 66** |

### 18.2 Brechas Estratégicas de Plataforma Identificadas (`v6.3.0`)

| Dimensión | Estado Medido en `v6.3.0` | Evolución Propuesta (`v6.4.0 → v7.0.0`) | Fase |
|---|---|---|---|
| **Idempotencia HTTP (`Idempotency-Key`)** | `0` referencias en `app/` / `routes/` | Middleware `IdempotencyMiddleware` (Redis lock + ledger DB multi-tenant) en todas las mutaciones POST financieras/FE/stock | **FASE 68** |
| **Outbox Transaccional & Webhooks** | `0` outbox; 5 eventos; firma sin timestamp | Tabla `outbox_events` + `outbox:relay`, firma `t=<ts>,v1=HMAC`, +8 eventos ERP/FE y circuit breaker por endpoint | **FASE 68** |
| **API Keys B2B & OpenAPI Schemas** | 1 ruta usa `auth.apikey`; `34/109` schemas (`31%`); `0` `cursorPaginate()` | `scopes`, `expires_at`, `allowed_ips` en rutas ERP/FE; `109/109` OpenAPI Schemas para Vercel TS; `cursorPaginate()` en ledgers | **FASE 69** |
| **Crypto-Agility & Integridad CNPT** | Sin comando de re-cifrado `APP_PREVIOUS_KEYS`; `audit_logs` sin cadena hash; sin Step-Up MFA ni Passkeys | `security:reencrypt-data`, hash-chain HMAC-SHA256 en `audit_logs` + `audit:verify-integrity`, `RequireStepUpMfa`, WebAuthn/Passkeys y sesiones multi-dispositivo | **FASE 70** |
| **Gemini AI Enterprise** | Sin `responseSchema` ni `functionDeclarations`; batch OCR/CABYS síncronos; `CreditScoringService` N+1 | Structured JSON + Function Calling nativo, `ai_usage_logs` FinOps, colas `ai` asíncronas, caché semántico y auto-conciliación bancaria/FE por IA | **FASE 71** |
| **Búsqueda, Exports & Deuda PHPMD** | `89` `LIKE '%...%'` (1 índice `FULLTEXT`); `134` `->get()` sin límite; `529` issues en `phpmd.baseline.xml` | Índices `FULLTEXT`, exports streaming S3 con URLs firmadas, ratchet `phpmd.baseline.xml` (`529 → 0`) y Onboarding/GDPR Art. 20 Portability | **FASE 72** |

### 18.3 Auditoría Multi-Lenguaje de Sintaxis y Defectos Reales MySQL 8.0 / Caché (`v6.5.0` — 01 ene 2027)

#### Resultado del Escaneo Exhaustivo de Sintaxis (0 errores)
| Capa Escaneada | Herramienta / Método | Archivos Verificados | Errores de Sintaxis |
|---|---|---:|---:|
| **PHP (`app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `scripts/`, `tests/`)** | `php -l` (PHP 8.4 en Docker) | `1,699` | ✅ **`0`** |
| **Plantillas Blade (`resources/views/`)** | `php artisan view:cache` | Todas las vistas | ✅ **`0`** |
| **YAML (`.github/workflows/`, `kubernetes/`, `docker-compose*.yml`)** | `PyYAML safe_load_all` | `23` | ✅ **`0`** |
| **JSON (`composer.json`, `package.json`, `api-docs.json`, etc.)** | `JSON.parse` (Node 20) | `11` | ✅ **`0`** |
| **XML / XSD (`phpunit*.xml`, `phpmd*.xml`, `resources/schemas/*.xsd`)** | `DOMDocument::load` | `17` | ✅ **`0`** |
| **JavaScript / ESM (`scripts/*.mjs`, `resources/js/`, `tests/Load/`)** | `node --check` | Todos | ✅ **`0`** |
| **Shell Scripts (`scripts/*.sh`, `docker/*.sh`)** | `bash -n` | Todos | ✅ **`0`** |
| **Enlaces Markdown Internos (`README`, `ROADMAP`, `PENDIENTES`, `AGENTS`)** | Validador de rutas locales | `5` docs raíz | ✅ **`0`** |

#### 10 Defectos Reales Detectados en Runtime MySQL 8.0, Caché y Tooling (`9/10` Cerrados en `FASE 70.0` ✅ · `1/10` `B-22` en `FASE 73`)
> **Hallazgo clave:** Ningún defecto fue de sintaxis; todos eran **errores de tipo/esquema en MySQL 8.0 estricto (ocultos por SQLite)**, **riesgos de flooding en Redis** o **brechas de paridad de auditoría**. **`B-13`–`B-21` quedaron resueltos y certificados sobre MySQL 8.0 real el 01 ene 2027**; solo permanece `B-22` (representación decimal en JSON `v7.0.0`).

| # | Severidad | Evidencia Exacta (`file:line`) | Impacto Real en Producción / CI | Estado / Fase |
|---|---|---|---|---|
| **B-13** | 🔴 **P0** | `app/Services/RolService.php:88`, `app/Services/MensajeHaciendaService.php:85` | Asignan `$model->eliminado = now()` sobre columna booleana `TINYINT(1)` → **HTTP 500 `SQLSTATE[22003]: 1264 Out of range value for column 'eliminado'`** en MySQL 8.0 estricto al eliminar un rol o mensaje Hacienda (SQLite lo oculta). | ✅ **Resuelto (`FASE 70.0`)** |
| **B-14** | 🔴 **P0** | `app/Services/PlatformAdminService.php:218` + `2026_02_11_000001_create_audit_logs_table.php:28` | Inserta `'action' => 'manual_override'` en `audit_logs.action` cuyo `ENUM` solo permite `('created','updated','deleted','restored','forceDeleted')` → **HTTP 500 `SQLSTATE[01000]: 1265 Data truncated for column 'action'`** en `POST /api/v5/platform/users/{tenantId}/override` sobre MySQL 8.0. | ✅ **Resuelto (`FASE 70.0`)** |
| **B-15** | 🟠 **P1** | `app/Services/TenantPortalService.php:319` + `2025_11_19_100010_create_empresas_table.php:20` | `POST /api/v5/tenant/branding` guarda texto libre `actividad_economica` (ej. `'Tecnología'`) en `empresas.actividad_economica_principal` (`VARCHAR(6)` reservado a código CIIU/DGT) → **HTTP 500 `1406 Data too long`** en MySQL 8.0. | ✅ **Resuelto (`FASE 70.0`)** |
| **B-16** | 🟠 **P1** | `app/Http/Requests/StoreLogAccesoSistemaRequest.php:40` + `2025_11_22_151100_create_logs_acceso_sistema_table.php:24` | Validación acepta `pais` de hasta `max:100`, pero la columna BD es `VARCHAR(2)` (código ISO-2) → **HTTP 500 `1406 Data too long for column 'pais'`** en MySQL 8.0. | ✅ **Resuelto (`FASE 70.0`)** |
| **B-17** | 🟠 **P1** | `tests/Feature/MigrationRollbackTest.php` + `2026_12_11_000003_enforce_fiscal_restrict_fks_and_missing_indexes.php` | Rollback completo en MySQL 8.0 falla con **`SQLSTATE[HY000]: 3730 Cannot drop table 'periodos_nomina' referenced by foreign key 'fk_pagos_nomina_periodo_nomina_id_restrict'`** al no soltar la FK antes del drop. | ✅ **Resuelto (`FASE 70.0`)** |
| **B-18** | 🟠 **P1** | `app/Http/Middleware/EnforceTenantPlanLimits.php:41-55` | `Subscription::where('tenant_id', ...)->first()` seguido de `Subscription::create(...)` sin `withoutGlobalScopes()` ni `firstOrCreate`/lock produce **`SQLSTATE[23000]: 1062 Duplicate entry` en `subscriptions_tenant_id_unique`** en MySQL 8.0. | ✅ **Resuelto (`FASE 70.0`)** |
| **B-19** | 🟠 **P1** | `17` controladores en `app/Http/Controllers/API/` (`Etiqueta`, `Archivo`, `DetalleVenta`, `DetalleOrdenCompra`, `NominaEmpleado`, `PagoCuentaCobrar`, `RegimenTributario`, `Empresa`, `AuditoriaActividad`, `CategoriaProducto`, `Sucursal`, `CuentaBancaria`, `CajaChica`, `Caja`, `MovimientoCajaChica`, `PagoCuentaPagar`, `TipoCambioHistorial`) + `4` (`Notificacion`, `Rol`, `Usuario`, `Reserva`) | Construyen claves de caché Redis (o filtros) con `$request->all()` sin whitelist de query params → vector de **Cache Key Flooding / OOM en Redis** enviando parámetros aleatorios (`?noise=...`). | ✅ **Resuelto (`FASE 70.0`)** |
| **B-20** | 🟡 **P2** | `HorarioRutaServiceTest` (`09:00` vs `09:00:00` TIME MySQL) + `TasaImpuestoTest`, `TipoClienteTest`, `TipoComprobanteFeTest`, `TipoCuentaTest`, `ZonaGeograficaTest`, `UsuarioTest` | Asumen estado de tablas/formato TIME propio de SQLite y fallan en ejecución completa sobre MySQL 8.0 (`phpunit.mysql.xml` y `phpunit.pgsql.xml` blindados con `force="true"` + `TestCase::assertIsolatedTestDatabase()`). | ✅ **Resuelto (`FASE 70.0`)** |
| **B-21** | 🟡 **P2** | `scripts/audit-codebase.php` + `.semgrep/senselab-rules.yml` + `.github/workflows/code-analysis.yml` + `Makefile` | Implementado escáner unificado 7 capas (`make audit-code` / `make audit-full` + job CI `codebase-audit`) y reglas Semgrep AST; el ratchet `phpmd.baseline.xml` (`529 → 0`) continúa en `FASE 72.3`. | ✅ **Scanner (`FASE 70.0`)** · Ratchet `FASE 72` |
| **B-22** | 🟡 **P2** | `VentaService.php:306`, `PeriodoNominaService.php:608-610`, `DetalleAsientoService.php:96-193`, `DeclaracionD104Calculator.php:88-109` | Conversión final de totales `bcmath` a `(float)` en DTOs/respuestas JSON (pérdida potencial de precisión IEEE-754 en montos muy altos en CRC); migrar gradualmente o exponer representación decimal exacta en `v7.0.0`. | 📐 **FASE 73** |

---

## 19. Mapa Maestro Parte III: Bloques 9–13 (`FASES 66–73`)

```mermaid
flowchart LR
    V630["v6.3.0 Actual\nNota: 9.9 / 10\nOTel + Cold Archive\n12 bugs latentes detectados"] --> V640["Bloque 9 - v6.4.0\nFASES 66-67 (~52h)\nRescate Contable/PDF/Octane\nMensajeReceptor v4.4 Real\nCierre Anual + Nomina CR"]
    V640 --> V650["Bloque 10 - v6.5.0\nFASES 68-69 (~48h)\nIdempotency-Key + Outbox\nWebhooks v2 + Scoped API Keys\n109/109 OpenAPI + Cursor"]
    V650 --> V660["Bloque 11 - v6.6.0\nFASE 70 (~36h)\nRe-Cifrado Zero-Downtime\nAudit Hash-Chain CNPT\nStep-Up MFA + Passkeys"]
    V660 --> V670["Bloque 12 - v6.7.0\nFASE 71 (~44h)\nGemini Structured + Tools\nAI FinOps + Colas Async\nAuto-Conciliacion Bancos/FE"]
    V670 --> V700["Bloque 13 - v6.8.0 -> v7.0.0\nFASES 72-73 (~56h)\nFULLTEXT + Streaming Exports\nPHPMD 529 -> 0 + Portability\nSunset ADR-002 -> v7.0.0"]
```

| Fase | Bloque / Release | Prioridad | Nombre de la Fase | Esfuerzo | Depende de | Hallazgos / Capacidades |
|---|---|---|---|:---:|---|---|
| **FASE 66** | Bloque 9 (`v6.4.0`) | 🔴 **P1 — Rescate Forense** | Corrección de Defectos Latentes: Reportes Financieros, Contabilidad, PDFs S3, Octane `CreditScoring`, Hot-Path `Schema` y Limpieza Dead Jobs | 22 h | `v6.3.0` | `B-02`–`B-07`, `B-09`–`B-12` |
| **FASE 67** | Bloque 9 (`v6.4.0`) | 🔴 **P0/P1 — Regulatorio CR** | Reconciliación `ComprobanteRecibido` + `MensajeReceptor` v4.4 (`05/06/07`), Contingencia POS, Cierre Anual/NIC 21, Sync CABYS y Endpoints Nómina CR | 30 h | FASE 66 | `B-01`, DGT v4.4, Planilla CR |
| **FASE 68** | Bloque 10 (`v6.5.0`) | 🟠 **P1 — Resiliencia API** | `Idempotency-Key` Financiero, Transactional Outbox (`outbox_events`) y Webhooks v2 Anti-Replay + Circuit Breaker | 24 h | FASE 67 | Enterprise API Reliability |
| **FASE 69** | Bloque 10 (`v6.5.0`) | 🟡 **P2 — Plataforma B2B** | API Keys B2B con `scopes`/IP/expiración, Cobertura 100% OpenAPI Schemas (`34 → 109`), `ApiResponse` Uniforme y Cursor Pagination | 24 h | FASE 68 | B2B DX & Typed Contracts |
| **FASE 70** | Bloque 11 (`v6.6.0`) | 🟠 **P1 — Seguridad Zero-Trust** | `security:reencrypt-data`, Cadena Hash Criptográfica en `audit_logs` (`audit:verify-integrity`), `RequireStepUpMfa`, Passkeys/WebAuthn y Multi-Device Sessions | 36 h | FASE 68 | Crypto-Agility & CNPT Integrity |
| **FASE 71** | Bloque 12 (`v6.7.0`) | 🟡 **P2 — Gemini AI v2** | Native `responseSchema` & Function Calling, `ai_usage_logs` FinOps Atómico, Colas OCR/CABYS, Fix N+1 CreditScoring y Auto-Conciliación IA Bancos/FE | 44 h | FASE 67 | `B-08`, `B-09`, AI FinOps & Automation |
| **FASE 72** | Bloque 13 (`v6.8.0`) | 🟡 **P2 — Escala & SaaS** | Índices `FULLTEXT`, Streaming Exports con URLs Firmadas S3, Ratchet `phpmd.baseline.xml` (`529 → 0`) y Onboarding / GDPR Art. 20 Portability | 40 h | FASES 69, 71 | `B-10`, Perf & SaaS Lifecycle |
| **FASE 73** | Bloque 13 (`v7.0.0`) | 🗓️ **Programada (`2027-03-14`)** | Major Release `v7.0.0`: Apagado Físico de los 14 Alias `ADR-002` (Gate `api:sunset-readiness`) y Contrato `ApiResponse` v7 Canónico | 16 h | FASES 65, 69, 72 | Sunset `v7.0.0` |
| | | | **TOTAL ROADMAP PARTE III (`v6.4.0 → v7.0.0`)** | **~236 h** | | **12/12 Bugs Latentes + 6 Pilares Next-Gen** |

---

## 20. Bloque 9 — Release `v6.4.0`: Rescate Forense Contable/Runtime, `MensajeReceptor` v4.4 y Nómina CR Completa (`FASES 66–67`)

> **Meta del Release (`v6.4.0` · ~52 horas):** Erradicar los 12 defectos latentes detectados en la auditoría de `v6.3.0`, garantizar estados financieros exactos en `bcmath` con exportación PDF/Excel/CSV S3-safe, cerrar el ciclo legal DGT v4.4 con **`MensajeReceptor` firmado y validado por XSD**, y exponer las capacidades regulatorias completas de contabilidad y nómina CR.

### ✅ FASE 66 — Rescate Forense de Reportes Financieros, Contabilidad y Runtime Hotfixes (`v6.4.0` — COMPLETADA 2026-12-30)
- **Prioridad:** ALTA (P1) · **Esfuerzo:** `22 h` · **IDs cerrados:** `B-02`–`B-07`, `B-09`–`B-12`
- [x] **66.1 Corrección Integral de Estados Financieros (`ReportingService` & `DetalleAsientoService`):**
  - Corregido `ReportingService::consolidarEstadoResultados()` a `whereIn('asientos_contables.estado', ['Mayorizado', 'Confirmado'])` + `eliminado = false` en `bcmath`.
  - Reescrito `ReportingService::balanceGeneral()` para calcular saldos históricos reales hasta `$filtro->fechaFin` desde `detalle_asientos` mayorizados en `bcmath` (incluyendo resultado del ejercicio no cerrado para cuadrar Activo = Pasivo + Patrimonio) y actualizado `AsientoContableService` (`aplicarSaldosMayorizados()`) para mantener `cuentas_contables.saldo_actual` al mayorizar y reversar.
  - Corregido `ReportingService::flujoCaja()` excluyendo ventas anuladas/eliminadas y evitando doble conteo entre `Pago` y `PagoCuentaCobrar`/`PagoCuentaPagar`.
  - Corregido `DetalleAsientoService::{porCuenta,libroMayor,balanceComprobacion}` usando `fecha_asiento` (en lugar de `fecha`) y sumas exactas en `bcmath`.
- [x] **66.2 Exportación PDF/Excel/CSV S3-Safe y Saneamiento de Jobs/Cron Muertos:**
  - Creadas vistas Blade faltantes `resources/views/reports/{estado_resultados,balance_general,flujo_caja,ventas,colilla_nomina}.blade.php`.
  - Migrado `ReporteController` / `ReportExportService::downloadResponse()` a `Storage::disk($disk)->download(...)` (`StreamedResponse`, 100% S3-safe) y añadida sanitización anti-CSV-Injection (`sanitizeSpreadsheetCell()`).
  - Corregido `GeneratePdfReportJob` (`Usuario::withoutGlobalScopes()->where('empresa_id', ...)->find()` en `failed()`, vista válida, `limit(5000)`) y alineado `CacheWarmupCommand::showStats()` con claves versionadas `catalog:v*:{key}:all` y guarda `TaggableStore`.
- [x] **66.3 Hotfixes de Runtime Octane, `Schema::hasColumn()`, Regla 4 y Chatbot:**
  - Añadidos `CreditScoringService::class` y `EncryptionService::resetEncrypter()` a `ResetSenselabRequestState`.
  - Creado `App\Support\Database\SchemaColumnCache` (con caché estático por proceso y `flush()` en tests) reemplazando consultas `information_schema` en hot-paths (`AuditObserver`, `AuditService`, `AiQuotaGuardService`, `GdprComplianceService`, `EmpleadoService`, `EncryptionService`, `ComplianceDashboardService`).
  - Eliminados valores hardcodeados en `TenantSubscriptionService` (`resolveLinkedPlatforms()` y `resolveBillingPeriod()` reales).
  - Implementado `case 'search':` (`searchCatalogEntities()`) en `ChatbotService::fetchRelevantData()` verificado contra esquema real MySQL (`productos.codigo`, `clientes.numero_identificacion`).
- [x] **66.4 Cobertura de Regresión:** Nueva suite `tests/Feature/Finance/FinancialStatementsAndRuntimeHardeningTest.php` verificada en SQLite y MySQL 8.0 real.

### ✅ FASE 67 — `MensajeReceptor` v4.4 Real, Contingencia POS, Motor Contable CR & Nómina Completa (`v6.4.0` — COMPLETADA 2026-12-30)
- **Prioridad:** CRÍTICA/ALTA (P0/P1) · **Esfuerzo:** `30 h` · **IDs cerrados:** `B-01`
- [x] **67.1 Reconciliación `ComprobanteRecibidoElectronico` & Motor Real `MensajeReceptor` v4.4 (`05`/`06`/`07`):**
  - Creada migración reversible multi-DB `2026_12_30_000001_reconcile_comprobantes_recibidos_and_mensaje_receptor.php` (+14 columnas, 2 FKs nombradas en MySQL/PG y 2 índices compuestos) y reconciliados `ComprobanteRecibidoElectronico`, `ComprobanteRecibidoElectronicoService`, `StoreComprobanteRecibidoElectronicoRequest` (con compatibilidad de alias legacy) y `ComprobanteRecibidoElectronicoResource` (`0` columnas fantasma).
  - Creado `App\Services\Hacienda\Xml\MensajeReceptorBuilder` (códigos `1`/`2`/`3` → tipos `05`/`06`/`07`) validado contra `MensajeReceptor_V4.4.xsd` (pre-firma y post-firma XAdES-EPES con `requireSignature: true`) y cálculo del plazo legal DGT de 8 días hábiles del mes siguiente (`calcularFechaLimiteAceptacion()`).
  - Añadido `HaciendaApiClient::enviarMensajeReceptor()` protegido con `ExternalApiCircuitBreaker`, job asíncrono `EnviarMensajeReceptorJob` (`NotTenantAware`, cola `hacienda`) y endpoint `POST /api/comprobantes-recibidos-electronicos/{id}/enviar-mensaje-receptor` (`EnviarMensajeReceptorRequest`, RBAC y `#[OA\Post]`), certificados en `tests/Feature/Hacienda/MensajeReceptorV44Test.php`.
- [x] **67.2 Contingencia POS (`situacion=2/3`), Cierre Contable Anual, Revaluación NIC 21 & Sync CABYS:**
  - Creado `php artisan hacienda:replay-contingency` (`ReplayContingencyInvoicesCommand`, programado cada 15 min en `routes/console.php` con `onOneServer()`).
  - Creados `CierreContableAnualService` (`POST /api/asientos-contables/cierre-anual`, asiento automático `Mayorizado` + cierre en `contabilidad.periodo_cerrado_hasta` + rechazo `409` duplicado) y `RevaluacionCambiariaService` (`POST /api/asientos-contables/revaluacion-cambiaria`, NIC 21 en `bcmath` sobre CxC/CxP/Bancos USD/EUR con modo `preview`).
  - Creado `php artisan cr:sync-cabys` (`SyncCabysCatalogCommand`, programado semanal en `routes/console.php` con `onOneServer()`), certificados en `tests/Feature/Finance/YearEndCloseAndFxRevaluationTest.php`.
- [x] **67.3 Exposición Completa de Nómina CR (`Aguinaldo`, `Vacaciones`, `Liquidación`, `D-152`, Colillas PDF):**
  - Expuestos 5 nuevos endpoints con FormRequests, RBAC y OpenAPI PHP 8: `POST /api/nomina-empleados/{empleado}/calcular-aguinaldo`, `POST /api/nomina-empleados/{empleado}/calcular-vacaciones`, `POST /api/nomina-empleados/{empleado}/calcular-liquidacion`, `GET /api/nomina-empleados/{nominaEmpleado}/colilla-pdf` (DomPDF) y `GET /api/planillas-ccss/declaracion-d152` (`PlanillaCcssService::generarDeclaracionD152`).
  - Cableados créditos familiares Art. 34 LISR, `horas_extra_dobles`, `ins_riesgos` y provisiones contables opcionales (`contabilizar_provisiones`) en `PeriodoNominaService::procesar()` + `ProcesarPeriodoNominaRequest`, certificados en `tests/Feature/Payroll/CostaRicaPayrollExtendedEndpointsTest.php`.

---

## 21. Bloque 10 — Release `v6.5.0`: `Idempotency-Key`, Outbox Transaccional, Webhooks v2 y Plataforma B2B (`FASES 68–69`)

### ✅ FASE 68 — `Idempotency-Key` Financiero, Transactional Outbox & Webhooks v2 (`v6.5.0` — COMPLETADA 2027-01-01)
- [x] **68.1 `IdempotencyMiddleware` (`Idempotency-Key`):** Creadas migración reversible `2027_01_01_000001_create_api_idempotency_keys_table.php`, modelo `ApiIdempotencyKey` (`BelongsToTenant`, único `(empresa_id, idempotency_key, method, route_hash)`), `ApiIdempotencyKeyFactory`, `config/idempotency.php`, `IdempotencyService`, `IdempotencyMiddleware` (alias `idempotency`), `php artisan idempotency:prune` (programado diario en `routes/console.php`), headers CORS (`Idempotency-Key`, `Idempotency-Replayed`), lock distribuido en caché, detección `409 Conflict` (`IDEMPOTENCY_PAYLOAD_MISMATCH` / `IDEMPOTENCY_IN_PROGRESS`), canonización recursiva JSON y replay exacto 24 h en `POST /api/{ventas,pagos,comprobantes,v1/hacienda/generar,ordenes-compra,asientos-contables,pagos-cuentas-cobrar,pagos-cuentas-pagar,tiquetes-detalle,tiquetes/*}` y gateway `/api/v5/b2b/*`. Certificado en `tests/Feature/Http/IdempotencyMiddlewareTest.php`.
- [x] **68.2 Transactional Outbox (`outbox_events` + `outbox:relay` + DLQ):** Creadas migración reversible `2027_01_01_000002_create_outbox_events_table.php`, modelo `OutboxEvent` (`BelongsToTenant`), `OutboxEventFactory`, `OutboxEventResource`, `OutboxService` (`record` atómico en `DB::transaction()` + disparo fail-open en `afterCommit`, `relayBatch` con `lockForUpdate()`, backoff exponencial y DLQ con notificación a admins), `ProcessOutboxEventsJob` (`NotTenantAware`), `php artisan outbox:relay` (programado cada minuto en `routes/console.php`) y endpoints `GET /api/webhooks/outbox/dead-letters` y `POST /api/webhooks/outbox/{id}/retry`.
- [x] **68.3 Webhooks v2 Anti-Replay, Catálogo Expandido & Circuit Breaker:** Creados `WebhookSignature` (`X-Webhook-Timestamp` + `X-Webhook-Signature: t=<ts>,v1=HMAC(ts + "." + payload)` con verificación tiempo constante y ventana anti-replay), 8 nuevos eventos en `app/Events/` (`orden_compra.{creada,aprobada,recibida}`, `comprobante.{aceptado,rechazado}`, `nota_credito.emitida`, `nomina.procesada`, `pago_cxc.registrado` — `5 → 13` eventos cableados vía Outbox en sus servicios ERP/FE/Nómina), migración `2027_01_01_000003_add_circuit_breaker_to_webhooks_table.php`, auto-pausa al alcanzar `>= 10` fallos consecutivos notificando a administradores del tenant y endpoint `POST /api/webhooks/{webhook}/reactivar`. Certificado en `tests/Feature/OutboxAndWebhooksV2Test.php`.

### ✅ FASE 69 — Scoped B2B API Keys, OpenAPI 100% Schemas & Cursor Pagination (`v6.5.0` — COMPLETADA 2027-01-01)
- [x] **69.1 API Keys B2B con Least-Privilege & Gateway `/api/v5/b2b/*`:** Creada migración reversible `2027_01_01_000004_enhance_api_keys_for_b2b_least_privilege.php` (`expires_at`, `allowed_ips` IPv4/IPv6+CIDR, `rotated_from_id`, `grace_until`, `created_by_usuario_id`); extendidos `ApiKey`, `TenantApiKeyService` (rotación dual sin corte `rotar()`, `autenticarConDetalle()` 401/403), `AuthenticateApiKey` y creado `CheckApiKeyScope` (`apikey.scope:*`); añadidos `GET /api/v5/tenant/api-keys/scopes`, `POST /api/v5/tenant/api-keys/{id}/rotate` y el Gateway B2B `routes/api/b2b.php` (`B2bIntegrationController` + `B2bIntegrationService`: `clientes`, `productos`, `ventas`, `comprobantes`, `pagos`).
- [x] **69.2 Cobertura 100% OpenAPI Schemas (`34 → 112`):** Creados los `78` archivos `app/Http/Schemas/*Schema.php` faltantes mediante introspección contra el esquema real (excluyendo `100%` de campos `$hidden`/`encrypted`), añadido guardián `all_eloquent_models_have_matching_openapi_schemas()` en `AntigravityRulesComplianceTest` y regenerados `storage/api-docs/api-docs.json` + `docs/api/senselab-api.types.d.ts` (**`112 schemas, 480 endpoints`**).
- [x] **69.3 Uniformidad `ApiResponse` & `cursorPaginate()`:** Añadido `ApiResponse::cursorPaginatedResponse()`, exportadas interfaces `SenselabCursorPaginationMeta` / `SenselabCursorPaginatedResponse<T>` en `scripts/export_ts_contracts.mjs`, extraído `ComprobanteElectronicoQueryService` y habilitado `?pagination=cursor` retrocompatible con orden determinista (`id` tie-breaker) en los **5 ledgers de alto volumen** (`audit_logs`, `ventas`, `movimientos_bancarios`, `comprobantes_electronicos_fe`, `webhook_logs`). Certificado en `tests/Feature/B2bScopedApiKeysAndCursorPaginationTest.php`.

---

## 22. Bloque 11 — Release `v6.6.0`: Hotfix MySQL 8.0/Auditoría, Crypto-Agility Operativa, Audit Hash-Chain CNPT y Zero-Trust Auth (`FASE 70`)

### ✅ FASE 70.0 — Hotfix de Compatibilidad MySQL 8.0, Caché Segura y Suite de Auditoría Automatizada (`v6.5.0` Hotfix — COMPLETADA 2027-01-01)
- [x] **70.0.1 Corrección Bugs P0/P1 MySQL 8.0 (`B-13`–`B-18`):**
  - [x] **`B-13`:** Reemplazado `$model->eliminado = now()` por booleano `eliminado = true` (+ `activo = false` en `RolService`) en `app/Services/RolService.php` y `app/Services/MensajeHaciendaService.php`.
  - [x] **`B-14`, `B-15`, `B-16`:** Creada migración reversible multi-DB `2027_01_01_000005_widen_mysql_strict_columns_for_fase70.php` ampliando `audit_logs.action` → `VARCHAR(50)`, `empresas.actividad_economica_principal` → `VARCHAR(255)` y `logs_acceso_sistema.pais` → `VARCHAR(100)` (verificada en SQLite y MySQL 8.0 con rollback y re-migración + aplicada en `senselab_landlord`).
  - [x] **`B-17`:** Corregido `2026_12_11_000003_enforce_fiscal_restrict_fks_and_missing_indexes.php::down()` para soltar las 11 FKs `RESTRICT` + `idx_etiquetas_empresa_id` antes de dropear tablas (`MigrationRollbackTest` completo de 137 migraciones pasa `100%` en MySQL 8.0).
  - [x] **`B-18`:** Reescrita inicialización de `Subscription` en `app/Http/Middleware/EnforceTenantPlanLimits.php` con `withoutGlobalScopes()` + `try/catch (QueryException)` anti-race `1062`.
- [x] **70.0.2 Cierre de Cache Key Flooding y Paridad MySQL (`B-19`, `B-20`):**
  - [x] **`B-19`:** Reemplazado `$request->all()` por `$request->only([...])` con whitelists explícitas en los **21 controladores API** afectados.
  - [x] **`B-20`:** Normalizado formato `TIME` (`substr(..., 0, 5)`) en `HorarioRutaServiceTest`, aprovisionada suscripción `business` en `UsuarioTest`, añadido `tearDownAfterClass()` (`RefreshDatabaseState::$migrated = false`) en `SeederIntegrityTest` / `MigrationRollbackTest`, idempotencia `firstOrCreate`/`syncWithoutDetaching` en `TasaImpuestoTest` / `ZonaGeograficaTest` y blindados `phpunit.mysql.xml` / `phpunit.pgsql.xml` (`force="true"`) + `assertIsolatedTestDatabase()`. Verificado `137/137` passed (`804` assertions) en MySQL 8.0 aislado.
- [x] **70.0.3 Plataforma Unificada de Escaneo y Auditoría (`B-21`):**
  - [x] Implementados `scripts/audit-codebase.php` (escáner 7 capas con `php -l` paralelo, JSON/XML/XSD, Blade/Bash, guardias MySQL 8.0 estricto, anti-Cache-Flooding/Regla 4, invariantes Reglas 1–3 y `--full` PHPStan L8 + Pint + SSOT + `route:cache`), `.semgrep/senselab-rules.yml` (6 reglas AST propias), `AntigravityRulesComplianceTest::fase70_mysql_strict_cache_flooding_and_isolation_guards_hold()`, targets `make audit-code` / `make audit-full` / `make test-mysql-isolated` y job CI `codebase-audit` en `.github/workflows/code-analysis.yml`.

### ✅ FASE 70 — Re-Cifrado Zero-Downtime, Audit Hash-Chain & Step-Up Auth (`v6.6.0` — COMPLETADA 2027-01-01)
- [x] **70.1 `php artisan security:reencrypt-data`:** Implementados `DataReencryptionService` y `ReencryptDataCommand` (lotes transaccionales `--chunk`, `--model`, `--cipher=AES-256-CBC|AES-256-GCM`, `--dry-run`, `--verify`, `--force`, bloqueo estricto `AES-128-*`) cubriendo los 6 modelos cifrados (`Webhook`, `CuentaBancaria`, `FeCertificadoDigital`, `FeOAuthToken`, `ConfiguracionApi`, `Usuario` MFA) con re-cifrado idempotente desde `APP_PREVIOUS_KEYS`. Certificado en `tests/Feature/Security/DataReencryptionCommandTest.php`.
- [x] **70.2 Cadena Criptográfica Tamper-Evident en `audit_logs`:** Creada migración reversible multi-DB `2027_01_02_000001_add_hash_chain_to_audit_logs_table.php` (`tenant_seq`, `previous_hash`, `entry_hash`, `hash_algorithm`), `AuditHashChainService` (`HMAC-SHA256` canónico determinista, detección de `UNSEALED_ENTRY`/`SEQUENCE_GAP`/`BROKEN_LINK`/`HASH_MISMATCH`, inmutabilidad Eloquent preservando archivado), `php artisan audit:verify-integrity` (programado diario en `routes/console.php`), `GET /api/compliance/audit-integrity` y persistencia real de alertas `Notificacion` a administradores en `AuditService::notifyCriticalChange()`. Certificado en `tests/Feature/Compliance/AuditHashChainIntegrityTest.php`.
- [x] **70.3 Step-Up MFA, WebAuthn/Passkeys & Sesiones Multi-Dispositivo:** Creada migración reversible `2027_01_02_000002_enhance_personal_access_tokens_and_create_user_passkeys.php`, `config/security.php`, `UserPasskey` (`BelongsToTenant`, `UserPasskeyFactory`, `UserPasskeyResource`, `UserPasskeySchema`), núcleo WebAuthn/FIDO2 en PHP 8.4 + OpenSSL puro (`CborDecoder`, `CoseKeyConverter` ES256/RS256, `WebAuthnService` con anti-clonación `sign_count`), `StepUpAuthService` + `RequireStepUpMfa` (`step_up.mfa` en `.p12`, `reversar`, `procesar`, `api-keys`), `PasskeyController`, `MfaController` (`/step-up/{status,passkey-options,verify}`), `SessionManagementService` + `UserSessionController` (`/api/sessions`) y refactor multi-dispositivo FIFO en `AuthService::issueSession()`. Certificado en `tests/Feature/Security/ZeroTrustAuthTest.php`.

---

## 23. Bloque 12 — Release `v6.7.0`: Gemini Enterprise AI v2, FinOps Durable y Automatización Bancaria/Fiscal (`FASE 71`)

### ✅ FASE 71 — Structured Outputs, Function Calling, AI FinOps Durable & Auto-Conciliación (`v6.7.0` — COMPLETADA 2027-01-01)
- [x] **71.1 `GeminiService` Nativo (`systemInstruction`, `responseSchema`, `functionDeclarations`, `embeddings`):** Migrado `GeminiService` a `systemInstruction` nativo y `responseMimeType: 'application/json'` + `responseSchema` (`GeminiPayloadBuilder`, `GeminiMediaLoader`), implementado `chatWithTools()` + `ChatbotToolDefinitions` (9 herramientas ERP con Function Calling real en `ChatbotService`) y embeddings reales `text-embedding-004` (`:embedContent`). Certificado en `tests/Feature/AI/GeminiV2AndFinOpsTest.php`.
- [x] **71.2 AI FinOps Durable (`ai_usage_logs`) & Caché Semántico (`B-08` cerrado):** Creada migración reversible `2027_01_03_000001_create_ai_usage_logs_and_batch_jobs_tables.php`, modelos/factories/schemas `AiUsageLog` y `AiBatchJob`, `AiFinOpsService` (costo USD en `bcmath`, agregación por módulo/modelo en `GET /api/ai/finops/usage`), incremento atómico `Cache::add()+Cache::increment()` + recuperación desde BD en `AiQuotaGuardService` (`B-08` ✅) y `AiSemanticCacheService` (SHA-256 por tenant en `OCRService` y `CabysClassifierService`).
- [x] **71.3 Colas Asíncronas IA, Fix N+1 CreditScoring & Auto-Conciliación ERP:** Creados `AiBatchJobService` + `ProcessAiBatchJob` (`NotTenantAware`, cola `ai`, webhook SSRF-safe + polling `GET /api/ai/jobs/{jobUuid}` + opt-in `async=true` en OCR/CABYS), optimizado `CreditScoringService::calculateAllScores()` vía `CreditScoreMetricsBatchLoader` (**`5N → 4` queries SQL exactas**), creado `php artisan ai:detect-anomalies` (programado diario `02:00` CR en `routes/console.php` con alertas `Notificacion`), e implementado `AiReconciliationService` + `AiPlatformController` (`POST /api/ai/reconciliation/bank-suggestions` y `POST /api/ai/reconciliation/fe-categorize/{id}`). Certificado en `tests/Feature/AI/AiAsyncBatchAndCreditScoringOptimizationTest.php` y `tests/Feature/AI/AiReconciliationTest.php`.

---

## 24. Bloque 13 — Release `v6.8.0 → v7.0.0`: Full-Text Search, Streaming Exports, PHPMD Cero-Deuda, Portabilidad SaaS y Sunset `v7.0.0` (`FASES 72–73`)

### 📐 FASE 72 — Full-Text Search, Streaming Exports, PHPMD Ratchet & Tenant Portability (`v6.8.0` — PLANIFICADA)
- [ ] **72.1 Full-Text Search & Acotación de Consultas:** Añadir índices `FULLTEXT` portables en `cabys`, `productos`, `clientes`, `proveedores`, `cuentas_contables` (erradicando los `89` full-scans `LIKE '%...%'`) y acotar los `134` `->get()` sin límite.
- [ ] **72.2 Motor Unificado de Exportaciones Streaming Asíncronas:** Reemplazar descargas síncronas en memoria por jobs streaming hacia S3/private con URLs temporales firmadas (`GET /api/exports/{export}/download`) y tabla `report_exports` con `BelongsToTenant`.
- [ ] **72.3 Ratchet `phpmd.baseline.xml` (`529 → 0`) & SaaS Tenant Lifecycle:** Regenerar `phpmd.baseline.xml` tras FASE 61 y establecer ratchet descendente automatizado en CI hasta `0` violaciones; crear Wizard de Onboarding de Tenants (plan contable CR + roles + configuración base) y exportación cifrada GDPR Art. 20 (Portabilidad de Datos) + offboarding seguro; retirar flag obsoleto `--parallel` de `TenantMigrateAllCommand`.

### 🗓️ FASE 73 — Release `v7.0.0`: Apagado Definitivo Sunset `ADR-002` y Contrato HTTP Canónico (`Post 2027-03-14`)
- [ ] **73.1 Retiro Físico de los 14 Alias Deprecados:** Previa validación `php artisan api:sunset-readiness` = `exit 0` (`>= 2027-03-14` y `0` hits en 30 días), retirar las 14 rutas alias de `routes/api/`, consolidar `ApiResponse` v7 en el 100% de controladores y certificar **`v7.0.0`**.

---

## 25. Tablero de KPIs Parte III (`v6.3.0 → v7.0.0`)

| Indicador Estratégico | Baseline `v6.3.0` | Logrado `v6.4.0` (Bloque 9 ✅) | Logrado `v6.5.0` (Bloque 10 + `70.0` ✅) | Logrado `v6.6.0` (Bloque 11 ✅) | Logrado `v6.7.0` (Bloque 12 ✅) | Meta `v7.0.0` (Bloque 13) |
|---|---:|---:|---:|---:|---:|---:|
| **Defectos latentes `B-01`–`B-12` (`v6.3.0`) + `B-13`–`B-22` (`v6.5.0`)** | `12` | ✅ `1` (`B-08`) | ✅ `2` (`B-08`, `B-22`) | ✅ `2` (`B-08`, `B-22`) | ✅ **`1`** (solo `B-22` → FASE 73 · **`B-08` cerrado**) | **`0`** |
| **Cobertura DGT v4.4 (`MensajeReceptor` `05/06/07`)** | `0%` (flag local) | ✅ **`100%` XSD + XAdES-EPES** | ✅ **`100%`** | ✅ **`100%`** | ✅ **`100%`** | `100%` |
| **Mutaciones financieras con `Idempotency-Key` + Outbox** | `0%` | `0%` | ✅ **`100%`** | ✅ **`100%`** | ✅ **`100%`** | `100%` |
| **Cobertura OpenAPI `#[OA\Schema]` sobre modelos** | `34 / 109` (`31%`) | `34 / 109` (`464` paths / `689` ops) | ✅ `112 / 112` (`100%`, `480` paths) | ✅ `113 / 113` (`100%`, `492` paths) | ✅ **`115 / 115` (`100%`, `496` paths)** | `100%` |
| **Integridad criptográfica `audit_logs` + Re-cifrado D6 + Zero-Trust** | `0%` | `0%` | `0%` | ✅ **`100%` Hash-Chain + CLI + Passkeys + Step-Up** | ✅ **`100%`** | `100%` |
| **AI FinOps durable + Gemini Structured/Tools** | Redis volátil / regex | Redis | Redis | Redis | ✅ **`100%` DB `ai_usage_logs` + Native v2 + 4-query CreditScoring** | `100%` |
| **Violaciones en `phpmd.baseline.xml`** | `529` | `≤ 450` | `529` *(pendiente instalar PHPMD local `B-21`)* | `≤ 250` | `≤ 150` | **`0` (eliminado)** |
| **Rutas alias deprecadas `ADR-002`** | `14` activas | `14` | `14` | `14` | `14` | **`0` (Sunset `v7.0.0`)** |

---

*Roadmap Maestro generado el 11 de diciembre de 2026 (Parte I, `FASES 44–57`, 100% trazable contra [docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)), ampliado el 16 de diciembre de 2026 (Parte II, `FASES 58–65`, deuda técnica post-GA) y expandido el 30 de diciembre de 2026 (Parte III, `FASES 66–73`, `v6.4.0 → v7.0.0`, basado en auditoría profunda de `v6.3.0`). Roadmap histórico v1–v5 preservado en [docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md](docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md).*
