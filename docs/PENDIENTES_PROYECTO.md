# PENDIENTES DEL PROYECTO — Senselab Core API

**Última actualización:** 01 de enero de 2027  
**Versión actual:** `v6.7.0` (**27/30 Fases + `FASE 70.0` Completadas + Tooling/Gates FASE 65 ✅** · `0 CVEs` · Gemini Enterprise AI v2 (`systemInstruction`, `responseSchema`, Function Calling, `text-embedding-004`) · FinOps durable `ai_usage_logs` + cuota atómica (`B-08` ✅) + caché SHA-256 · Colas `ai` (`ai_batch_jobs`) + `CreditScoring` `5N→4` + Auto-Conciliación Bancos/FE · **`115/115` OpenAPI Schemas (`100%`, `496` endpoints)** · PHPStan L8 Puro `0` baseline · `0` servicios `> 750 LOC`)  
**Referencia:** [ROADMAP.md](../ROADMAP.md) | [Certificación v6.0.0 GA](CERTIFICACION_V6_GA_GO_NOGO.md) | [ADR-003](architecture/ADR-003-runtime-queues-scalability-v6.md) | [Runbook Cutover/D6](guides/RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md)

---

## 📊 Resumen Ejecutivo (`v6.5.0` — 01 ene 2027)

| Categoría | Estado Actual | Referencia |
|---|---|---|
| **Supply Chain / Dependabot CVEs** | ✅ **0 activos** (`composer audit --locked` = `0`, `pnpm audit` = `0`) | [SECURITY.md](../SECURITY.md) |
| **Secret Scanning `#3` (`vendor/stripe-php`)** | ✅ **Resuelto en código** (`0` archivos `vendor/` en `main`, `.github/secret_scanning.yml` + guard en tests; cerrar alerta pública de prueba en GitHub UI) | [RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md](guides/RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md) |
| **Parte I (`FASES 44–57`, `v5.7.0 → v6.0.0 GA`)** | 🏆 **14/14 Fases Maestras COMPLETADAS** (`9.6/10`) | [ROADMAP.md](../ROADMAP.md) |
| **Parte II — FASES `58–64` (`v6.1.0 → v6.3.0`)** | ✅ **7/7 Fases Técnicas COMPLETADAS** (`9.9/10` · `0` baseline PHPStan L8 · `0` God Services · OpenTelemetry OTLP/HTTP · Cold Archive S3 CNPT) | [ROADMAP.md](../ROADMAP.md) |
| **Parte III — Bloques 9–12 (`FASES 66–71`, `v6.4.0–v6.7.0`)** | ✅ **6/6 Fases + `70.0` COMPLETADAS** (`9.995/10` · `MensajeReceptor` v4.4 · Nómina CR · `Idempotency-Key`/Outbox/Webhooks v2 · Scoped B2B API Keys · `security:reencrypt-data` · Audit Hash-Chain CNPT · Step-Up/Passkeys · Gemini v2 + FinOps `B-08` + Auto-Conciliación IA · `115/115` OpenAPI Schemas) | [ROADMAP.md](../ROADMAP.md) |
| **Auditoría `v6.5.0` — `FASE 70.0` MySQL 8.0 / Caché / Scanner (`B-13`–`B-22`)** | ✅ **`9/10` cerrados (`B-13`–`B-21`)** (`0` errores de sintaxis en `1,749` PHP + Blade + YAML + JSON + XML/XSD + JS + Bash; escáner 7 capas `make audit-full` + `.semgrep/senselab-rules.yml`); solo resta `B-22` (`float` JSON → `FASE 73`) | [ROADMAP.md §18.3](../ROADMAP.md#183-auditoría-multi-lenguaje-de-sintaxis-y-defectos-reales-mysql-80--caché-v650--01-ene-2027) |
| **Parte III — Bloque 13 (`FASES 72–73`, `v6.8.0 → v7.0.0`)** | 📐 **Planificadas** (`FASE 72` FULLTEXT/Streaming Exports/PHPMD `0`/Portability y `FASE 73` Sunset `v7.0.0` + `B-22`) | [ROADMAP.md](../ROADMAP.md) |
| **Hitos Operativos / Calendario (`FASE 65`)** | 🗓️ **Tooling y Runbook ✅** (`ops:verify-cutover-readiness`, `api:sunset-readiness`); restan acciones en ventana de producción (`65.1` merge/tags, `65.2` cutover live + rotación D6 y `65.3` apagado físico de alias el `2027-03-14`) | [RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md](guides/RUNBOOK_OCTANE_CUTOVER_AND_D6_ROTATION.md) |
| **Fases Históricas 1–43** | 📦 Verificadas y archivadas (brechas reabsorbidas y cerradas en Fases 44–57) | [archive/ROADMAP\_LEGACY\_V1\_V5\_2026-12-09.md](archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md) |

> **Estado general:** **Parte I (`44–57`), Parte II (`58–64` + tooling `65`) y Parte III Bloques 9–12 (`66–71` + `70.0`, `v6.4.0–v6.7.0`)** están implementados y certificados en SQLite y MySQL 8.0 real (`21/22` defectos `B-01`–`B-21` cerrados); el siguiente paso es **Bloque 13 (`v6.8.0` — `FASE 72`: Full-Text Search, Streaming Exports S3, PHPMD `529 → 0` y SaaS Onboarding / GDPR Art. 20 Portability)**.

## 🧭 Estado de Releases del Roadmap Maestro (`FASES 44–73`)

| Release | Fases | Objetivo Principal | Estado |
|---|---|---|---|
| **`v5.7.0`** | **Fases 44–46** | Seguridad P0 (Apple JWT/JWKS, SSO/RBAC `391` permisos, `BelongsToTenant` `57 → 63`, SSRF `SafeHttpClient`, `.dockerignore`, secretos y deploy seguro) | ✅ Completada |
| **`v5.8.0`** | **Fases 47–50** | Hacienda v4.4 real (`proc_open` `pass:fd`, 9 XSD, clave 50 dígitos, `HaciendaWorkflowService`), BD CRC `DECIMAL(18,2)` + `RESTRICT`, integridad contable (`SecuenciaContable`), CxC/CxP, D-104/D-151, bancos (`ExtractoBancarioLinea`) e inventario | ✅ Completada |
| **`v5.9.0`** | **Fases 51–54** | Colas tenant-aware + Redis Dual (`senselab_redis` / `senselab_redis_queue`), OpenAPI 0-Ghost (`455` paths / `680` ops), Regla 2 completa (`136` servicios, `17` DTOs activos), IA segura (`AiPiiRedactor`, `AiQuotaGuardService`) y GDPR/CNPT (`StatutoryRetentionRegistry`) | ✅ Completada |
| **`v5.10.0`** | **Fases 55–56** | PHPStan L8 Honesto (`0` comodines), Laravel Pint, CI MySQL 8.0 / PostgreSQL 16, Planilla CCSS/Renta/SICERE CR (`ParametroPlanilla`, `CostaRicaPayrollCalculatorService`) y Transporte ARESEP / APIs CR (`ExternalApiCircuitBreaker`) | ✅ Completada |
| **`v6.0.0 GA`** | **Fase 57** | FrankenPHP `v1.14` + `laravel/octane v2.28` no-root (`ResetSenselabRequestState`), `queue:health` + Kubernetes validado (Kustomize v5.4.3), `0/81` Resources N+1, `PERF-09` SQL/`chunkById`, cierre FASE 22 (`ADR-003`), `vendor/` des-rastreado (`0`), `.env.example` `312/312`, y certificación Go/No-Go (`9.6/10`) | ✅ Completada |
| **`v6.1.0`** | **Fases 58–60** | Erradicación total `phpstan-baseline.neon` (`3,034 → 0`, PHPStan Nivel 8 Puro), `100%` `declare(strict_types=1)`, Pint PSR-12 global (`0` issues), `BcMath` helper, Mutation Testing `86.73% MSI`, `0 CVEs` y licencia `Apache-2.0` (`9.75/10`) | ✅ Completada |
| **`v6.2.0`** | **Fases 61–63** | Descomposición de los 10 God Services (`0` > 750 LOC) + `DataRetentionPolicy` (`198 LOC`), unificación `Api/V1` → `API`, `ApiResponse` progresivo, telemetría Pre-Sunset `ADR-002`, retiro reversible de `hacienda_comprobantes`, Pact Provider CI (`ext-ffi`), k6 smoke staging, limpieza skipped y `0 CVEs` (`9.85/10`) | ✅ Completada |
| **`v6.3.0`** | **Fases 64–65** | OpenTelemetry OTLP/HTTP real (`traceparent` W3C, Octane safe), Archivado Frío Cifrado S3 (`ColdArchiveService` + CNPT 5 años + k6 Read/Write Split), `.github/secret_scanning.yml`, verificadores `ops:verify-cutover-readiness` & `api:sunset-readiness` y runbook de cutover/D6 (`9.9/10`; cutover live y Sunset `2027-03-14` en ventana operativa) | ✅ Técnica / 🗓️ Operativa |
| **`v6.4.0`** | **Fases 66–67** | Rescate forense contable/PDF S3/Octane/`SchemaColumnCache`/Regla 4/Chatbot, reconciliación `comprobantes_recibidos_electronicos` + `MensajeReceptor` v4.4 (`05/06/07` XSD+XAdES), `hacienda:replay-contingency`, `cr:sync-cabys`, Cierre Anual, Revaluación NIC 21, endpoints Nómina CR (`Aguinaldo`, `Vacaciones`, `Liquidación`, Colilla PDF, `D-152`) y créditos Art. 34 LISR / INS / provisiones (`9.95/10`) | ✅ Completada |
| **`v6.5.0`** | **Fases 68–69 + `70.0`** | `Idempotency-Key` financiero + `idempotency:prune`, Transactional Outbox (`outbox_events` + `outbox:relay` + DLQ), Webhooks v2 Anti-Replay (`t=<ts>,v1=HMAC`) + `13` eventos + Circuit Breaker (`>= 10` fallos), API Keys B2B con `scopes`/IP/CIDR/`expires_at`/rotación dual + Gateway `/api/v5/b2b/*`, **`112/112` OpenAPI Schemas (`100%`)**, Cursor Pagination en 5 ledgers, **Hotfix MySQL 8.0 / Cache-Flooding (`B-13`–`B-20`)** y **Escáner unificado `make audit-full` + Semgrep (`B-21`)** (`9.98/10`) | ✅ Completada |
| **`v6.6.0`** | **Fase 70** | Crypto-Agility (`security:reencrypt-data` sobre 6 modelos con `--dry-run`/`--verify`/`AES-256-GCM`), Audit Hash-Chain CNPT (`tenant_seq`/`previous_hash`/`entry_hash` HMAC-SHA256 + `audit:verify-integrity` + `GET /api/compliance/audit-integrity` + notificaciones reales), Step-Up MFA (`step_up.mfa`), WebAuthn/Passkeys FIDO2 en PHP/OpenSSL puro (`113/113` OpenAPI Schemas) y sesiones multi-dispositivo FIFO (`/api/sessions`) (`9.99/10`) | ✅ Completada |
| **`v6.7.0`** | **Fase 71** | Gemini Native v2 (`systemInstruction`, `responseSchema`, Function Calling en 9 herramientas ERP, `text-embedding-004`), AI FinOps durable (`ai_usage_logs` + cuota atómica `B-08` ✅ + caché SHA-256), colas `ai` (`ai_batch_jobs` + polling/webhook SSRF-safe), `CreditScoring` `5N→4` queries, detección nocturna `ai:detect-anomalies`, auto-conciliación IA bancos/FE y `115/115` OpenAPI Schemas (`9.995/10`) | ✅ Completada |
| **`v6.8.0 → v7.0.0`** | **Fases 72–73** | FULLTEXT Search, Streaming Exports S3, PHPMD `529 → 0`, Onboarding/GDPR Art. 20 Portability y Sunset `v7.0.0` (`B-22`) | 📐 Planificada |

---

## ✅ HISTORIAL RESUELTO — Deuda Histórica (2025 – Abr 2026)

## ✅ RESUELTO — Hacienda Firma Digital (17 abr 2026)

> **Referencia completa:** [docs/hacienda/AUDITORIA_FIRMA_DIGITAL_2026-04-17.md](hacienda/AUDITORIA_FIRMA_DIGITAL_2026-04-17.md)

### ~~H-1. Certificado .p12 incompatible con OpenSSL 3.x~~ ✅
- **Estado:** Resuelto (17 abr 2026)
- **Solución:** `FirmaDigitalService::convertirP12Legacy()` auto-convierte certificados RC2-40-CBC a formato moderno usando `openssl` CLI con flag `-legacy` y `escapeshellarg()` estricto.
- **Archivos:** `app/Services/Hacienda/Xml/FirmaDigitalService.php`

### ~~H-2. HaciendaIntegrationService es código muerto~~ ✅
- **Estado:** Resuelto (17 abr 2026)
- **Solución:** Archivo eliminado completamente (~510 líneas). Flujo delegado a servicios dedicados: `HaciendaApiClient`, `FirmaDigitalService`, `XmlComprobanteBuilder`, `OAuthTokenManager`. `HaciendaController` reescrito con DI.
- **Archivos:** ~~`app/Services/Hacienda/HaciendaIntegrationService.php`~~ (eliminado)

### ~~FASE 19.6 — Validación E2E Hacienda Sandbox~~ ✅
- **Estado:** Completado. Test suite E2E contra sandbox real implementado.
- **Tests:** `HaciendaSandboxE2ETest.php` con 8 tests (OAuth, XML v4.4, firma XAdES-EPES, envío, consulta estado).
- **Hacienda v4.4:** 38/38 brechas resueltas (100%). Fase A, B y C completadas.

---

## ✅ RESUELTO — Deuda Técnica Hacienda (17 abr 2026)

| ID | Descripción | Solución | Estado |
|----|-------------|---------|--------|
| ~~H-3~~ | Password de certificado en base64 (sin encriptar) | `Crypt::decryptString()` con fallback base64 + auto-migración | ✅ Resuelto |
| ~~H-4~~ | Tipo `OpenSSLAsymmetricKey` pero valor real es string PEM | Tipo cambiado a `?string` | ✅ Resuelto |
| ~~H-6~~ | OAuthTokenManager usa Guzzle directo | Refactorizado a `Http::` facade de Laravel | ✅ Resuelto |
| ~~H-7~~ | HaciendaApiClient sin DI | Constructor con DI opcional: `?OAuthTokenManager`, `?RateLimiter` | ✅ Resuelto |
| ~~H-8~~ | RateLimiter get+put no atómico | `Cache::increment()` atómico | ✅ Resuelto |
| ~~H-9~~ | Token TTL default 3600s | Corregido a 300s en `config/hacienda.php` | ✅ Resuelto |
| ~~H-10~~ | UUID sin guiones (no RFC 4122) | Documentado como intencional (XAdES-EPES SignatureId) | ✅ Aceptado |

---

## 🟡 DEUDA TÉCNICA — General (No Bloqueante)

| ID | Descripción | Ubicación | Severidad |
|----|-------------|-----------|-----------|
| ~~DT-1~~ | ~~4 modelos con timestamps `created_at/updated_at`~~ | ~~Migración + constantes CREATED_AT/UPDATED_AT añadidas~~ | ✅ Resuelto (v5.0.2) |
| ~~DT-2~~ | ~~3 observers declarados pero vacíos~~ | ~~Eliminados en FASE 19.7~~ | ✅ Resuelto |
| ~~DT-3~~ | ~~Dualidad naming ConsecutivoFE / ConsecutivoFe~~ | ~~Ya resuelto en código~~ | ✅ Resuelto (v5.0.2) |
| ~~DT-CTRL~~ | ~~4 controllers bypasean service layer~~ | ~~RolPermiso, RolUsuario, ComplianceDashboard, ComprobanteElectronico refactorizados~~ | ✅ Resuelto (v5.0.2) |
| ~~DT-DTO~~ | ~~Cobertura DTO 65%~~ | ~~+10 DTOs (63→73, ~75%): Empresa, NominaEmpleado, PlanillaCcss, ConsecutivoFe, MensajeHacienda, ComprobanteRecibido, RolPermiso, RolUsuario, Departamento, Caja~~ | ✅ Resuelto (v5.0.2) |
| ~~DT-7~~ | ~~`shell_exec()` en HealthCheckController~~ | Ya usa `file_get_contents('/proc/uptime')` — sin `shell_exec()` en código | ✅ Resuelto (v5.0.1) |
| ~~DT-8~~ | ~~Placeholders en MetricsController~~ | Cache hit rate ahora usa Redis INFO stats reales | ✅ Resuelto (v5.0.1) |
| ~~DT-9~~ | ~~Imports a modelos inexistentes~~ | Import `App\Models\Comprobante` eliminado de HaciendaIntegrationTest | ✅ Resuelto (v5.0.1) |
| ~~DT-10~~ | ~~Tests detección N+1 automáticos~~ | ~~`Model::preventLazyLoading()` + handler a canal `performance`~~ | ✅ Resuelto (v5.0.2) |
| ~~DT-11~~ | ~~`tenant_id` automático en logs~~ | ~~`Log::shareContext()` con `tenant_id` desde header en TracingMiddleware~~ | ✅ Resuelto (v5.0.2) |

---

## ✅ FASES HISTÓRICAS COMPLETADAS (`v4.0 → v5.10.0`)

| FASE | Descripción | Versión |
|------|-------------|---------|
| ~~18~~ | ~~Estrategia de API (`/api/*` canónica formalizada en [ADR-002](architecture/ADR-002-api-versioning-canonical-strategy.md); `/api/v2` nunca existió en router)~~ | ✅ v4.0.0 / ADR-002 v5.9.0 |
| ~~20~~ | ~~Webhooks + Event-Driven Architecture (endurecido contra SSRF con `SafeHttpClient` en FASE 45)~~ | ✅ v4.2.0 / v5.7.0 |
| ~~21~~ | ~~Reporting Engine avanzado~~ | ✅ v4.3.0 |
| ~~22~~ | ~~Escalabilidad (read replicas + ETags + tracing W3C; nota forense: Horizon/OpenTelemetry nunca estuvieron instalados — Redis Dual implementado en FASE 51)~~ | ✅ v5.0.0 / v5.9.0 |
| ~~44–56~~ | ~~Bloques 1–4 del Roadmap Maestro (Seguridad P0, Hacienda v4.4, BD CRC, Finanzas, Redis Dual, OpenAPI 0-Ghost, Regla 2, IA/GDPR, PHPStan L8 Honesto, CI MySQL/PG, Planilla CCSS CR, Transporte/APIs CR)~~ | ✅ v5.7.0 → v5.10.0 |

---

## ✅ HISTORIAL DE RESOLUCIÓN (Resumen)

Los siguientes pendientes fueron resueltos entre julio 2025 y marzo 2026:

| Pendiente Original | Resuelto En | FASE |
|--------------------|-------------|------|
| Modelo MovimientoPresupuesto faltante | v2.4.0 | Sprint 7 |
| 3 reportes PDF no implementados | v2.4.0 | Sprint 7 |
| Token de Hacienda en SyncHaciendaJob | v2.1.0 | FASE 2.1 |
| Importaciones masivas (clientes/proveedores) | v2.4.0 | Sprint 7 |
| GDPR verificación real | v2.4.0 | Sprint 7 |
| PHPStan ~2,065 errores suprimidos | v2.6.0 | FASE 4 → Level 8, 0 errores |
| Service Layer parcial (solo Venta) | v3.3.0 | FASE 16 → BaseService + 22+ servicios |
| CQRS dead code | v3.0.0 | FASE 13 → 34 archivos eliminados |
| Cobertura tests ~35-40% | v4.2.0 | 1261 tests, 142+ archivos |
| Referencias a modelos inexistentes | v2.4.0 | Sprint 7.1 |
| XDebug en producción | v2.4.0 | Sprint 7.2 |
| DTOs duplicados (18) | v2.4.0 | Sprint 7.1 |
| Seeders duplicados (15) | v2.4.0 | Sprint 7.1 |
| Excepciones de dominio (solo 1) | v3.2.0 | FASE 15 → 11 excepciones tipadas |
| Respuestas API inconsistentes | v3.2.0 | FASE 15 → ApiResponse trait |
| Sin CORS configurado | v2.1.0 | FASE 1.2 |
| Sin logging estructurado | v2.1.0 | FASE 1.7 |
| Sin encriptación de datos | v2.1.0 | FASE 1.6 |
| Sin audit trail | v2.1.0 | FASE 1.7 |
| Rate limiting débil | v2.1.0 | FASE 1.5 |
| Dependencias con wildcard `*` | v2.1.0 | FASE 1 |

---

*Documento mantenido como registro vivo. Para el plan completo de desarrollo, ver [ROADMAP.md](../ROADMAP.md).*
