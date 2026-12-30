# ADR-002: Estrategia Canónica de Versionado API, SemVer SSOT y Ciclo de Vida de Alias (`v6.0.0 GA`)

- **Estado:** Aceptada y Vigente (`2026-12-14` FASE 52 · Ampliada `2026-12-15` v6.0.0 GA con SSOT SemVer y `X-API-Version`)
- **Contexto:** La auditoría forense (`docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md`, hallazgo `API-04`) comprobó que el supuesto versionado `/api/v2`, la negociación `application/vnd.senselab.v2+json` y GraphQL Lighthouse de las fases legacy 18 y 22 nunca existieron en el código fuente, coexistiendo prefijos inconsistentes (`/api/*`, `/api/v1/*`, `/api/v5/*` y el accidental `/api/auth/v5/*`). Adicionalmente, la versión de aplicación estaba duplicada manualmente en controladores, Dockerfiles, Kubernetes, plantillas `.env` y cabeceras `User-Agent`, provocando derivas entre componentes.

---

## 1. Estrategia de Versionado HTTP (URIs Canónicas y Compatibilidad)

1. **Contrato canónico unificado bajo `/api/*`:**
   - Los recursos ERP principales mantienen `/api/{recurso}` como URI canónica estable (sin duplicar árboles `/api/v2/*`).
   - Los módulos de integración específicos preservan sus prefijos consolidados:
     - `/api/v1/hacienda/*` (Facturación Electrónica DGT Costa Rica v4.4)
     - `/api/v1/transport/*` (Reservas, seatmap y autoservicio TIG)
     - `/api/v5/tenant/*`, `/api/v5/user/profile`, `/api/v5/billing/*`, `/api/v5/api-keys/verify` (Portal B2B y control plane SaaS)
     - `/api/cr/*` (Integraciones públicas CR: Hacienda, RECOPE, ARESEP, BCCR)
     - `/api/ai/*` (Senselab AI con Google Gemini: OCR, Chatbot, Predicciones, Anomalías, CABYS, Credit Scoring — *Eón es un proyecto IoT independiente sin función en la API*)
   - Se retira definitivamente la promesa no implementada de `/api/v2`, negociación por media-type `vnd.senselab` y GraphQL.
2. **Eliminación de rutas accidentales:**
   - `/api/auth/v5/user/profile` y `/api/auth/v5/billing/subscription/upgrade` (efecto secundario de montar `auth.php` bajo `Route::prefix('auth')`) permanecen eliminadas; los endpoints `v5` residen únicamente en `routes/api/tenant.php`.
3. **Cabecera de versión en tiempo de ejecución (`X-API-Version`):**
   - `App\Http\Middleware\SunsetMonitorMiddleware` inyecta `X-API-Version: <X.Y.Z>` (leído desde `App\Support\AppVersion::current()`) en toda respuesta `/api` y `/api/*`, incluidas respuestas `304 Not Modified` de `ETagMiddleware`.
   - `config/cors.php` y `.env*.example` exponen `X-API-Version`, `X-Trace-Id`, `X-Span-Id`, `X-Response-Time`, `Deprecation`, `Sunset` y `Link` para clientes web (`Axios` / `Fetch`).
   - `GET /api` (`SystemInfoController::welcome`) y `GET /api/health/live` (`HealthCheckController::liveness`) devuelven la versión activa desde `AppVersion::current()`, y `GET /api` expone el objeto `api_versioning` (`strategy`, `canonical_prefix`, `version_header`, `deprecation_standard`, `sunset_date`).
4. **Deprecación formal RFC 8594 / RFC 9745 (`SunsetMonitorMiddleware`):**
   - Todos los alias históricos (`/api/v4/*`, `/api/auth/*`, `/api/user`, `/api/ai/ocr/invoice|batch|capabilities`, `/api/v5/tenant/usage-limits|billing|change-plan`, `/api/horarios-ruta/{trip}/seatmap|hold-seat|release-seat`, `/api/tiquetes/cambiar-viaje|verificar-reserva-fallida`) emiten:
     - `Deprecation: @1797206400` (`2026-12-14T00:00:00Z`, RFC 9745)
     - `Sunset: Sun, 14 Mar 2027 23:59:59 GMT` (ventana de 90 días, RFC 8594)
     - `Link: <sucesor>; rel="successor-version"`

---

## 2. Fuente Única de Verdad SemVer 2.0.0 (SSOT)

1. **SSOT en repositorio y runtime:**
   - El archivo raíz `VERSION` (`X.Y.Z`, ej. `6.0.0`) y la clase `App\Support\AppVersion` (`CURRENT`, `current()`, `tag()`, `major()`, `minorLine()`, `sentryRelease()`, `userAgent()`) son la única fuente de verdad para toda la plataforma.
   - `config/app.php` (`version`), `config/tracing.php` (`service_version`), `config/sentry.php` (`release` = `senselab-core-api@X.Y.Z` y tag `app_version`), `Controller.php` (`#[OA\Info]`), `SystemInfoController`, `HealthCheckController`, `ETagMiddleware`, `DeliverWebhookJob`, `WebhookService`, `AresepTransportService` y `BccrIndicadoresService` consumen `AppVersion` sin versiones hardcodeadas.
2. **Contrato OpenAPI 3.0 y TypeScript 0-Ghost:**
   - `storage/api-docs/api-docs.json` (generado vía `php artisan l5-swagger:generate`) y `docs/api/senselab-api.types.d.ts` (generado vía `pnpm run contracts:generate`, que exporta `export type SenselabApiVersion = '6.0.0';`) son la única fuente de verdad contractual, validada en CI por `tests/Feature/Contracts/OpenApiRouterParityTest.php`.
   - El archivo estático obsoleto `public/docs/api-docs.json` (`v1.0.0`) permanece eliminado.
3. **Gate automatizado de consistencia (`0` deriva):**
   - `scripts/check-version-consistency.php` (`make version-check`), ejecutado en CI (`.github/workflows/ci-cd.yml`, `.github/workflows/deploy-production.yml`) y replicado en `tests/Architecture/AntigravityRulesComplianceTest.php`, valida paridad exacta en **25 archivos** (`VERSION`, `AppVersion`, `composer.json`, `package.json`, `sonar-project.properties`, `api-docs.json`, `senselab-api.types.d.ts`, `.env*.example`, `Dockerfile`, `Dockerfile.frankenphp`, `kubernetes/base/*` y capa de configuración/HTTP).

---

## 3. Flujo Oficial de Bump y Etiquetado Git (SemVer)

1. **Incremento atómico de versión:**
   ```bash
   # Previsualizar cambios (sin escribir en disco)
   docker compose exec -T php php scripts/bump-version.php 6.0.1 --dry-run

   # Aplicar bump + regenerar OpenAPI/TS + verificar paridad SSOT
   make version-bump VERSION=6.0.1
   ```
2. **Política de ramas y tags Git:**
   - El desarrollo ocurre en ramas `feat/*`, `fix/*` o `release/vX.Y.Z` (nunca directamente en `main`).
   - Al fusionar una liberación certificada en `main`, se crea un **tag anotado** con prefijo `v` coincidente con `VERSION`:
     ```bash
     git tag -a "v$(cat VERSION)" -m "Release v$(cat VERSION)"
     git push origin "v$(cat VERSION)"
     ```
   - `.github/workflows/deploy-production.yml` bloquea cualquier despliegue desde un GitHub Release cuyo `github.ref_name` no coincida exactamente con `v$(cat VERSION)`.
   - `.github/workflows/ci-cd.yml` publica imágenes inmutables etiquetadas con `:v<VERSION>`, `:<git-sha>` y `:latest`.
