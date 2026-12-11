# 🗺️ ROADMAP MAESTRO DE IMPLEMENTACIÓN Y CERTIFICACIÓN — `Senselab_Core_API`

> **Hoja de ruta técnica definitiva (`v5.7.0 → v6.0.0 Enterprise Production Certified`)**, elaborada a partir de la **[Auditoría Maestra Integral (2026-12-09)](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)** y de la **verificación forense en código fuente de las 43 fases históricas**.

| Control del Roadmap | Estado Verificado |
|---|---|
| **Fecha de Emisión** | 11 de diciembre de 2026 (sobre baseline forense del 9 de diciembre de 2026) |
| **Versión Base Actual** | `v5.6.2` (`0 CVEs` tras remediación Dependabot del 11 dic 2026 sobre baseline forense `v5.6.1`, commit `ba664d1b`, rama `chore/run-pending-migrations`) |
| **Fuente Forense Primaria** | [docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) (**74 grupos / 118 hallazgos verificados**) |
| **Documentación Secundaria (Histórico)** | [docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md](docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md) (Fases 1–43 archivadas íntegras) |
| **Reglas Obligatorias** | [.antigravity-rules.md](.antigravity-rules.md) (Reglas 1–4: Multi-Tenancy, Service Layer, OpenAPI PHP 8, Zero Placeholders) |
| **Calificación Actual → Meta** | 🔴 **`5.4 / 10`** (`v5.6.1`) → 🟢 **`9.5+ / 10`** (`v6.0.0 Enterprise Production Certified`) |
| **Alcance del Nuevo Roadmap** | **14 Fases Maestras (`FASES 44–57`)** en **5 Releases (`v5.7.0` → `v6.0.0`)** · Esfuerzo total estimado: **~300 horas** (1–2 ingenieros senior, 6–7 semanas) |

---

## 📑 Índice Navegable

1. [Resumen Ejecutivo y Trayectoria de Madurez (`v5.6.1 → v6.0.0`)](#1-resumen-ejecutivo-y-trayectoria-de-madurez-v561--v600)
2. [Auditoría Forense de Fases Históricas 1–43 (¿Realmente Están Completas?)](#2-auditoría-forense-de-fases-históricas-143-realmente-están-completas)
3. [Mapa Maestro de las 14 Nuevas Fases (`FASES 44–57`)](#3-mapa-maestro-de-las-14-nuevas-fases-fases-4457)
4. [Bloque 1 — Release `v5.7.0`: Contención de Seguridad, Multi-Tenancy y Supply Chain (`FASES 44–46`)](#4-bloque-1--release-v570-contención-de-seguridad-multi-tenancy-y-supply-chain-fases-4446)
5. [Bloque 2 — Release `v5.8.0`: Hacienda v4.4 Real, Esquema BD CRC y Motor Financiero (`FASES 47–50`)](#5-bloque-2--release-v580-hacienda-v44-real-esquema-bd-crc-y-motor-financiero-fases-4750)
6. [Bloque 3 — Release `v5.9.0`: Colas, Caché, OpenAPI 0-Ghost, Regla 2 y Compliance (`FASES 51–54`)](#6-bloque-3--release-v590-colas-caché-openapi-0-ghost-regla-2-y-compliance-fases-5154)
7. [Bloque 4 — Release `v5.10.0`: QA Honesto, CI MySQL/PG y Dominio Regulatorio CR (`FASES 55–56`)](#7-bloque-4--release-v5100-qa-honesto-ci-mysqlpg-y-dominio-regulatorio-cr-fases-5556)
8. [Bloque 5 — Release `v6.0.0`: FrankenPHP/Octane, Kubernetes, Repo y Certificación GA (`FASE 57`)](#8-bloque-5--release-v600-frankenphpoctane-kubernetes-repo-y-certificación-ga-fase-57)
9. [Matriz de Trazabilidad 100% (74 Grupos de Auditoría + Pendientes Legacy → Fases 44–57)](#9-matriz-de-trazabilidad-100-74-grupos-de-auditoría--pendientes-legacy--fases-4457)
10. [Tablero de KPIs y Criterios de Certificación por Release](#10-tablero-de-kpis-y-criterios-de-certificación-por-release)
11. [Protocolo de Gobernanza Anti-"Teatro de Calidad"](#11-protocolo-de-gobernanza-anti-teatro-de-calidad)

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
| **FASE 44** | `v5.7.0` | 🔴 P0 | Blindaje de Identidad, OAuth/SSO, RBAC, Swagger Auth y Anti-Fraude | 16 h | — | `SEC-01`, `SEC-03`, `SEC-04`, `SEC-05`, `SEC-11`, `SEC-14`, `SEC-19`, `F17.1` | 6.2 / 10 |
| **FASE 45** | `v5.7.0` | 🔴 P0 | Cierre Multi-Tenancy (Regla 1), SSRF Cero-Bypass y Perímetro Caddy/CF | 16 h | FASE 44 | `SEC-02`, `SEC-06`, `SEC-12`, `DOM-15 [SSRF/LFI]`, `PERF-01 [hotfix]` | 6.8 / 10 |
| **FASE 46** | `v5.7.0` | 🔴 P0 | Supply Chain (56 CVEs), Secretos, `.dockerignore` y Deploy Seguro | 12 h | — | `SEC-08`, `OPS-01`, `OPS-02`, `OPS-05`, `F14.5.2`, `F23` | **7.2 / 10** |
| **FASE 47** | `v5.8.0` | 🔴 P0 | Rescate Integral de Facturación Electrónica Hacienda v4.4 y XAdES-EPES | 30 h | FASE 45 | `DOM-01`, `DOM-02`, `DOM-03`, `DOM-04`, `DB-01`, `DB-08` | 7.6 / 10 |
| **FASE 48** | `v5.8.0` | 🔴 P0 | Migración Maestra BD: Precisión CRC `18,2`, FKs `RESTRICT` y Traits Core | 22 h | FASE 47 | `DB-02`, `DB-03`, `DB-04`, `DB-05`, `DB-06`, `DB-07`, `DB-09`, `DB-10`, `DT-1` | 7.9 / 10 |
| **FASE 49** | `v5.8.0` | 🔴 P0 | Integridad Contable, CxC/CxP, Declaraciones D-104/D-151 y Bancos | 22 h | FASE 48 | `DOM-05`, `DOM-06`, `DOM-07`, `DOM-08` | 8.1 / 10 |
| **FASE 50** | `v5.8.0` | 🔴 P0 | Orquestación Atómica de Inventario, Compras B2B, Ventas y Saldos Bancarios | 16 h | FASE 48 | `DOM-09`, `DOM-10`, `DOM-11`, `SEC-10`, `PERF-09 [locks/float]` | **8.3 / 10** |
| **FASE 51** | `v5.9.0` | 🔴 P0 | Colas Multi-Tenant, Redis Dual, Caché Seguro y Rate Limiting Post-Auth | 22 h | FASE 45 | `PERF-02`, `PERF-03`, `PERF-04`, `PERF-05`, `PERF-06`, `PERF-10`, `PERF-12`, `SEC-17` | 8.6 / 10 |
| **FASE 52** | `v5.9.0` | 🟠 P1 | Cero Rutas Rotas, Contratos OpenAPI/TS 0-Ghost y Estandarización REST | 18 h | FASE 47 | `API-01`, `API-02`, `API-04`, `F15.5`, `F18`, `F29`, `F43` | 8.8 / 10 |
| **FASE 53** | `v5.9.0` | 🟠 P1 | Cierre Real Regla 2 (Services), RBAC 100%, Cifrado en Reposo e IA Segura | 24 h | FASES 44, 52 | `API-03`, `SEC-09`, `SEC-13`, `SEC-15`, `SEC-16`, `SEC-21`, `DOM-15`, `F16/33` | 8.9 / 10 |
| **FASE 54** | `v5.9.0` | 🟠 P1 | Gobernanza Legal GDPR vs. CNPT (5 Años), `AuditLog` Tenant y Observabilidad | 14 h | FASE 51 | `SEC-07`, `SEC-18`, `SEC-20`, `DOM-16`, `PERF-11`, `DT-8/11` | **9.0 / 10** |
| **FASE 55** | `v5.10.0` | 🟠 P1 | PHPStan Nivel 8 Honesto, CI MySQL 8/PG y Cobertura Crítica Sin Tautologías | 32 h | FASES 46–54 | `QA-01`, `QA-02`, `QA-03`, `QA-04`, `QA-05`, `F19.2` | 9.2 / 10 |
| **FASE 56** | `v5.10.0` | 🟠 P1 | Motor Regulatorio Planilla/CCSS CR, Transporte Blindado y APIs Públicas CR | 24 h | FASES 48, 50 | `DOM-12`, `DOM-13`, `DOM-14`, `F26.1` | **9.3 / 10** |
| **FASE 57** | `v6.0.0` | 🟡 P2 | FrankenPHP/Octane Real, Kubernetes Hardened, 0 N+1, Git Limpio y Docs GA | 34 h | FASES 51–56 | `PERF-01`, `PERF-07`, `PERF-08`, `PERF-09`, `OPS-03`, `OPS-04`, `DOC-01`, `F22`, `F25.11` | **9.5+ / 10** |
| | | | **TOTAL ROADMAP `v5.7.0 → v6.0.0`** | **~302 h** | | **74/74 Grupos de Auditoría + 100% Brechas Legacy** | **🏆 GA** |

---

## 4. Bloque 1 — Release `v5.7.0`: Contención de Seguridad, Multi-Tenancy y Supply Chain (`FASES 44–46`)

> **Meta del Release (`v5.7.0` · Días 1–5 · ~44 horas):** Cerrar el **100% de vulnerabilidades de toma de cuenta, fuga cross-tenant, SSRF, fraude de negocio, secretos en Docker/CI y 56 CVEs activos**. Bloqueante obligatorio antes de abrir tráfico productivo.

---

### 🔴 FASE 44 — Blindaje de Identidad, OAuth/SSO, RBAC, Swagger Auth y Anti-Fraude (`v5.7.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `16 h` · **Depende de:** Ninguna
- **IDs cerrados:** `SEC-01`, `SEC-03`, `SEC-04`, `SEC-05`, `SEC-11`, `SEC-14`, `SEC-19`, `FASE 17.1`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 2 (Service Layer), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [ ] **44.1 Verificación Criptográfica Apple Sign-In (`SEC-01`):** Extraer `App\Services\Auth\AppleOAuthService` e inyectarlo en `app/Http/Controllers/API/AppleAuthController.php:76-99`; verificar firma RS256 contra JWKS oficial de Apple (`https://appleid.apple.com/auth/keys`, cacheado 1 h) usando `firebase/php-jwt`; validar estrictamente `iss === 'https://appleid.apple.com'`, `aud === config('services.apple.client_id')`, `exp` y `email_verified === true`; eliminar el `base64_decode` directo del JWT.
- [ ] **44.2 Cierre de Open Redirect OAuth, Intercambio Opaco y MFA en SSO (`SEC-05`, `SEC-19`):** Extraer `App\Services\Auth\OAuthProvisioningService` transaccional compartido por `GoogleAuthController.php:34-187` y `AppleAuthController.php:33-195`; validar `redirect_origin` estrictamente contra `config('cors.allowed_origins')` (`https://` obligatorio en prod); reemplazar `?token=<bearer>` en URL por un código opaco de un solo uso (TTL 60 s, SHA-256 en Redis) canjeable en `POST /api/auth/oauth/exchange`; exigir reto MFA (`MfaService::isEnabled()`) y validar `$usuario->empresa?->activo` tanto en SSO como en `AuthService.php:34-43` y `MfaChallengeService::resolve()`; proteger `AuthController::logout()` (`L164`) contra `TransientToken`.
- [ ] **44.3 Segregación RBAC Plataforma vs. Tenant y Anti-Escalada (`SEC-03`):** Separar en `database/seeders/RolesSeeder.php:73-76` los permisos de plataforma (`Super Administrador`) de los permisos de tenant (`Administrador`: retirar `crear/editar/eliminar-roles`, `crear/editar/eliminar-permisos`, `ver/crear/editar/eliminar-empresas`, compliance global); restringir escritura en `RolPolicy` y `PermisoPolicy` únicamente a `Super Administrador`; exigir en `RolUsuarioService.php:43-61` y `UsuarioService.php:110-116` validación `Usuario::where('empresa_id', $actor->empresa_id)->findOrFail()`, prohibición de asignar `Super Administrador` si el actor no lo es, e invalidación inmediata `$usuario->clearPermissionCache()`.
- [ ] **44.4 Cierre de Fraude en Transporte Self-Service y Seat Holding (`SEC-04`, `SEC-14`):** Retirar `POST /api/v1/transport/tickets/verify-failed-booking` del grupo público en `routes/api/transporte.php:103-111` (exigir `auth:sanctum` + `permission:editar-rutas` y verificación real server-to-server contra pasarela; eliminar `$estadoCobro = 'confirmado'` hardcodeado en `TransportSelfServiceTicketService.php:308` y fallback `empresa_id = 1` en `L311`); en `changeTrip()` eliminar `horas_minimas_anticipacion` de `ChangeTripRequest.php:25`, quitar `orWhere('id', $codigoBoleto)` (`L58`), exigir `$newTrip->empresa_id === $ticket->empresa_id` (`L102`) y emitir `'PendientePago'` cuando `$diferencia > 0`; en `TransportTripSeatController.php:102,160` eliminar `$validated['user_id']` (usar únicamente `auth('sanctum')->id()`); exigir `token_bloqueo` criptográfico en `TransportSeatHoldingService::releaseSeat()` (`L325-336`) y limitar a máx. 6 asientos activos por sesión/IP por viaje.
- [ ] **44.5 Cierre de Bypass Billing/Enterprise y `X-Senselab-Tenant-Id` (`SEC-11`):** Eliminar lectura del header `X-Senselab-Tenant-Id` en `TenantSubscriptionController.php:119-123` (derivar siempre desde `$user->empresa_id`); eliminar el bypass simulado Enterprise (`L27-28, L443-464`) respondiendo `503` si falta `STRIPE_SECRET` fuera de `local`/`testing`; actualizar plan local a `'active'` solo cuando Stripe confirme pago o vía webhook firmado; exigir `STRIPE_WEBHOOK_SECRET` en todo entorno no-`local`/`testing` y usar `Subscription::withoutGlobalScopes()` en `handleStripeWebhook()`; exigir `$subscription->status === 'active'` en `EnforceTenantPlanLimits.php:59` y operación atómica `Cache::lock` / `DB::increment` en `ai_queries_count_current_month`.
- [ ] **44.6 Protección de Swagger en Producción (`FASE 17.1` pendiente):** Configurar `config/l5-swagger.php:79-84` para aplicar `auth:sanctum` (o entorno condicional `APP_ENV === 'production' ? ['auth:sanctum'] : []`) en `'api'` y `'docs'`.

#### Criterios de Aceptación (Definition of Done)
- `php artisan test --filter="AppleAuth|GoogleAuth|MfaAuth|RbacEscalation|TransportFraud|SaaSBilling"` 100% en verde con aserciones estrictas (0 `[200, 422]`).
- Un JWT sin firma enviado a `POST /api/apple/callback` retorna `401`; `?redirect_origin=https://evil.example` retorna `422`.
- Un usuario recién registrado por Google SSO recibe `403` al intentar `POST /api/permisos`, `PUT /api/roles/1` o `POST /api/usuarios/{id}/roles` con `Super Administrador`.
- `POST /api/v1/transport/tickets/verify-failed-booking` sin credenciales retorna `401`.
- `GET /api/documentation` en `APP_ENV=production` sin token retorna `401`.

---

### 🔴 FASE 45 — Cierre Multi-Tenancy (Regla 1), SSRF Cero-Bypass y Perímetro Caddy/Cloudflare (`v5.7.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `16 h` · **Depende de:** FASE 44
- **IDs cerrados:** `SEC-02`, `SEC-06`, `SEC-12`, `DOM-15 [SSRF/LFI]`, `PERF-01 [Hotfix worker]`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy)

#### Tareas de Implementación
- [ ] **45.1 Endurecimiento Definitivo de `BelongsToTenant` y 25 FormRequests (`SEC-02`):** Reescribir `app/Traits/BelongsToTenant.php:12-29` para: (a) calificar columna con `$builder->qualifyColumn('empresa_id')`, (b) fallar cerrado `whereRaw('1 = 0')` en contexto HTTP cuando `resolveTenantId() === null`, (c) **sobrescribir siempre** `$model->setAttribute('empresa_id', $tenantId)` en `creating`, (d) lanzar `MultiTenancyException` si `$model->isDirty('empresa_id')` en `updating`. Remover `'empresa_id'` de los **25 FormRequests** (`16` `Store*Request` + `7` `Update*Request` + `2` adicionales) y de `$fillable` en los 55 modelos `BelongsToTenant` (asignándolo exclusivamente vía trait o `forceFill` en seeders/CLI).
- [ ] **45.2 Aislamiento de `HeaderSubdomainTenantFinder` y `AuthenticateApiKey` (`SEC-19`):** Agregar `->where('activo', true)` en `HeaderSubdomainTenantFinder.php:79-94` con caché corto (60 s, invalidado al actualizar `Empresa`); envolver `AuthenticateApiKey::handle()` (`L52`) en `try { return $next($request); } finally { Empresa::forgetCurrent(); }`.
- [ ] **45.3 Blindaje Total Anti-SSRF en Webhooks Core y Portal (`SEC-06`):** Aplicar `ValidateWebhookUrlRule` a `StoreTenantWebhookRequest.php:23` y `UpdateTenantWebhookRequest.php:23`; endurecer `ValidateWebhookUrlRule.php:22-280` (lista blanca de puertos `[443]` en prod / `[80, 443]` en dev, resolver **todos** los registros `DNS_A` y `DNS_AAAA`, rechazar `FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE` + `100.64.0.0/10` + `::ffff:0:0/96` + `fc00::/7` + `fe80::/10`, corregir máscara IPv6 en `L270`); crear `App\Services\Http\SafeWebhookHttpClient` con `->withoutRedirecting()` y pinning `CURLOPT_RESOLVE` usado tanto por `DeliverWebhookJob.php:98-117` como por `WebhookService::probar()` (`L84-124`); no persistir cuerpos crudos de respuestas no-2xx en `webhook_logs.respuesta`.
- [ ] **45.4 Cierre de SSRF y Lectura de Archivos Locales (LFI) en Servicios IA (`DOM-15`):** Eliminar descarga de URLs `http(s)://` arbitrarias y lectura de rutas de sistema de archivos (`file_exists()`/`file_get_contents()`) en `GeminiService.php:360-404`, `OpenAIService.php:321-360` y `OCRService.php:295-300`; aceptar únicamente `UploadedFile` validado o rutas confinadas dentro de `Storage::disk('private')` con validación de prefijo y MIME real; mover `apiKey` de Gemini desde `?key=` a cabecera `x-goog-api-key` (`GeminiService.php:298,319,348`).
- [ ] **45.5 Perímetro Caddy `:443`, `TrustCloudflareProxy` y Hotfix `Dockerfile.frankenphp` (`SEC-12`, `PERF-01`):** Añadir matcher `@internal_only` al bloque `:443` de dominios custom en `docker/caddy/Caddyfile.production:93-115`, eliminar el proxy productivo a Vite `127.0.0.1:5173` (`L109`), alinear `on_demand_tls.ask` al puerto/socket real con `CADDY_ASK_TOKEN`, e instruir a Caddy para eliminar `CF-Connecting-IP` si la IP remota no pertenece a rangos oficiales de Cloudflare; hacer `CADDY_ASK_TOKEN` obligatorio (fail-closed) en `TenantDomainController::caddyAsk()` (`L140-177`) y verificar IP de peer original no reescrita en `ProtectMetricsEndpoint.php:45-55`; retirar temporalmente `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` de `Dockerfile.frankenphp:65` y agregar `USER` no-root (`laravel`) hasta la integración completa de Octane en FASE 57.

#### Criterios de Aceptación (Definition of Done)
- Suite `TenantSpoofingAndSsrfTest` verifica: (a) `POST`/`PUT` con `empresa_id` ajeno ignora/rechaza el valor, (b) `http://169.254.169.254`, `http://[::ffff:127.0.0.1]`, redirects `307` hacia `127.0.0.1` y rutas `.env` en OCR son bloqueados con `422`/`DomainException`, (c) `CF-Connecting-IP: 127.0.0.1` desde fuera de rangos Cloudflare no accede a `/api/metrics` ni `/api/internal/caddy/ask`.
- `Dockerfile.frankenphp` arranca como usuario no-root (`whoami != root`) y responde `200` en `/api/health/live` sin crash-loop.

---

### 🔴 FASE 46 — Supply Chain (56 CVEs), Secretos, `.dockerignore` y Deploy Seguro (`v5.7.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `12 h` · **Depende de:** Ninguna (ejecutable en paralelo con FASE 44–45)
- **IDs cerrados:** `SEC-08`, `OPS-01`, `OPS-02`, `OPS-05`, `FASE 14.5.2`, `FASE 23`

#### Tareas de Implementación
- [ ] **46.1 Remediación de CVEs Activos y Extensiones PHP (`OPS-05`):**
  - [x] *Completado anticipadamente en `v5.6.2` (2026-12-11):* Actualizados `laravel/framework` (`v12.77.0`), `robrichards/xmlseclibs` (`4.0.2` + hardening `FirmaDigitalService::verificarFirma() === 1`), `darkaonline/l5-swagger` (`10.1.0`), `symfony/*` (`v7.4.26` / `filesystem 8.2.1`), `guzzlehttp/guzzle` (`7.18.0`), `phpseclib` (`3.0.59`), `league/commonmark` (`2.10.12`), `nesbot/carbon` (`3.15.2`); retirado el paquete abandonado `doctrine/annotations`; eliminados `surge@0.27.3` y override `tar` en `package.json` (**`86 advisories → 0`**, verificado con `composer audit --locked`, `pnpm audit` y `1,800` tests pasando en `senselab_php`).
  - [ ] *Pendiente en Fase 46:* Declarar extensiones PHP obligatorias en `composer.json` (`ext-bcmath`, `ext-openssl`, `ext-dom`, `ext-simplexml`, `ext-libxml`, `ext-pdo`, `ext-mbstring`).
- [ ] **46.2 Blindaje de `.dockerignore` y `Dockerfile` (`OPS-01`):** Agregar a `.dockerignore`: `aws-pem/`, `*.pem`, `*.key`, `*.p12`, `*.pfx`, `.env*`, `!.env.example`, `production_credentials_to_change.txt`, `storage/app/certificates/`, `*.sql`, `*.pdf`, `scripts/purge_secrets.sh`, `.git/`, `tests/`, `docs/`. Fijar digests/versiones exactas en `Dockerfile` y `Dockerfile.frankenphp`, retirar `git`/`*-dev` de la etapa final y dejar código de aplicación solo-lectura para el usuario PHP-FPM (`storage/` y `bootstrap/cache/` escribibles).
- [ ] **46.3 Rotación y Erradicación de Secretos en Código/Migraciones/Historial (`SEC-08`, `FASE 14.5.2`):** Rotar en producción las contraseñas de `admin@scisenselab.com`, `deadmooncr@gmail.com`, usuarios MySQL, `APP_KEY` y la llave `Senselab-key-holder.pem` si alguna imagen fue subida; neutralizar `2026_06_15_000000_reset_admin_passwords.php` y `2026_06_16_000000_align_production_founder_emails.php` eliminando toda contraseña literal y reemplazando con comando Artisan seguro por consola/env; borrar líneas de `echo` de contraseñas en `FoundersSeeder.php:212,216`; sacar `.env.testing` y `.env.docker` del tracking reemplazándolos por `.env.testing.example` y `.env.docker.example`; sanitizar `docker/mysql/init.sql:8`; ejecutar limpieza de historial Git con `git filter-repo` coordinada con el equipo.
- [ ] **46.4 Reparación Crítica de Pipelines CI/CD y Scripts de Deploy (`OPS-02`):** En `.github/workflows/deploy-production.yml:36-77` y `deploy-staging.yml:36-66` **excluir `.env`, `storage/app/certificates/**` y `storage/app/public/**` de `rsync --delete`** (o migrar a despliegue por imagen inmutable etiquetada con SHA); eliminar el job de deploy duplicado y competidor en `ci-cd.yml:168-188`; corregir dominio de smoke tests (`api.scisenselab.com`) y `NODE_VERSION: '20'`; reemplazar `aquasecurity/trivy-action@master` (`tests.yml:145`) y **todas** las actions de los 9 workflows por commit SHA de 40 caracteres; añadir `permissions: contents: read` global en todos los workflows; crear `.github/dependabot.yml` y gates de `composer audit`, `pnpm audit --audit-level=high`, `gitleaks` y escaneo Trivy de imagen Docker; corregir `scripts/deploy.sh:78,80` (nunca ignorar fallos PHPUnit) y endurecer `scripts/deploy_gemini_key.sh` (`StrictHostKeyChecking=yes`, sin interpolación en `sed`, sin imprimir prefijo de clave).

#### Criterios de Aceptación (Definition of Done)
- `composer audit --locked` = **0 advisories**; `pnpm audit` = **0 vulnerabilities**.
- `docker build` + inspección de imagen (`docker run --rm --entrypoint sh <img_id> -c 'find / -name "*.pem" -o -name "*.p12" -o -name ".env"'`) retorna vacío.
- `trivy image` sobre la imagen construida reporta 0 secretos detectados y 0 CVEs críticos sin parche.
- Simulación de deploy en staging confirma preservación intacta de `.env`, `APP_KEY` y `storage/app/certificates/`.

---

## 5. Bloque 2 — Release `v5.8.0`: Hacienda v4.4 Real, Esquema BD CRC y Motor Financiero (`FASES 47–50`)

> **Meta del Release (`v5.8.0` · Semanas 2–3 · ~90 horas):** Garantizar que cada factura electrónica sea criptográfica y estructuralmente válida ante el Ministerio de Hacienda v4.4, que el esquema MySQL/PostgreSQL soporte montos empresariales en colones sin desbordamiento ni borrado en cascada, y que los libros contables, CxC/CxP, D-104/D-151, bancos, inventario y ventas mantengan exactitud `bcmath` bajo concurrencia.

---

### 🔴 FASE 47 — Rescate Integral de Facturación Electrónica Hacienda v4.4 y XAdES-EPES (`v5.8.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `30 h` · **Depende de:** FASE 45
- **IDs cerrados:** `DOM-01`, `DOM-02`, `DOM-03`, `DOM-04`, `DB-01`, `DB-08`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [ ] **47.1 Corrección de Clave Numérica 50 Dígitos (`DOM-01`):** Corregir `app/Services/Hacienda/ClaveNumericaGenerator.php:29-40,102-105,253-262` a `PAIS_COSTA_RICA = '506'`, `LONGITUD_PAIS = 3`, `LONGITUD_FECHA = 6`, `formatearFecha()` → `$fecha->format('dmy')`, y offsets de `validar()`/`extraerInformacion()`; añadir golden fixture con clave oficial de 50 dígitos en `ClaveNumericaGeneratorTest`.
- [ ] **47.2 Reescritura Criptográfica de `XadesEpesSigner` (`DOM-02`):** En `app/Services/Hacienda/Xml/XadesEpesSigner.php`: (a) capturar un único `$this->signingTime` inmutable por invocación de `sign()` y reutilizar exactamente el mismo `DOMElement` para `SignedProperties` (construyendo el árbol `<ds:Signature>` dentro de `$this->doc` antes de canonicalizar C14N); (b) reemplazar `DEFAULT_POLICY_URL` placeholder (`DGT-R-000-2024.pdf`) por la resolución vigente `MH-DGT-RES-0027-2024` y `DEFAULT_POLICY_HASH` por el Base64 de los **32 bytes crudos** SHA-256 (44 caracteres, no 88); (c) calcular `<ds:X509SerialNumber>` con `gmp_strval(gmp_init($certInfo['serialNumberHex'], 16), 10)` (eliminando `hexdec()` float overflow); (d) reescribir `escapeRdn()` con `strtr()` sin doble escape; (e) agregar `Id` y `<ds:Reference>` sobre `<ds:KeyInfo>`; (f) pasar `LIBXML_NONET` en todo `loadXML()` y limpiar `$this->privateKey` en `finally`.
- [ ] **47.3 Reparación de `FirmaDigitalService` y `XmlComprobanteBuilder` + Validación XSD Oficial (`DOM-03`):** En `FirmaDigitalService.php:175,235-248,360-425,479-528`: implementar conversión real de `.p12` legacy RC2-40 de Hacienda bajo OpenSSL 3 (`proc_open` con `['openssl', 'pkcs12', '-legacy', ...]` pasando PIN vía descriptor `pass:fd`, nunca por argumentos CLI); corregir `$certs['key']` → `$certs['pkey']`; exigir `$empresaId` explícito en `firmar()`; corregir `verificarFirma()` agregando `$objDSig->validateReference()` y `idKeys = ['Id', 'ID']`; pasar `LIBXML_NONET`. En `XmlComprobanteBuilder.php:52,83-88,141-161,248,738,790,974-1199`: ubicar `<ProveedorSistemas>` en posición #2 (con cédula real del proveedor), corregir `<TarifaExonerada>`, `<TotalMontoImpuesto>` (neto de exoneración), añadir soporte completo para tipos `08` (FEC), `09` (FEE) y **`10` (REP — Recibo Electrónico de Pago)**; ejecutar `$comprobante->loadMissing([...])` al inicio de `build()`, migrar acumuladores `(float)` a `bcmath` escala 5, usar `createTextNode()` para todo texto y **validar el XML resultante con `$doc->schemaValidate()` contra los XSD oficiales v4.4 locales antes de firmar**.
- [ ] **47.4 Aislamiento Tenant de `FeOAuthToken`, Jobs Hacienda y Consecutivos Únicos (`DOM-04`, `DB-08`):** Crear migración añadiendo `empresa_id` (FK `RESTRICT`) a `fe_oauth_tokens`, aplicar `BelongsToTenant` y cast `'encrypted'` a `access_token`/`refresh_token`; corregir `FeOAuthToken::scopeUltimoValido(): Builder` (eliminar `->first()`) y `getProximoExpirarAttribute()` (`<= 45` segundos en vez de `<= 5` minutos); envolver refresh en `Cache::lock("hacienda:oauth:{$empresaId}:{$ambiente}", 15)` y quitar `sleep()` síncrono en `HaciendaApiClient.php:241`. Corregir `EnviarComprobanteJob` (`num_identificacion_dgt`, `Cache::lock` + `lockForUpdate()`, `onQueue('hacienda')`, `\Throwable`, rutas relativas por tenant), `ConsultarEstadoComprobanteJob` (`ind-estado` + `base64_decode($data['respuesta-xml'])`, actualizar BD **antes** de despachar `ProcesarRespuesta`, reemplazar `self::dispatch()` infinito por `$this->release()` con `consultas_estado_count` máximo y `onQueue('hacienda')`), `ProcesarRespuestaHaciendaJob` (`LIBXML_NONET`, eventos/notificaciones reales en `L217-260`, `onQueue('hacienda')`) y `SyncHaciendaJob` (`num_identificacion_dgt`, timeout, claves config reales). Enrutar **100% de consecutivos** (`VentaService`, `ComprobanteElectronicoService::anular()`) por `ConsecutivoFeService::obtenerSiguiente()` (con tope `9999999999` y bloqueo de reset hacia atrás), poner clave de 50 dígitos en `InformacionReferencia.Numero` e impedir notas de crédito duplicadas.
- [ ] **47.5 Eliminación del Split-Brain `hacienda_comprobantes` (`DB-01`):** Consolidar `comprobantes_electronicos_fe` como fuente única de verdad añadiendo `venta_id` nullable con FK `RESTRICT` (backfill vía `clave`), migrar `HaciendaController` al nuevo `HaciendaWorkflowService` operando sobre `ComprobanteElectronicoFe`, corregir los códigos DGT (`01`–`10`), y deprecar/archivar la tabla duplicada `hacienda_comprobantes` (eliminando el `down()` destructivo `50 → 29` en `2026_04_07_000000`).

#### Criterios de Aceptación (Definition of Done)
- Todos los tipos de documento (`01, 02, 03, 04, 08, 09, 10`) pasan `$doc->schemaValidate()` contra los XSD oficiales de Hacienda v4.4 en PHPUnit.
- Firma XAdES-EPES pasa `verificarFirma()` con `validateReference() === true`, incluso simulando cruce de segundo entre digest y objeto.
- Test multi-tenant confirma que Tenant A y Tenant B mantienen tokens OAuth aislados en `fe_oauth_tokens` y que un token recién creado NO dispara refresh en la siguiente llamada.
- Test de `ConsultarEstadoComprobanteJob` con payload real Hacienda (`ind-estado: aceptado`, `respuesta-xml` base64) actualiza estado, guarda XML en disco por tenant y detiene sondeo al alcanzar el límite máximo.

---

### 🔴 FASE 48 — Migración Maestra BD: Precisión CRC `18,2`, FKs `RESTRICT` y Traits Core (`v5.8.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `22 h` · **Depende de:** FASE 47
- **IDs cerrados:** `DB-02`, `DB-03`, `DB-04`, `DB-05`, `DB-06`, `DB-07`, `DB-09`, `DB-10`, `DT-1`

#### Tareas de Implementación
- [ ] **48.1 Ampliación Monetaria CRC `decimal(18,2)` y Porcentajes `decimal(5,2)` (`DB-03`):** Crear migración forward-safe ampliando todas las 20 columnas `decimal(10,2)` y 5 `decimal(12,2)` monetarias (`ventas.*`, `detalle_asientos.debe/haber`, `pagos.monto` + default `'CRC'`, `pagos_nomina.*`, `tiquetes_detalle.*`, `asientos_bloqueos_temporales.monto_pago`, `rutas.tarifa_base`, `ruta_tarifas_tramos.precio_*`, `deducciones_legales.monto_fijo`, `reservas.monto_total`) a `decimal(18,2)`, y todas las columnas de porcentaje/tarifa `decimal(4,2)` en `fe_linea_impuestos`, `fe_lineas_detalle` y `fe_surtido_impuesto` a `decimal(5,2)` para admitir exoneraciones del **`100.00%`**.
- [ ] **48.2 Conversión de 35+ FKs Fiscales/Contables/Auditoría a `ON DELETE RESTRICT` e Índices Faltantes (`DB-04`):** Migrar a `ON DELETE RESTRICT` las FKs sobre `ventas`, `detalle_ventas`, `comprobantes_electronicos_fe` + 8 tablas hijas `fe_*`, `consecutivos_fe`, `comprobantes_recibidos_electronicos`, `mensajes_hacienda`, `asientos_contables`, `detalle_asientos`, `declaraciones_tributarias`, `retenciones_impuestos`, `cuentas_por_cobrar/pagar` y sus pagos, `cuentas_bancarias`, `movimientos_bancarios`, `conciliaciones_bancarias`, `periodos_nomina`, `nomina_empleados`, `planillas_ccss`, `ordenes_compra`, `entradas/salidas_inventario`, `auditoria_actividades` y `gdpr_deletion_requests.user_id`. Agregar las 7 FKs+índices faltantes en `pagos`, las 4 FKs+índices en `pagos_nomina`, índice en `etiquetas.empresa_id`, eliminar la FK duplicada contradictoria en `cuentas_contables.cuenta_padre_id` y agregar `UNIQUE` activo en `(empresa_id, codigo)`.
- [ ] **48.3 Índice Único Parcial en `tiquetes_detalle` y Soft-Delete Uniques (`DB-05`):** Reemplazar `unique_horario_asiento` (`2025_11_19_100145:31`) por columna generada `STORED` (`active_seat_lock` = `NULL` cuando `eliminado = 1` o `estado IN ('Cancelado','Cambiado','Reembolsado')`, incluyendo tramo `parada_origen_id-parada_destino_id`) con índice `UNIQUE`, desbloqueando reventa de asientos cancelados/cambiados/multitramo; aplicar el mismo patrón de unicidad activa a `usuarios.email`, `url_shorter_db(empresa_id, slug)`, `productos(empresa_id, codigo)` y `ruta_paradas(ruta_id, orden)`.
- [ ] **48.4 Corrección de `config/database.php`, `my.cnf` y Migraciones Multi-DB (`DB-02`, `DB-10`):** Eliminar `'read' => []` / `'write' => []` incondicionales en `config/database.php:75-80` (usar spread condicional solo cuando `DB_READ_WRITE_SPLIT=true`) y fijar `'engine' => 'InnoDB'` (`L92`); cambiar `docker/mysql/my.cnf:16` a `innodb_flush_log_at_trx_commit = 1`; corregir `2025_11_24_120000_add_foreign_keys_and_missing_indexes.php` (`dropForeign($string)` sin array, sin `DATABASE()`/backticks incompatibles con PostgreSQL, respetando `empresa_id NULL` en `zonas_geograficas`); eliminar los 3 índices duplicados de `2025_11_24_065646`.
- [ ] **48.5 Corrección Masiva de Modelos y Traits Core (`DB-06`, `DB-07`, `DB-09`, `DT-1`):**
  - `Configuracion`: decidir vía migración si añade `activo`/`eliminado` o los retira del modelo y corrige `boot()` (`when($configuracion->exists, ...)`).
  - `HasCustomSoftDeletes`: reescribir como `Scope` + macros de Builder (`onDelete()` para que `where()->delete()` en bulk sea soft-delete real, `withTrashed()`/`onlyTrashed()` encadenables, persistencia de `deleted_by`, y `restore()` restaurando `activo = true` y `$this->exists = true`).
  - `HasAuditFields.php:68,129,146-147`: quitar doble `json_encode()`, filtrar `creado_en`/`actualizado_en`, ampliar `$camposSensibles` con campos MFA/tokens/secretos y quitar `empresa_id ?? 1` en `AuditoriaActividad::registrar()`.
  - Corregir los **8 modelos** con `HasActiveScope` roto (soporte configurable `$activeColumn = 'activa'` en 3 y retiro del trait en 5), agregar `HasCustomSoftDeletes` a los **11 modelos** que tienen columna `eliminado` sin el trait (incl. `ComprobanteRecibidoElectronico` y `ConsecutivoFe`), corregir los **4 pivotes** a `->withTimestamps('creado_en', 'actualizado_en')`, agregar `$fillable` faltantes a `BusUnidad`, eliminar `eliminado` de `$fillable` en 6 modelos, añadir `$table = 'reservas'` a `Reserva`, agregar timestamps a `ModeloBus` (`DT-1`), eliminar modelo duplicado huérfano `UsuarioRol` y `UserFactory` roto, y crear las 15 factories faltantes.

#### Criterios de Aceptación (Definition of Done)
- `php artisan migrate:fresh && php artisan migrate:rollback && php artisan migrate` verde en **MySQL 8.0, PostgreSQL 16 y SQLite**.
- Test en MySQL inserta venta y asiento de **₡250,000,000.00** y exoneración de **`100.00%`** sin error `1264`.
- Test confirma que `Model::where('id', $id)->delete()` realiza soft-delete (fila preservada con `eliminado = true`), que intentar `DELETE FROM empresas` con ventas falla por FK `RESTRICT`, y que un asiento cancelado/cambiado en `tiquetes_detalle` puede revenderse inmediatamente.

---

### 🔴 FASE 49 — Integridad Contable, CxC/CxP, Declaraciones D-104/D-151 y Conciliación Bancaria (`v5.8.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `22 h` · **Depende de:** FASE 48
- **IDs cerrados:** `DOM-05`, `DOM-06`, `DOM-07`, `DOM-08`

#### Tareas de Implementación
- [ ] **49.1 Sincronización Atómica de `monto_pendiente` y Anti-Sobrepago (`DOM-05`):** Refactorizar `PagoService.php:70-196`, `PagoCuentaCobrarService.php:44-74` y `PagoCuentaPagarService.php:44-74` para adquirir `lockForUpdate()` sobre la cuenta (y sobre el pago al actualizar/eliminar) dentro de `DB::transaction()`; usar `bcmath` para validar `monto > 0` y `monto <= monto_pendiente`; actualizar atómicamente `monto_pagado`, **`monto_pendiente`** y `estado` (revirtiendo a `'Pendiente'`/`'Vencida'` si al reversar vuelve a `0`); proteger contra doble eliminación; mover `PagoRecibidoEvent::dispatch` a `DB::afterCommit()`; impedir en `CuentaPorCobrarService`/`CuentaPorPagarService` sobrescribir `monto_original`/`monto_pagado`/`monto_pendiente` desde `actualizar()`.
- [ ] **49.2 Inmutabilidad de Partida Doble en `AsientoContableService` (`DOM-06`):** Exigir ≥ 2 líneas, montos no negativos, cuentas hoja del mismo tenant y `bccomp($debe, $haber, 2) === 0` antes de mayorizar (`AsientoContableService.php:24-52,119-199`); eliminar capacidad de fijar `'estado' => 'Mayorizado'` desde `crear()`/`actualizar()`; prohibir `actualizar()` y `eliminar()` cuando `estado === 'Mayorizado'` o el período fiscal esté cerrado; implementar método `reversar(AsientoContable $asiento)` que genere contra-asiento espejo; reemplazar `generarNumeroAsiento()` sin bloqueo por tabla `secuencias_contables(empresa_id, anio, ultimo_numero)` con `lockForUpdate()` derivado del año de `fecha_asiento` y exigir `int $empresaId` no-nulo.
- [ ] **49.3 Corrección Tributaria D-104 y D-151 (`DOM-07`):** En `TaxReportingService.php:35-494`: (a) basar débito fiscal D-104 en `ComprobanteElectronicoFe` aceptados por Hacienda (incl. Notas de Crédito independientes) y crédito fiscal exclusivamente en `ComprobanteRecibidoElectronico` aceptados respetando `condicion_impuesto` y crédito parcial (eliminando `OrdenCompra` del crédito IVA bajo Ley 9635 Art. 21); (b) convertir todo monto no-CRC mediante `bcmul($monto, $tipoCambio, 5)` antes de sumar; (c) eliminar clamping de débito neto negativo a `0.00`; (d) desglosar `Exento`, `Exonerado`, `No Sujeto` y `Exportación` por separado (prorrata IVA Art. 31) y soportar arrastre de `saldo_a_favor`; (e) impedir que `guardarBorrador()` sobrescriba declaraciones `'presentada'`/`'pagada'`; (f) en D-151 excluir operaciones respaldadas por FE según DGT-R-071-2019, aplicar umbral ₡50,000 a servicios específicos, reemplazar `array_sum()` float por `bcadd()` y neutralizar celdas iniciadas con `= + - @` en `exportarD151Csv()`.
- [ ] **49.4 Rediseño de Conciliación Bancaria SINPE/ACH (`DOM-08`):** Crear tabla dedicada `extractos_bancarios_lineas` (separada de `movimientos_bancarios` para eliminar la auto-conciliación banco-vs-banco) con hash único `(cuenta_bancaria_id, fecha, tipo, monto, ref_50, line_seq)`; corregir `ConciliacionBancariaService.php:520-547` para parsear `"1250,50"` como `1250.50` (eliminando inflación 100×) y fechas CR `d/m/Y H:i:s` sin flip a formato US; exigir coincidencia de dirección débito/crédito en Pase 1; usar `bcmath` para tolerancias y `lockForUpdate()` sobre `CuentaBancaria` y candidatos; calcular saldo contable histórico a `periodo_fin` (no `saldo_actual` vivo); validar pertenencia de `$asientoContableId` al `$empresaId` en `conciliarManual()`.

#### Criterios de Aceptación (Definition of Done)
- Suite financiera en MySQL verifica: pagar el 100% de una CxC deja `monto_pendiente === '0.00'` y `estado === 'Pagada Totalmente'`; eliminar ese pago restaura `monto_pendiente === monto_original` y `estado === 'Pendiente'`; intento de editar/borrar asiento `Mayorizado` lanza `409 Conflict`.
- Test D-104 con facturas en USD (`tipo_cambio = 510.00`) + Notas de Crédito + Órdenes de Compra comprueba conversión exacta `bcmath` a CRC y exclusión de OCs del crédito fiscal.
- Test CSV bancario con `"1250,50"` y `"09/12/2026 14:30"` produce `1250.50` y `2026-12-09`, sin auto-conciliarse contra sí mismo.

---

### 🔴 FASE 50 — Orquestación Atómica de Inventario, Compras B2B, Ventas y Saldos Bancarios (`v5.8.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `16 h` · **Depende de:** FASE 48
- **IDs cerrados:** `DOM-09`, `DOM-10`, `DOM-11`, `SEC-10`, `PERF-09 [MovimientoBancario/float]`

#### Tareas de Implementación
- [ ] **50.1 Bloqueo de Encabezados e Idempotencia en Inventario (`DOM-09`, `SEC-10`):** En `EntradaInventarioService.php:104-189` y `SalidaInventarioService.php:101-186`: re-leer y bloquear el encabezado con `lockForUpdate()` dentro de `DB::transaction()`; exigir estado `'pendiente'`/`'borrador'` (rechazando `'Cancelada'` y `'Procesada'`); bloquear `actualizar()`/`eliminar()` en documentos `'Procesada'`; ordenar `$detalles` por `producto_id` antes de bloquear `InventarioProducto` (prevención de deadlocks InnoDB); almacenar `costo_promedio` a 4 decimales con `bcmath`; agregar `->where('empresa_id', $entrada->empresa_id)` al `update` de `Producto` (`L180-182`); despachar `InventarioBajoEvent` en `DB::afterCommit()`.
- [ ] **50.2 Blindaje de Órdenes de Compra y Kardex (`DOM-10`, `SEC-10`):** En `OrdenCompraService.php:101-131,264-289,555-870`: bloquear `OrdenCompra` e `InventarioProducto` (ordenados por `producto_id`) con `lockForUpdate()` en `recibir()`; agregar duplicados de `producto_id` en `$payload['items']` y validar `cantidad_recibida > 0`; añadir `->where('empresa_id', $empresaId)` en `L741-743`; migrar `crear()` y `obtenerKardexProducto()` de `(float)` a `bcmath`; exigir cuenta contable de IVA explícita (no capitalizar IVA en inventario), usar estado `'Mayorizado'`, arrancar replay de Kardex en `0.0000` y calcular costo promedio ponderado por stock entre almacenes; bloquear secuencia `generarNumeroOrden()`.
- [ ] **50.3 Orquestación Completa y Atómica de `VentaService` (`DOM-11`):** En `VentaService.php:61-130,224-304,383-456`: corregir `$venta->cliente->numero_identificacion` (`L107`), `estado_venta` y `monto_total_venta` en `generarReportePdf()` (`L253-265`); eliminar cédula ficticia `'310112345678'` (`L93`); sumar cantidades por `producto_id`, bloquear `InventarioProducto` ordenados y **verificar `bccomp($stock, $qty, 4) >= 0` bajo el lock**; migrar cálculo de líneas/impuestos a `bcmath`; generar atómicamente `SalidaInventario`, `CuentaPorCobrar` (si crédito), `AsientoContable` y `ComprobanteElectronicoFe` completo con `FeLineaDetalle` + `ConsecutivoFeService::obtenerSiguiente()` despachando `EnviarComprobanteJob` vía `DB::afterCommit()`; implementar `anular()` idempotente que restaure stock, cancele CxC, genere contra-asiento contable y emita Nota de Crédito tipo `03`.
- [ ] **50.4 Bloqueo Bancario y Alcance de `EmpresaController::index()` (`SEC-10`, `PERF-09`):** Agregar `lockForUpdate()` sobre `CuentaBancaria` + aritmética `bcmath` en `MovimientoBancarioService.php:22-32,55-64`; restringir `EmpresaController::index()` (`L98`) a `where('id', $request->user()->empresa_id)` salvo `Super Administrador`.

#### Criterios de Aceptación (Definition of Done)
- Tests de concurrencia/idempotencia demuestran: 0 stock negativo, 0 doble recepción en OC (incluso enviando el mismo `producto_id` dos veces en `items`), `generarReportePdf()` retornando PDF válido con montos reales, y `VentaService::anular()` revirtiendo inventario + CxC + asiento + creando NC tipo `03`.
- `GET /api/empresas` autenticado como `Administrador` de Tenant A retorna únicamente la empresa A.

---

## 6. Bloque 3 — Release `v5.9.0`: Colas, Caché, OpenAPI 0-Ghost, Regla 2 y Compliance (`FASES 51–54`)

> **Meta del Release (`v5.9.0` · Semanas 4–5 · ~78 horas):** Eliminar fallas operativas de colas/Redis/caché/rate-limiting, erradicar el 100% de rutas rotas y contratos OpenAPI/TS fantasma, cerrar las violaciones reales de Regla 2 y RBAC, asegurar el módulo de IA y alinear GDPR con la retención fiscal costarricense.

---

### 🔴 FASE 51 — Colas Multi-Tenant, Redis Dual, Caché Seguro y Rate Limiting Post-Auth (`v5.9.0`)

- **Prioridad:** CRÍTICA (P0) · **Esfuerzo:** `22 h` · **Depende de:** FASE 45
- **IDs cerrados:** `PERF-02`, `PERF-03`, `PERF-04`, `PERF-05`, `PERF-06`, `PERF-10`, `PERF-12`, `SEC-17`

#### Tareas de Implementación
- [ ] **51.1 Compatibilidad Spatie Multitenancy y `retry_after`/`after_commit` en Colas (`PERF-02`, `PERF-03`):** Implementar `Spatie\Multitenancy\Jobs\NotTenantAware` en los jobs globales o con `$empresaId` explícito (`CleanCacheJob`, `DispatchScheduledReportsJob`, `DeliverWebhookJob`, `GeneratePdfReportJob`, `ProcessImportJob`, `SendEmailJob`, `SyncHaciendaJob`) y contexto tenant explícito con `makeCurrent()`/`forgetCurrent()` en `try/finally` para los 3 `Hacienda/*Job`; elevar `retry_after` en `config/queue.php:43,71` a **`660`** (`> max($timeout) = 600`) y fijar `'after_commit' => true` (`L44,L73`); separar workers dedicados para colas largas (`reports,imports`) vs. rápidas (`hacienda,webhooks,emails,default`); convertir `DispatchScheduledReportsJob` a fan-out de 1 job por reporte; reescribir `ProcessImportJob` con lectura por stream `fgetcsv()` en chunks de 500 filas e idempotencia; mover `DispatchWebhookListener` a `ShouldQueue` (`after_commit`).
- [ ] **51.2 Separación de Redis Dual y Corrección de `CACHE_STORE` (`PERF-04`, `PERF-06`):** Dividir Redis en `docker-compose.yml` y `docker/redis/` en **2 instancias aisladas**: `redis-cache` (`allkeys-lru`, `requirepass`, red interna) y `redis-queue` (**`noeviction`**, AOF habilitado, `requirepass`, red interna); quitar puertos `0.0.0.0` expuestos (`3306`, `33061`, `6379`) en perfiles de staging/producción; reemplazar `CACHE_DRIVER=redis` por `CACHE_STORE=redis` en `docker-compose.yml:50` y `docker-compose.staging.yml:24`; agregar servicios `queue` y `scheduler` a `docker-compose.staging.yml`.
- [ ] **51.3 Erradicación de Envenenamiento `tenant_0:*`, `Cache::flush()` y Escrituras Muertas (`PERF-04`, `PERF-10`):** En `HasCacheableQueries.php:38-67,140-145`: resolver tenant desde `auth('sanctum')->user()?->empresa_id ?? app(config('multitenancy.current_tenant_container_key'))?->getKey()` y **omitir caché cuando el tenant sea `null`/`0`**; incluir rol/sucursal y whitelist+`ksort()` de parámetros (frenando cache-key bombing); cachear arrays/DTOs en lugar de `JsonResponse`; sustituir los 3 `Cache::flush()` (`PermissionService.php:133`, `ProductoObserver.php:96`, `CleanCacheJob.php:73`) por versionado de claves por tenant (`tenant:{id}:v{ver}:...`) compatible con todos los drivers; corregir `ProductoObserver` (usar `$producto->empresa_id`), `PermisoObserver` (invalidar usuarios del rol), `ReportingService::invalidarCache()` y `DashboardService::invalidarCache()`; retirar la escritura muerta de 40,000 claves `catalog:*` en `CacheWarmupCommand.php:219-238`. Corregir `ReportExportService.php:99-103` incluyendo `empresa_id` + `Str::uuid()` y disco compartido S3/MinIO/volumen común (cerrando fuga cross-tenant de archivos).
- [ ] **51.4 Rate Limiting Post-Auth Atómico, `ETagMiddleware` y Scheduler (`PERF-05`, `PERF-12`, `SEC-17`):** Eliminar `ThrottleRequestsWithRetryAfter` del stack global pre-auth (`bootstrap/app.php:110`), eliminar `ThrottleApiRequests` (código muerto) y la doble capa con `throttleApi()` (`L137`); consolidar en limitadores nombrados de Laravel (`Illuminate\Cache\RateLimiter` con Lua atómico en Redis — eliminando condición de carrera `TTL = -1` y el bug de barra inicial `'/'`), aplicados a las 35 rutas actualmente sin throttle (`OAuth`, `GDPR`, `Compliance`, `Reservas`, `IA`); reemplazar `usleep()` en `app/Services/Hacienda/RateLimiter.php:59-67` por middleware de job `Redis::throttle('hacienda')` + `$this->release()`; reordenar `ETagMiddleware` después de `SecurityHeaders` en `bootstrap/app.php:126-133` y añadir `Vary: Authorization, X-Empresa-Id, Origin`; agregar `->onOneServer()` a todas las tareas de `routes/console.php`; añadir guardia de seguridad en `TenantMigrateAllCommand --parallel` (impedir ejecución paralela sobre BD compartida) y restringir comandos dev (`FixModelTimestamps`, `InstallSecurityFeatures`) a `app()->isLocal()`.

#### Criterios de Aceptación (Definition of Done)
- Todos los 10 jobs despachados desde CLI/scheduler y Sanctum ejecutan sin `CurrentTenantCouldNotBeDeterminedInTenantAwareJob`.
- Test de caché en ruta `auth.apikey` verifica que Tenant A y Tenant B jamás colisionan en `tenant_0:*`.
- Test de concurrencia en `ReportExportService` confirma nombres únicos aislados por `empresa_id` + UUID.
- Respuestas `304 Not Modified` preservan `Strict-Transport-Security`, `Content-Security-Policy` y `X-Frame-Options`.
- 0 llamadas a `Cache::flush()` en todo `app/`.

---

### 🟠 FASE 52 — Cero Rutas Rotas, Contratos OpenAPI/TS 0-Ghost y Estandarización REST (`v5.9.0`)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `18 h` · **Depende de:** FASE 47
- **IDs cerrados:** `API-01`, `API-02`, `API-04`, `FASE 15.5`, `FASE 18`, `FASE 29`, `FASE 43`
- **Reglas impactadas:** Regla 3 (OpenAPI/Swagger Activa)

#### Tareas de Implementación
- [ ] **52.1 Corrección de los 14 Fallos de Enrutamiento en Vivo (`API-01`, `API-02`, `API-03`):**
  - Añadir `->parameters([...])` explícitos a `deducciones-legales` (`deduccionLegal`), `mensajes-hacienda` (`mensajeHacienda`), `codigos-actividad-economica` (`codigoActividadEconomica`), corregir `GET /api/v1/hacienda/{haciendaComprobante}` (`fe.php:127`) y `RolUsuarioController::destroy(int $usuario, int $rol)` (`core.php:93`) — cerrando los **11 implicit route-model bindings rotos** — y normalizar los otros 19 parámetros mal singularizados (`{horarios_rutum}`, `{buses_unidade}`, etc.).
  - Mover `GET /api/entidad-etiquetas/por-entidad` antes de `/{entidadEtiqueta}` (`routes/api/catalogos.php:108-120`) y `PUT /api/configuraciones/actualizar-multiples` antes de `/{configuracion}` (`routes/api/configuracion.php:40-50`) — desbloqueando las **2 rutas 100% sombreadas**.
  - Implementar `CuentaPorCobrarService::porVencer()` y enlazarlo a `GET /api/cuentas-por-cobrar/por-vencer/list` (`routes/api/ventas.php:77`).
  - Quitar `GET` de `Route::match(['get','post'], '/tenant/security/mfa-setup')` (`tenant.php:70`, solo `POST`) y eliminar las 4 escrituras DB dentro de `GET /api/v5/user/profile`.
- [ ] **52.2 Eliminación de 176 Operaciones OpenAPI Fantasma, Colisiones §4.7.9 y Spec Obsoleto `v1.0.0` (`API-02`):**
  - Borrar `public/docs/api-docs.json` (congelado en `v1.0.0`), `public/docs/index.html` y `public/docs/index.php` para que Nginx/Caddy no sombreen la ruta dinámica `/docs` de L5-Swagger.
  - Alinear los `#[OA\*]` de los 20+ controladores que usan slugs singulares (`/api/cuenta-bancaria` → `/api/cuentas-bancarias`, `/api/consecutivo-fe` → `/api/consecutivos-fe`, `/api/planilla-ccss` → `/api/planillas-ccss`, etc.) y sub-rutas desalineadas con las URIs reales de `routes/api/*.php`.
  - Montar formalmente (o archivar según decisión de negocio) los 3 controladores desmontados (`AuditoriaActividadController`, `FeCertificadoDigitalController`, `NotificacionController`) y las 15 acciones sueltas con `#[OA\*]`; corregir los 5 verbos erróneos (`CabyController`, `ConfiguracionController`, `EntradaInventarioController`); resolver las **2 colisiones de plantillas OpenAPI §4.7.9** (`/api/cabys/{codigo}` vs `{id}`, `/api/empresas/{id}` vs `{empresa}`); declarar `security: [['apiKey' => []]]` en `GET /api/v5/api-keys/verify`.
  - Actualizar `scripts/export_ts_contracts.mjs:135-145` para que `SenselabPaginatedResponse<T>` refleje el contrato real de paginación y regenerar `storage/api-docs/api-docs.json` + `docs/api/senselab-api.types.d.ts`.
  - Crear **`tests/Feature/OpenApiRouterParityTest.php`** que falle en CI si `ghost_ops > 0`, `path_collisions > 0` o `undocumented_non_patch_ops > 0`.
- [ ] **52.3 Decisión Formal de Versionado API y Estandarización de Respuestas/Excepciones (`API-04`, `FASE 15.5`, `FASE 18`):**
  - Documentar un ADR formal cerrando el vacío de `FASE 18`: retirar las rutas accidentales `/api/auth/v5/*` (`routes/api/auth.php:53-54`), activar cabeceras RFC 8594 `Deprecation`/`Sunset` vía `SunsetMonitorMiddleware` en los 21 grupos de alias duplicados (definiendo una URL canónica única por recurso) y retirar la promesa no implementada de `/api/v2` y GraphQL.
  - Centralizar en `bootstrap/app.php:139-160` el renderizado JSON uniforme `{ success: false, message, code, errors?, trace_id }` para `ValidationException`, `AuthenticationException`, `AuthorizationException`, `ModelNotFoundException`, `NotFoundHttpException` y `ThrottleRequestsException`; retirar los bloques `catch (\Exception)` en los 36 controladores que convierten 404/403/422 en 500; migrar `HaciendaController` de `Api\V1\ApiController` a `Controller` + `ApiResponse`, eliminando `ApiController.php` y `ApiConstants.php`; unificar el formato de paginación y retirar las 3 excepciones muertas.

#### Criterios de Aceptación (Definition of Done)
- `OpenApiRouterParityTest` pasa con **`0` operaciones fantasma**, **`0` colisiones OpenAPI §4.7.9** y **`0` rutas vivas no-PATCH sin documentar**.
- `php artisan route:cache` verde; tests de las 11 rutas reparadas confirman retorno `404` ante ID inexistente y mutación/revocación real ante ID válido (ej. `DELETE /api/usuarios/{u}/roles/{r}` revoca realmente el rol en BD).
- `GET /docs/api-docs.json` devuelve la versión actual sincronizada (no `v1.0.0`).

---

### 🟠 FASE 53 — Cierre Real Regla 2 (Services), RBAC 100%, Cifrado en Reposo e IA Segura (`v5.9.0`)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `24 h` · **Depende de:** FASES 44, 52
- **IDs cerrados:** `API-03`, `SEC-09`, `SEC-13`, `SEC-15`, `SEC-16`, `SEC-21`, `DOM-15`, `FASE 16`, `FASE 33`
- **Reglas impactadas:** Regla 1, Regla 2, Regla 4

#### Tareas de Implementación
- [ ] **53.1 Refactorización Completa del Módulo IA + Privacidad y Cuotas (`SEC-09`, `DOM-15`):**
  - Crear `15` `FormRequest` dedicados eliminando los últimos **`15` `Validator::make()` inline** en `AnomalyController`, `CabysController`, `ContentController` y `CreditController`.
  - Crear `App\Services\AI\ContentContextService` eliminando los `12` `DB::table()` en `ContentController` y `CabysController`, sustituyendo la tabla inexistente `facturas` por `Venta`/`CuentaPorCobrar` con `BelongsToTenant`, corrigiendo nombres de columnas (`num_identificacion_dgt`, `numero_identificacion`, `categoria_id`, `cabys_id`, `precio_venta`), y eliminando el placeholder de `ContentGeneratorService.php:294` (inyectando IBAN real de `CuentaBancaria`) y el XSS `nl2br($content)` (`L170`).
  - Corregir los 2 crashes SQL restantes: `PredictionService.php:585` (`dv.subtotal` → `dv.subtotal_linea`), `PredictionService.php:670` (`sum('stock_actual')`), `OCRService.php:184` (`num_identificacion` → `numero_identificacion`), y filtros `eliminado = false`/`estado_venta != 'anulada'` + guardia estricta `$empresaId !== null` en `ChatbotService`.
  - Unificar el contrato `AIServiceInterface::chat()` (`content` y `system_prompt` idénticos en `GeminiService` y `OpenAIService`); implementar capa de **redacción/tokenización de PII** + bandera de consentimiento por tenant (`empresas.ai_data_processing_consent`) + endpoint enterprise zero-retention (prohibir Gemini Free Tier en `APP_ENV=production`); implementar cuota mensual de tokens por tenant en Redis + circuit breaker + delimitadores anti-prompt-injection y quitar roles controlables del historial en `ChatbotController.php:106`.
- [ ] **53.2 Extracción de Services para los 24 Controladores de Negocio Tier C1 y Limpieza de Híbridos (`API-03`, `FASE 33`):**
  - Extraer Services dedicados y transaccionales para los controladores críticos sin Service: `TenantSubscriptionService`, `GdprComplianceService`, `CuentaBancariaService` (transacción `es_principal`), `EntidadEtiquetaService` (transacción `sincronizar`), `TipoCuentaService`, `DetalleAsientoService`, `DeclaracionTributariaService`, `ConfiguracionService`, `RetencionImpuestoService`, `AuditoriaActividadService`, `UrlShortenerService`, `DetallePresupuestoService`, `CargoService`, `ZonaGeograficaService`, `PermisoService`, `TipoClienteService`, `TipoComprobanteFeService`, `InventarioProductoService`, `LogAccesoSistemaService`, `CodigoActividadEconomicaService`, `DeduccionLegalService`, `ReporteProgramadoService`.
  - Limpiar escrituras/consultas directas en `ComprobanteElectronicoController`, `CabyController`, `PagoNominaController`, `VentaController:182` y `ComplianceDashboardController:237`; retirar los **61 DTOs código muerto** (o cablear los de negocio prioritarios con estándar claro).
- [ ] **53.3 Cierre RBAC 100%, Anti-SQLi en `sort_by`, Cifrado en Reposo y Hardening Menor (`SEC-13`, `SEC-15`, `SEC-16`, `SEC-21`):**
  - Proteger con `permission:` por verbo HTTP (y `$this->authorize()`) las ~70 rutas administrativas/financieras/IA hoy sin RBAC (`routes/api/ai.php`, `TenantPortalController`, `InventarioController::cancelar*`, `PresupuestoController::activar/finalizar/activos/resumen`, `CuentaPorCobrar/PagarController`, `PagoController::resumenPorFormaPago`, `TipoCuentaController`); dividir los **11 `apiResource`** con lista `OR` en middlewares por verbo HTTP; eliminar notación con punto legacy en `routes/api/`.
  - Añadir whitelist `$sortableFields` estricta en `BaseService::applyOrdering()` (`L234-240`), `CuentaPorCobrarService`, `CuentaPorPagarService`, `ComprobanteElectronicoService` y `CabyController:165`.
  - Aplicar casts nativos `'encrypted'` de Laravel en `Webhook` (`secret`), `CuentaBancaria` (`numero_cuenta`, `iban`), `FeCertificadoDigital` (`password_encrypted`) y `FeOAuthToken` (con migración de cifrado de filas existentes en chunks); corregir orden de cifrado en `ConfiguracionApi` mediante evento `saving`; corregir `StoreFeCertificadoDigitalRequest.php:15` (`hasPermissionTo` → `hasPermission`); retirar traits muertos `EncryptsAttributes` y `HasEncryptedAttributes`.
  - Cerrar `SEC-21`: eliminar orígenes `localhost` en fallback `config/cors.php` cuando `APP_ENV=production`, subir entropía de `TenantApiKeyService` a `random_bytes(32)` (256 bits), endurecer `BasePolicy::ownsResource()` con `array_key_exists` + cast `(int)`, y corregir `eliminado = true` en `UsuarioService.php:100` y `PermisoController.php:234`.

#### Criterios de Aceptación (Definition of Done)
- Escáner automatizado verifica: **`0` `Validator::make()`**, **`0` `DB::table()`**, **`0` `DB::beginTransaction()`** y **`0` escrituras Eloquent directas** en `app/Http/Controllers/`.
- `RbacConsistencyTest` ampliado verifica que el **100%** de rutas financieras, portal e IA rechazan con `403` a un usuario sin el permiso específico.
- Test verifica que `sort_by=password_hash` o `sort_by=id->test` es ignorado/rechazado y que `Webhook.secret`/`CuentaBancaria.iban` se almacenan cifrados en MySQL.

---

### 🟠 FASE 54 — Gobernanza Legal GDPR vs. CNPT (5 Años), `AuditLog` Tenant y Observabilidad Real (`v5.9.0`)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `14 h` · **Depende de:** FASE 51
- **IDs cerrados:** `SEC-07`, `SEC-18`, `SEC-20`, `DOM-16`, `PERF-11`, `DT-8`, `DT-11`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [ ] **54.1 Multi-Tenancy y Legal Hold CNPT (5–10 Años) en GDPR y Retención (`SEC-07`, `SEC-18`, `DOM-16`):**
  - Migración agregando `empresa_id` (FK `RESTRICT`) y `BelongsToTenant` a `audit_logs`, `gdpr_deletion_requests` y `data_retention_policies` (con backfill desde `usuarios.empresa_id`).
  - Implementar `App\Support\Compliance\StatutoryRetentionRegistry` bloqueando `hard_delete` y exigiendo `retention_days >= 1826` (5 años; configurable a `3653` bajo auditoría) sobre todas las tablas fiscales/contables/auditoría; dividir automáticamente solicitudes GDPR `all`/`invoices` en borrado/anonimización inmediata de PII no estatutaria + aviso formal GDPR Art. 17(3)(b) de retención legal sobre documentos fiscales.
  - Reescribir `DataRetentionPolicy` con lista blanca estática de tablas/columnas y validación de `ALLOWED_OPERATORS` en `executeHardDelete`/`executeSoftDelete`/`executeAnonymize` (cerrando SQLi); reemplazar `MD5(id)` por seudónimos CSPRNG (`bin2hex(random_bytes(8))`); implementar `ExecuteApprovedGdprRequestsJob` programado y `executeArchive()` real hacia disco cifrado S3/private; impedir a `CleanCacheJob::cleanOldLogs()` borrar `auditoria_actividad` a los 90 días (respetar 5 años y usar chunks de 1,000 filas).
  - Unificar los 8 slugs ingleses de `routes/api/compliance.php` y `HealthCheckController` con `PermisosSeeder`; cambiar `hasRole('admin')` en `GdprController` a Policies + `empresa_id`; usar `hash_equals()` y máximo 5 intentos OTP en `verifyIdentity()`.
- [ ] **54.2 Observabilidad, Métricas, Health Checks y Logging Post-Auth (`SEC-20`, `PERF-11`, `DT-8`, `DT-11`):**
  - Corregir `HealthCheckController.php:146` (`auth('sanctum')->user()`), ejecutar `SELECT 1` real en `readiness()`, fallar `503` si Redis es crítico y eliminar fuga de `database.host`/`redis_host` (`L179,185`).
  - Quitar `throttle:reports` de `/api/metrics` (`routes/api/observabilidad.php:47-49`), conectar `MetricsController` a Redis DB 1 (`cache`) y a las métricas reales de colas (`QueueObservabilityService`); reescribir `RequestMetricsMiddleware` usando `$request->route()?->uri() ?? 'unmatched'` con contadores atómicos Redis (erradicando explosión de cardinalidad y el lector muerto).
  - Consolidar `TracingMiddleware` y `LogRequest` en un único middleware con un solo `X-Trace-ID` (UUID/W3C), registrando `user_id`/`empresa_id` en fase `terminate()` post-`auth:sanctum` (`DT-11`), emitiendo a `php://stderr` (JSON), redactando query params sensibles (`token`, `code`, `api_key`, `password`, `email`) y haciendo `Log::flushSharedContext()`.
  - Corregir `AuditObserver`: usar `auth('sanctum')->user()`, `$user->nombre`, `$model->empresa_id`, `Str::uuid()` (eliminar `md5(time())`), ampliar `$sensitiveFields` y cachear `DataRetentionPolicy`.
  - Corregir `SentryService.php:69` (`\Sentry\Severity::fromError(...)`), añadir clave `'enabled'` en `config/sentry.php`, y decidir explícitamente en `config/tracing.php` entre instalar `open-telemetry/sdk` real o documentar trazado W3C ligero sin claves fantasma (`DT-8`).

#### Criterios de Aceptación (Definition of Done)
- Tests confirman: (a) crear política `hard_delete` o `retention_days < 1826` sobre `comprobantes_electronicos_fe`/`ventas`/`asientos_contables` lanza `DomainException`, (b) operadores/tablas fuera de whitelist son rechazados, (c) Tenant A no puede ver ni aprobar `AuditLog`/`GdprDeletionRequest` de Tenant B.
- `GET /api/health/details` autenticado con Sanctum retorna `200`; `GET /api/metrics` soporta scraping cada 15 s sin `429` y expone latencias/colas reales.
- Logs de `security`/`audit` incluyen `empresa_id` y `user_id` reales y **0** query strings con `token=`/`code=`.

---

## 7. Bloque 4 — Release `v5.10.0`: QA Honesto, CI MySQL/PG y Dominio Regulatorio CR (`FASES 55–56`)

> **Meta del Release (`v5.10.0` · Semanas 5–6 · ~56 horas):** Desmantelar el "Teatro de Calidad" restaurando PHPStan Level 8 real y CI sobre MySQL 8.0/PostgreSQL, cubrir los módulos críticos hoy sin pruebas y entregar el motor regulatorio completo de Planilla/CCSS, Transporte y APIs Públicas de Costa Rica.

---

### 🟠 FASE 55 — PHPStan Nivel 8 Honesto, CI MySQL 8/PG y Cobertura Crítica Sin Tautologías (`v5.10.0`)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `32 h` · **Depende de:** FASES 46–54
- **IDs cerrados:** `QA-01`, `QA-02`, `QA-03`, `QA-04`, `QA-05`, `FASE 19.2`, `FASE 14`, `FASE 30`

#### Tareas de Implementación
- [ ] **55.1 Restauración Real de PHPStan Level 8 (`QA-01`):** Eliminar de `phpstan.neon:68-114` y `phpstan-no-baseline.neon:67-113` las 6 familias de supresiones comodín (`Call to an undefined method .*`, `Access to an undefined property .*`, `Parameter .* expects`, `.* on .*|null`, `.* on (int|string|...|mixed)`, `is always (true|false)`); activar `reportUnmatchedIgnoredErrors: true`; corregir los errores reales expuestos y generar un `phpstan-baseline.neon` transparente con límite decreciente en CI.
- [ ] **55.2 Matriz CI Real en MySQL 8.0 y PostgreSQL 16 (`QA-05`):** Corregir `phpunit.xml:37` (remover `force="true"` si bloquea override o crear `phpunit.mysql.xml` / `phpunit.pgsql.xml`) y actualizar `.github/workflows/tests.yml` y `ci-cd.yml` para ejecutar la suite completa contra **MySQL 8.0** (y migraciones + suite core contra **PostgreSQL 16**); corregir el bug vivo `ONLY_FULL_GROUP_BY` en `AuditoriaActividadController.php:217-231` usando `(clone $query)`.
- [ ] **55.3 Reparación de SonarQube, Infection, Formateador y `Makefile` (`QA-02`):** Eliminar el `sed` roto en `code-analysis.yml:39` y `sonar.test.exclusions=tests/**` en `sonar-project.properties:20` (actualizar `sonar.projectVersion`); elegir un único formateador (`laravel/pint` **o** `php-cs-fixer`, eliminando el otro); retirar `phpcpd` abandonado; ampliar `infection.json5` a `Services/AI`, `Policies`, `Multitenancy` y `Jobs` con `--min-msi=60` en PRs; añadir los targets faltantes `phpstan` y `cs-check` al `Makefile`.
- [ ] **55.4 Cobertura de Puntos Ciegos y Eliminación de Tautologías (`QA-03`, `QA-04`, `FASE 19.2`):**
  - Reemplazar las aserciones permisivas en `FinancialModuleTest.php:79-206`, `MetricsControllerTest.php:41-69` y `MultiTenantIsolationTest.php:131-137,242-261`; ampliar **`MultiTenantIsolationTest`** mediante `@dataProvider` / `#[DataProvider]` para verificar aislamiento CRUD real en los **57/57 modelos `BelongsToTenant`**.
  - Crear suites Unit + Feature completas para: módulo IA (los 9 servicios + `Prediction`, `Anomaly`, `Content`, `Credit`, `Cabys`, `OCR::scan`, `Chatbot::chat`), Transporte Self-Service (`TransportSeatHoldingService`, `TransportSelfServiceTicketService`, `ReservaService` y sus controladores), `POST /api/v5/billing/stripe-webhook` + `savePaymentMethod`, `AuditoriaActividadController::estadisticas()` y los servicios financieros core (`Venta`, `AsientoContable`, `TaxReporting`, `ConciliacionBancaria`, `PlanillaCcss`, `ComprobanteElectronico`).
  - Migrar `tests/TestCase.php:213-590` para delegar en `PermisosSeeder` (eliminando lista manual desincronizada y `rand(1000,9999)` flaky); resolver las `1,779` deprecaciones PHPUnit 11; corregir las ~7 factories desalineadas; implementar `/pact/provider-states` en entorno `testing` (o retirar formalmente Pact Provider si no se usa broker) y alinear `tests/Load/k6-config.js` con el seeder real.

#### Criterios de Aceptación (Definition of Done)
- CI verde ejecutando PHPUnit real contra **MySQL 8.0** con `0` errores, `0` fallos y `0` deprecaciones PHPUnit 11.
- `phpstan.neon` contiene **0** comodines de Nivel 0–8 y `reportUnmatchedIgnoredErrors: true`.
- `MultiTenantIsolationTest` ejecuta y certifica **57/57 modelos `BelongsToTenant`**; `0` ocurrencias de `assertContains($status, [200, 201, 422])` en `tests/`.

---

### 🟠 FASE 56 — Motor Regulatorio Planilla/CCSS CR, Transporte Blindado y APIs Públicas CR (`v5.10.0`)

- **Prioridad:** ALTA (P1) · **Esfuerzo:** `24 h` · **Depende de:** FASES 48, 50
- **IDs cerrados:** `DOM-12`, `DOM-13`, `DOM-14`, `FASE 26.1`
- **Reglas impactadas:** Regla 1 (Multi-Tenancy), Regla 4 (Zero Placeholders)

#### Tareas de Implementación
- [ ] **56.1 Motor Regulatorio de Planilla, CCSS, Impuesto al Salario y SICERE (`DOM-12`, `FASE 26.1` real):**
  - Crear tabla paramétrica versionada por vigencia `parametros_planilla(vigente_desde, tipo, clave, porcentaje, monto_desde, monto_hasta)` sembrada con las tasas oficiales vigentes CCSS obrero/patronal, INS Riesgos del Trabajo y tramos progresivos del Impuesto al Salario (Art. 33 LISR + créditos fiscales familiares) — nunca constantes quemadas en código.
  - Implementar `App\Services\Payroll\CostaRicaPayrollCalculatorService` 100% en `bcmath`: cálculo automático de cargas obreras y patronales, impuesto al salario por tramos, horas extra (`1.5x`/`2x` Art. 139/148 Código de Trabajo), provisión de Aguinaldo (`1/12`, Ley 2412, exento de CCSS/Renta), Vacaciones (Art. 153) y Cesantía/Preaviso; implementar exportador real de archivo plano **SICERE** en `PlanillaCcssService`.
  - Cablear `PeriodoNominaService::procesar()` (`L167-195`, eliminando el stub) bajo `DB::transaction()` + `lockForUpdate()` para generar atómicamente `NominaEmpleado`, `PagoNomina`, `PlanillaCcss` y el `AsientoContable` de planilla; bloquear edición/borrado en períodos `'Cerrado'`/`'Procesado'` y planillas `'enviada'`/`'pagada'`; agregar `empresa_id` + `BelongsToTenant` a `NominaEmpleado`; ampliar `DeduccionLegal.porcentaje_base` a `decimal(5,3)`.
- [ ] **56.2 Blindaje Completo de Concurrencia y Estados en Transporte (`DOM-13`):**
  - Actualizar todas las consultas de asientos ocupados (`TransportSeatHoldingService.php:40,214`, `TransportSelfServiceTicketService.php:127,347`, `HorarioRutaService.php:161`) para excluir `estado NOT IN ('Cancelado', 'Cambiado', 'Reembolsado')`; bloquear con `lockForUpdate()` el boleto origen y ambos `HorarioRuta` en `changeTrip()`, validando existencia del asiento en el bus destino y ajustando `asientos_disponibles` atómicamente; sustituir el array ficticio `'NC-TIG-...'` (`L147-207`) por una Nota de Crédito real (tipo `03`) cuando `$diferencia < 0`.
  - En `TiqueteDetalleService.php:16-57`: adquirir `lockForUpdate()`, respetar `AsientoBloqueoTemporal` vigentes de otros usuarios, validar `asientos_disponibles > 0`, asignar `empresa_id` y hacer `cancelar()` idempotente (bloqueando cancelación de boletos `'Usado'` y sin inflar capacidad).
- [ ] **56.3 Resiliencia y Precisión en APIs Públicas de Costa Rica (`DOM-14`):**
  - En `BccrIndicadoresService.php:106-154`: cambiar envío de `Token`/`CorreoElectronico` de GET query string a `asForm()->post()`, limitar rango de fechas (máx. 365 días) y validar regex numérico de `$codigo`.
  - En `AresepTransportService.php:190,392`: corregir `parseFloat()` para manejar formato decimal con coma (`"450,00"` → `450.00`, eliminando error 100×) y exigir emparejamiento exacto por `codigo_ruta` ARESEP en `auditarTarifaRuta()`.
  - En `CostaRicaPublicApiService.php:74-648`: sobrescribir caché solo tras HTTP `200` (eliminar `Cache::forget()` previo al fetch), cambiar `consultarExoneracion()` a **fail-closed (`vigente = false`)** si falta `fechaVencimiento`; agregar `UNIQUE(moneda_origen, moneda_destino, fecha)` + `upsert()` en `tipos_cambio_historial`; implementar circuit breaker Redis compartido + `connectTimeout(3)`.

#### Criterios de Aceptación (Definition of Done)
- Suite paramétrica `CostaRicaPayrollCalculatorTest` valida cálculos exactos al céntimo en `bcmath` (CCSS, Renta progresiva, Aguinaldo, horas extra) y genera archivo SICERE + `AsientoContable` balanceado desde `PeriodoNominaService::procesar()`.
- Tests de Transporte verifican reventa tras `'Cambiado'`, no-clonación concurrente en `changeTrip()` y respeto a `AsientoBloqueoTemporal`.
- `AresepTransportService::parseFloat("450,00") === '450.00'`; `BccrIndicadoresService` usa `POST` sin credenciales en URL.

---

## 8. Bloque 5 — Release `v6.0.0`: FrankenPHP/Octane, Kubernetes, Repo y Certificación GA (`FASE 57`)

> **Meta del Release (`v6.0.0 Enterprise Production Certified` · Semana 7 · ~34 horas):** Alcanzar rendimiento horizontal certificado sin fugas de estado, manifiestos Kubernetes listos para cluster real, cero N+1 en Resources, repositorio Git limpio sin `vendor/` ni conflictos legales y certificación completa del Checklist Go/No-Go.

---

### 🟡 FASE 57 — Runtime FrankenPHP/Octane Real, Kubernetes Hardened, 0 N+1, Git Limpio y Certificación GA (`v6.0.0`)

- **Prioridad:** MEDIA-ALTA (P2) · **Esfuerzo:** `34 h` · **Depende de:** FASES 51–56
- **IDs cerrados:** `PERF-01`, `PERF-07`, `PERF-08`, `PERF-09`, `OPS-03`, `OPS-04`, `DOC-01`, `FASE 22`, `FASE 25.11`, `FASE 43`

#### Tareas de Implementación
- [ ] **57.1 Runtime FrankenPHP + `laravel/octane` (o Modo Clásico Certificado) y Migración Host (`PERF-01`, `FASE 25.11`):**
  - Instalar `laravel/octane` y publicar `config/octane.php` con listeners `RequestTerminated` (`ForgetCurrentTenantAction`, `FlushAuthenticationState`, `Log::flushSharedContext()`, Sentry Hub scope pop) y eliminar `Monolog\Processor\UidProcessor` de `config/logging.php:161,181`; activar `octane:frankenphp` en `Dockerfile.frankenphp` como usuario no-root (`laravel`) con prueba de estrés multi-tenant (1,000 requests concurrentes alternando Tenant A/B certificando 0 cross-tenant bleed).
  - Completar `FASE 25.11` migrando el runtime local/productivo de `artisan serve` a Docker/FrankenPHP + Caddy (`Caddyfile.tunnel`/`Caddyfile.production` sin referencias a Reverb/Horizon inexistentes).
- [ ] **57.2 Endurecimiento Integral de Kubernetes (`OPS-03`):**
  - Implementar comando real `php artisan queue:health` (o probe nativa verificando PID/heartbeat Redis) en `kubernetes/base/jobs.yaml:88`; añadir colas `webhooks,default` (`L67`), montar PVC `senselab-core-storage-pvc` en el worker y subir `terminationGracePeriodSeconds: 660`.
  - Corregir ruptura DNS de `namePrefix` en `kubernetes/overlays/{development,production}/kustomization.yaml` usando `configMapGenerator` / referencias parametrizadas; alinear `configmap.yaml` a `CACHE_STORE=redis` y a las variables exactas de `config/hacienda.php`; migrar `base/secret.yaml` a ExternalSecrets / SealedSecrets (sacándolo de Git).
  - Reemplazar sidecar Nginx + PHP-FPM (`base/deployment.yaml`) por imagen `Dockerfile.frankenphp` fijada por digest SHA (resolviendo `/public` 404 y EOL `nginx:1.25`); usar `volumeClaimTemplates` en StatefulSets, almacenamiento compatible `ReadWriteOnce` (con S3/MinIO para archivos compartidos), `spec.ingressClassName: nginx` + bloqueo de `/api/metrics*`/`/api/internal/*`, `securityContext` (`runAsNonRoot`, `allowPrivilegeEscalation: false`, `capabilities.drop: [ALL]`), `PodDisruptionBudget`, `NetworkPolicy`, `ServiceAccount` sin automount y CronJob de backup cifrado de MySQL a S3.
- [ ] **57.3 Eliminación de 10 Trampas N+1, Queries Acotados y Decisión Formal `FASE 22` (`PERF-07`, `PERF-08`, `PERF-09`, `FASE 22`):**
  - Envolver con `whenLoaded()` / `relationLoaded()` las relaciones anidadas en los **10 API Resources verificados** (`NotificacionResource`, `HorarioRutaResource`, `TipoCuentaResource`, `TiqueteDetalleResource`, `SalidaInventarioResource`, `EntradaInventarioResource`, `DetalleSalidaInventarioResource`, `DetalleEntradaInventarioResource`, `PagoNominaResource`, `DetallePresupuestoResource`) y validar con `Model::preventLazyLoading()` activo en toda la suite Feature.
  - Reescribir agregaciones en SQL (`GROUP BY`/`SUM`/`AVG`/`STDDEV`) o `chunkById()` en `TaxReportingService::resumenAnualTributario()`, `AnomalyDetectionService`, `ChatbotService`, `ComplianceDashboardService`, `ReportingService` y `NominaEmpleadoService`; completar migración de los `487` casts `(float)` en servicios financieros a `bcmath`.
  - Cerrar formalmente `FASE 22`: (a) retirar el trait muerto `UseReadReplica` y usar la configuración nativa `mysql.read`/`mysql.write` + `'sticky' => true` de Laravel (`DB_READ_HOSTS` documentado); (b) instalar realmente `laravel/horizon` **o** eliminar `config/horizon.php` y mantener `QueueObservabilityController` como panel oficial; (c) documentar decisión de arquitectura sobre Partitioning y GraphQL (descartado formalmente o programado para `v6.1+` — nunca marcado como completado sin código).
- [ ] **57.4 Saneamiento Git, Resolución Legal de Licencia y Sincronización Documental Total (`OPS-04`, `DOC-01`, `FASE 43`):**
  - Descomentar `/vendor` en `.gitignore:44` y des-rastrear los **`15,368` archivos de `vendor/` (`242 MB`)** (`git rm -r --cached vendor/`); mover los **7 PDFs de raíz (`8.3 MB`)** fuera de Git (o a Git LFS / bucket de documentación); retirar `.env.testing` y `.env.docker` del índice.
  - Agregar las **186–190 variables faltantes** a `.env.example` (sin contraseñas ni cédulas/certificados personales); resolver la incompatibilidad legal de licencia entre `composer.json` (`AGPL-3.0-or-later`) y `package.json` (`MIT`); unificar el dominio productivo único (`api.scisenselab.com`) en todos los configs/workflows/manifiestos.
  - Actualizar `README.md`, `ESTADO_ACTUAL_PROYECTO.md`, `SECURITY.md`, `docs/KNOWN_WARNINGS.md`, `docs/INDICE_AUDITORIAS.md` y `docs/README.md` con las métricas verificadas post-remediación (`v6.0.0`), retirando las 5 referencias a archivos inexistentes (`release_checklist.md`, `docs/ARQUITECTURA.md`, `EmpresaScope.php`, `EmpresaMiddleware.php`, `app/CQRS/`) y todos los paquetes fantasma.
  - Ejecutar el **Checklist Go/No-Go completo** del [Apéndice C de la Auditoría Maestra](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md#apéndice-c--checklist-gono-go-para-certificación-productiva-en-costa-rica) y emitir acta de certificación `v6.0.0`.

#### Criterios de Aceptación (Definition of Done)
- `kubectl kustomize kubernetes/overlays/production | kubectl apply --dry-run=client -f -` sin errores ni warnings obsoletos.
- `git ls-files vendor/ | wc -l` = **`0`**; tamaño de trabajo limpio sin PDFs binarios en raíz.
- Test de carga k6 multi-tenant contra FrankenPHP/Octane: 0 errores 5xx, 0 fugas de tenant y 0 excepciones `LazyLoadingViolationException`.
- **100%** del Checklist Go/No-Go marcado y verificado con evidencia de comandos.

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

*Roadmap Maestro generado el 11 de diciembre de 2026 con trazabilidad 100% contra [docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md). Roadmap histórico v1–v5 preservado en [docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md](docs/archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md).*
