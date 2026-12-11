# PENDIENTES DEL PROYECTO — Senselab Core API

**Última actualización:** 11 de diciembre de 2026  
**Versión actual:** `v5.6.2` (`0 CVEs` · `1,800` tests passing)  
**Referencia:** [ROADMAP.md](../ROADMAP.md) | [Auditoría Maestra Integral (2026-12-09)](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) | [Plan de Implementación Maestro (2026-12-11)](PLAN_IMPLEMENTACION_MAESTRO_2026-12-11.md)

---

## 📊 Resumen Ejecutivo (`v5.6.2` — 11 dic 2026)

| Categoría | Estado Actual | Referencia |
|---|---|---|
| **Supply Chain / Dependabot CVEs** | ✅ **0 activos** (`86 advisories → 0` en `v5.6.2`) | [SECURITY.md](../SECURITY.md) |
| **Hallazgos P0 (Críticos) — Auditoría Maestra** | 🧭 **Pendientes en Fases 44–50** (seguridad auth/tenancy, Hacienda v4.4, BD CRC, contabilidad/bancos) | [ROADMAP.md](../ROADMAP.md) |
| **Hallazgos P1/P2/P3 — Auditoría Maestra** | 🧭 **Planificados en Fases 51–57** (colas/Redis, OpenAPI 0-Ghost, Regla 2, QA MySQL/PG, Planilla CCSS, FrankenPHP/K8s) | [PLAN\_IMPLEMENTACION\_MAESTRO\_2026-12-11.md](PLAN_IMPLEMENTACION_MAESTRO_2026-12-11.md) |
| **Fases Históricas 1–43** | 📦 Verificadas y archivadas (13 completas, 21 con deuda, 11 parciales, 4 fantasmas/rotas reabsorbidas en Fases 44–57) | [archive/ROADMAP\_LEGACY\_V1\_V5\_2026-12-09.md](archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md) |

> **Estado general:** Tras la [Auditoría Maestra Integral (2026-12-09)](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) (calificación forense real `5.4/10`) y la remediación inmediata de `86 CVEs → 0` en `v5.6.2`, todos los pendientes técnicos vigentes quedaron unificados y trazados al 100% en las **14 Fases Maestras (`FASES 44–57`, `v5.7.0 → v6.0.0`)** de [ROADMAP.md](../ROADMAP.md).

## 🧭 Pendientes Activos por Release (`FASES 44–57`)

| Release | Fases | Objetivo Principal | Estado |
|---|---|---|---|
| **`v5.7.0`** | **Fases 44–46** | Seguridad P0 (Apple JWT, SSO/RBAC, `BelongsToTenant`, SSRF webhooks, `.dockerignore`, secretos y deploy seguro) *(sub-fase `46.1` CVEs ya completada en `v5.6.2`)* | 🧭 Listo para iniciar |
| **`v5.8.0`** | **Fases 47–50** | Hacienda v4.4 real (XSD/XAdES/clave 50 dígitos), BD CRC `DECIMAL(18,2)` + `RESTRICT`, integridad contable, CxC/CxP, D-104/D-151, bancos e inventario | ⏳ Pendiente |
| **`v5.9.0`** | **Fases 51–54** | Colas tenant-aware + Redis dual-store, OpenAPI 0-Ghost, Regla 2 completa, IA segura y GDPR/CNPT/telemetría | ⏳ Pendiente |
| **`v5.10.0`** | **Fases 55–56** | PHPStan honesto (retiro de supresiones comodín), CI MySQL 8.0/PostgreSQL, motor Planilla CCSS/Renta CR y Transporte/APIs CR | ⏳ Pendiente |
| **`v6.0.0 GA`** | **Fase 57** | FrankenPHP/Octane, Kubernetes endurecido, 0 N+1, desversionado de `vendor/` en Git y certificación `9.5+/10` | ⏳ Pendiente |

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

## ✅ FASES COMPLETADAS

| FASE | Descripción | Versión |
|------|-------------|-------------|
| ~~18~~ | ~~API Versionado (v1/v2)~~ | ✅ v4.0.0 |
| ~~20~~ | ~~Webhooks + Event-Driven Architecture~~ | ✅ v4.2.0 |
| ~~21~~ | ~~Reporting Engine avanzado~~ | ✅ v4.3.0 |
| ~~22~~ | ~~Escalabilidad (read replicas, Horizon, OpenTelemetry)~~ | ✅ v5.0.0 |
| ~~Post-auditoría~~ | ~~SSRF webhooks, Swagger reporting, test UseReadReplica, DT-7/8/9~~ | ✅ v5.0.1 |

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
