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

### 4. Alcance Diferido / Descartado de `FASE 22` (`v6.1+`)
Para cumplir la política anti-"paquetes fantasma" del Roadmap Maestro:
- **GraphQL (Lighthouse):** **Descartado** — El contrato oficial único para los frontends (`app`, `portal`, `mobile`) es REST OpenAPI 3.0 con generación automática de tipos TypeScript (`docs/api/senselab-api.types.d.ts`, ver [ADR-002](ADR-002-api-versioning-canonical-strategy.md)).
- **OpenTelemetry SDK:** **Diferido a `v6.1+`** — En `v6.0.0 GA` el trazado distribuido W3C (`X-Trace-Id`, `X-Span-Id`, `X-Parent-Span-Id`) y logging JSON `stderr_json` son manejados nativamente por `TracingMiddleware` y `LogRequest` sin dependencia externa.
- **Database Partitioning (`PARTITION BY`):** **Diferido a `v6.1+`** — Se evaluará cuando las tablas fiscales/auditoría superen los 10 millones de registros activos por instancia, una vez consolidados los índices compuestos e inmutabilidad `RESTRICT` de `v5.8.0`.

---

## Consecuencias
- **100% honestidad arquitectónica:** Ningún archivo de configuración, Caddyfile ni documento declara paquetes ausentes de `composer.json`.
- **Verificación continua:** `OctaneMultiTenantIsolationTest`, `QueueHealthAndKubernetesTest` y `AntigravityRulesComplianceTest` validan estas garantías en cada pipeline de CI.
