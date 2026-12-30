# ADR-003: Runtime FrankenPHP/Octane, Observabilidad de Colas, Read Replicas y Cierre Formal de FASE 22 (`v6.0.0 GA`)

- **Estado:** Aceptada (`2026-12-15` — FASE 57, Decisiones D2 & D3)
- **Contexto:** La auditoría forense de `v5.6.1` (`AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md`, hallazgos `PERF-01`, `PERF-07`, `PERF-11`, `DOC-01`) detectó artefactos incompletos o "paquetes fantasma" heredados de `FASE 22` (`config/horizon.php` sin `laravel/horizon`, `app/Traits/UseReadReplica.php` con 0 usos rompiendo `sticky`, `Dockerfile.frankenphp` activando worker mode sin `laravel/octane`, y menciones documentales a GraphQL Lighthouse, OpenTelemetry SDK, Reverb y Database Partitioning sin código).

---

## Decisiones Adoptadas

### 1. Runtime HTTP Productivo — FrankenPHP + `laravel/octane` (Decisión D2)
- Se instala **`laravel/octane`** (`^2.28`) y se configura `config/octane.php` con `'server' => env('OCTANE_SERVER', 'frankenphp')`.
- Se registra `App\Listeners\Octane\ResetSenselabRequestState` en `RequestTerminated`, `TaskTerminated`, `TickTerminated` y `OperationTerminated` (junto con `FlushAuthenticationState` y `flush` de servicios IA con estado `AnomalyDetectionService` / `ChatbotService`) para garantizar **0 fugas de estado cross-tenant** (`Empresa::forgetCurrent()`, `Log::flushSharedContext()`, `Context::flush()`, `SentryService::resetRequestScope()`).
- Se elimina `Monolog\Processor\UidProcessor` de `config/logging.php` (UID estático por proceso) en favor del `X-Trace-Id` W3C por request.
- `Dockerfile.frankenphp` ejecuta `php artisan octane:frankenphp` como usuario no-root `laravel` (`uid=1000`) con `public/frankenphp-worker.php` preempaquetado (compatible con `readOnlyRootFilesystem: true` en Kubernetes).

### 2. Observabilidad de Colas — `QueueObservabilityController` + Prometheus (Decisión D3)
- Se **elimina `config/horizon.php`** y toda referencia a `laravel/horizon` y `laravel/reverb` en Caddyfiles y documentación.
- El monitoreo oficial de colas del ecosistema Senselab (`hacienda`, `webhooks`, `emails`, `reports`, `imports`, `maintenance`, `default`) se consolida en:
  - API protegida RBAC `QueueObservabilityController` (`/api/observabilidad/colas*`).
  - Sonda CLI nativa `php artisan queue:health` para `livenessProbe` en Kubernetes y Docker.
  - Métricas Prometheus (`/api/metrics`) + Redis Dual (`redis-cache` `allkeys-lru` vs. `redis-queue` `noeviction` + AOF).

### 3. Read Replicas — Configuración Nativa Laravel `sticky` (`PERF-07`)
- Se **elimina `app/Traits/UseReadReplica.php`** y la conexión duplicada `mysql_read` (que invalidaban `'sticky' => true` y duplicaban variables `DB_READ_HOST` vs `DB_READ_HOSTS`).
- El enrutamiento Read/Write se realiza exclusivamente mediante la configuración nativa `mysql.read` / `mysql.write` de `config/database.php`, activada bajo demanda con `DB_READ_WRITE_SPLIT=true`, `DB_READ_HOSTS="replica1,replica2"` y `'sticky' => env('DB_STICKY', true)`.

### 4. Evolución y Cierre de Alcances Diferidos de `FASE 22` (`v6.3.0` — FASE 64)
Para cumplir la política anti-"paquetes fantasma" del Roadmap Maestro:
- **GraphQL (Lighthouse):** **Descartado definitivamente** — El contrato oficial único para los frontends (`app`, `portal`, `mobile`) es REST OpenAPI 3.0 con generación automática de tipos TypeScript (`docs/api/senselab-api.types.d.ts`, ver [ADR-002](ADR-002-api-versioning-canonical-strategy.md)).
- **OpenTelemetry SDK (`open-telemetry/sdk ^1.21` + `open-telemetry/exporter-otlp ^1.8`):** **✅ Implementado en `v6.3.0` (FASE 64.1)** — Transporte OTLP/HTTP `application/json` sobre PSR-18/Guzzle (sin `ext-grpc` ni `ext-protobuf`, `0 CVEs`), `OpenTelemetryTracerService` con propagación W3C `traceparent`/`tracestate`, atributos normalizados (`http.route`, `senselab.api.version`, `senselab.tenant.id`, `senselab.api.deprecated`), redacción PII, modo fail-open y limpieza de scope Octane en `ResetSenselabRequestState`, certificado con `OpenTelemetryTracingTest` sobre `InMemoryExporter` real.
- **Escalabilidad de Datos — Archivado Frío Cifrado S3 & Read/Write Split:** **✅ Implementado en `v6.3.0` (FASE 64.2)** — Dado que MySQL 8.0 InnoDB prohíbe `PARTITION BY` en tablas con Foreign Keys (Error 1506) y el ERP exige FKs `ON DELETE RESTRICT` + retención estatutaria CNPT de 5 años (`1,826` días), se implementa `ColdArchiveService` + `compliance:cold-archive` (programado mensual `onOneServer()`) y `compliance:cold-restore` sobre `audit_logs`, `auditoria_actividades` y `webhook_logs` (NDJSON gzip + AES-256-CBC + manifiesto SHA-256 + bloqueo CNPT `< 1,826` días + diagnóstico de umbral `10M` filas) junto al benchmark reproducible k6 `tests/Load/load-read-write-split.js` para `DB_READ_WRITE_SPLIT=true` (`sticky => true`).

---

## Consecuencias
- **100% honestidad arquitectónica:** Ningún archivo de configuración, Caddyfile ni documento declara paquetes ausentes de `composer.json`.
- **Verificación continua:** `OctaneMultiTenantIsolationTest`, `QueueHealthAndKubernetesTest`, `OpenTelemetryTracingTest`, `ColdArchiveAndScalabilityTest`, `OperationalReadinessCommandsTest` y `AntigravityRulesComplianceTest` validan estas garantías en cada pipeline de CI.
