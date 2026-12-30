# 🔐 Guía de Seguridad - Senselab Core API

> **Última actualización:** 30 de Diciembre de 2026
> **Versión:** `6.3.0` (`0 CVEs activos` · 21/22 Fases Maestras `44–64` + Tooling `FASE 65` certificadas · OpenTelemetry OTLP/HTTP · PHPStan L8 Puro · Licencia Apache-2.0)
> **Clasificación:** Documento Interno de Seguridad  
> **Referencia Forense:** [Auditoría Maestra Integral (2026-12-09)](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) · [ROADMAP.md](ROADMAP.md) · [Certificación v6.0.0 GA](docs/CERTIFICACION_V6_GA_GO_NOGO.md)

---

## 🏆 BLINDAJE INTEGRAL DE SEGURIDAD Y COMPLIANCE (`v5.7.0 → v6.3.0`, FASES 44–65) ✅

- **Observabilidad Segura, Archivado Frío CNPT y Secret Scanning (`v6.3.0`, FASES 64–65):**
  - OpenTelemetry OTLP/HTTP (`open-telemetry/sdk 1.21.0` + `open-telemetry/exporter-otlp 1.8.0`, `0 CVEs`) con redacción estricta de PII en spans, fail-open garantizado y limpieza de scope Octane en `ResetSenselabRequestState`.
  - Archivado frío cifrado AES-256-CBC + verificación SHA-256 (`ColdArchiveService`) impidiendo la purga de tablas estatutarias CNPT antes de `1,826` días (5 años).
  - Exclusión explícita en `.github/secret_scanning.yml` (`vendor/**`, `node_modules/**`) + guardián `v63_secret_scanning_hygiene_and_vendor_exclusion_hold()` contra llaves Stripe (`sk_live_`/`sk_test_`) en código fuente rastreado, y runbook operativo de rotación D6 (`APP_KEY`/`APP_PREVIOUS_KEYS`, BD/Redis, fundadores).

- **Higiene Estructural, Telemetría Pre-Sunset y Supply Chain (`v6.1.0 → v6.2.0`, FASES 58–63):**
  - PHPStan Nivel 8 Puro (`0` baseline, `0` comodines, `100%` `declare(strict_types=1);` en `926/926` archivos), Laravel Pint PSR-12 global (`0` issues en `1,521` archivos) y Mutation Testing `86.73% MSI` sobre el núcleo de seguridad (`TotpService`, `SafeWebhookHttpClient`, `BasePolicy`, `RateLimiter`, `ClaveNumericaGenerator`).
  - Retiro reversible de la tabla legada `hacienda_comprobantes` (`62/62` modelos `BelongsToTenant` certificados), unificación case-safe de controladores en `API/` (`0` en `Api/`) y telemetría acotada Pre-Sunset (`ADR-002`) en `/api/observabilidad/deprecations` (`permission:ver-configuracion`).
  - Supply Chain **`0 CVEs`** verificado en `v6.2.0`: remediadas 7 vulnerabilidades adicionales publicadas el 28 dic 2026 (`egulias/email-validator 4.0.7`, `league/commonmark 2.12.1`, `masterminds/html5 2.15.1`, `axios ^1.22.0`).

- **Identidad, OAuth/SSO y RBAC (FASE 44 & FASE 53):**
  - `AppleOAuthService` verifica criptográficamente `id_token` con RS256 contra el JWKS oficial de Apple (`firebase/php-jwt v7.1.0`), rechazando `alg: none`/HS256; `OAuthProvisioningService` exige allowlist de `redirect_origin`, código opaco SHA-256 de un solo uso (`POST /api/oauth/exchange`, TTL 60 s), reto MFA y `empresa.activo`.
  - Segregación estricta Plataforma (`Super Administrador`) vs. Tenant (`Administrador` y 6 roles operativos); **391 permisos canónicos** (`{acción}-{módulo}` sin listas `OR` ni dot-notation) y **82 Policies** verificadas por `AntigravityRulesComplianceTest`.
  - Swagger exige `auth:sanctum` automáticamente en `APP_ENV=production` (`config/l5-swagger.php`).
- **Multi-Tenancy Fail-Closed & SSRF Cero-Bypass (FASE 45, 54 & 56):**
  - **`63/63` modelos `BelongsToTenant`** certificados en SQLite y MySQL 8.0 (`MultiTenantIsolationTest`): `qualifyColumn('empresa_id')`, modo fail-closed `1 = 0` sin tenant HTTP, bloqueo de mutación cross-tenant y exclusión de `empresa_id` de `$fillable` y FormRequests.
  - `SafeHttpClient` bloquea SSRF en **IPv4 e IPv6** (loopback, privadas, link-local, metadata cloud) y desactiva redirects automáticos en webhooks (`DeliverWebhookJob`).
- **Cifrado en Reposo, Firma Digital y Privacidad IA (FASE 47, 53 & 54):**
  - Casts nativos `'encrypted'` de Laravel en `Webhook.secret`, `CuentaBancaria.{numero_cuenta,iban}` (con blind-index HMAC `iban_hash`/`numero_cuenta_hash`), `FeCertificadoDigital.password_encrypted`, `FeOAuthToken` y `ConfiguracionApi`; retirados los traits muertos `EncryptsAttributes` y `HasEncryptedAttributes`.
  - `FirmaDigitalService` convierte certificados `.p12` legacy RC2-40 mediante **`proc_open` con PIN en descriptor `pass:fd`** (cero `shell_exec`, cero exposición en argumentos CLI) y verifica firmas XMLDSig/XAdES-EPES con comparación estricta `$resultado === 1` + `LIBXML_NONET` + `validateReference()` sobre `robrichards/xmlseclibs 4.0.2` y 9 esquemas XSD DGT v4.4 locales.
  - `AiPiiRedactor` enmascara PII de Costa Rica antes de llamadas LLM; `AiQuotaGuardService` bloquea Gemini Free Tier en producción sin `GEMINI_ENTERPRISE_ZERO_RETENTION=true` y exige `empresas.ai_data_processing_consent`.
  - `StatutoryRetentionRegistry` impone retención fiscal mínima de **5 años (`1,826` días CNPT)** sobre `audit_logs` y registros fiscales en `DataRetentionPolicy` y `ExecuteApprovedGdprRequestsJob` (GDPR Art. 17(3)(b)).
- **Runtime FrankenPHP/Octane, Kubernetes Hardened e Higiene Git (FASE 57 — `v6.0.0 GA`):**
  - `laravel/octane v2.28` + `Dockerfile.frankenphp` no-root (`uid=1000`, `0` secretos en imagen) con `ResetSenselabRequestState` + `FlushAuthenticationState` + `SentryService::resetRequestScope()` (0 fuga cross-tenant) y eliminación de `Monolog\Processor\UidProcessor`.
  - Kubernetes endurecido sin secretos en Git (`kubernetes/base/secret.yaml` eliminado → `external-secret.yaml`), `ServiceAccount` con `automountServiceAccountToken: false`, `securityContext` (`runAsNonRoot`, `readOnlyRootFilesystem`, `drop: [ALL]`), `NetworkPolicy`, `PodDisruptionBudget`, bloqueo `403` de `/api/metrics*` y `/api/internal/*` en Ingress y CronJob de backup cifrado AES-256-CBC a S3.
  - `vendor/` des-rastreado de Git (`0` archivos), `312/312` variables de entorno documentadas en `.env.example` sin contraseñas ni certificados personales; código fuente bajo Apache-2.0 y marcas/assets excluidos según `LICENSE`.
- **APIs Públicas CR y Supply Chain (`0 CVEs`):**
  - `BccrIndicadoresService` envía credenciales exclusivamente por `POST` form-urlencoded (nunca en query string/logs); `CostaRicaPublicApiService::consultarExoneracion()` opera en modo **fail-closed (`vigente = false`)** si falta `fechaVencimiento`; `ExternalApiCircuitBreaker` protege todas las integraciones externas.
  - `composer audit --locked` = **0 CVEs / 0 abandonados** · `pnpm audit` = **0 CVEs**.

---

## 🛡️ REMEDIACIÓN DEPENDABOT Y HARDENING CRIPTOGRÁFICO BASE (`v5.6.2` — DICIEMBRE 2026) ✅

- **Supply Chain 0 CVEs (`86 advisories → 0` + 0 paquetes abandonados):**
  - Actualización integral de Composer (`laravel/framework v12.77.0`, `robrichards/xmlseclibs 4.0.2`, `symfony/* v7.4.26`, `symfony/filesystem v8.2.1`, `darkaonline/l5-swagger 10.1.0`, `guzzlehttp/guzzle 7.18.0`, `phpseclib/phpseclib 3.0.59`, `league/commonmark 2.10.12`, `nesbot/carbon 3.15.2`) y eliminación del paquete abandonado `doctrine/annotations`.
  - Eliminación de `surge@0.27.3` y del override `tar` en `package.json`/`pnpm-lock.yaml`, erradicando las 23 vulnerabilidades transitivas de `node-tar`.
- **Hardening `XMLSecLibs 4.x` (`FirmaDigitalService::verificarFirma()`):** Comparación estricta `$resultado === 1` al verificar firmas XMLDSig (evitando que el retorno de error `-1` sea evaluado como `true`) y bloqueo de ataques de confusión de algoritmo RSA-to-HMAC.
- **Plan Activo de Contención P0 (`FASES 44–46` en [ROADMAP.md](ROADMAP.md)):** Remediación programada de los hallazgos forenses de [AUDITORIA\_MAESTRA\_INTEGRAL\_2026-12-09.md](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) (verificación criptográfica Apple JWT, endurecimiento `BelongsToTenant`/`$fillable`, auto-registro SSO/RBAC, SSRF en webhooks del portal y saneamiento de secretos).

---

## 🛡️ HARDENING PERIMETRAL CADDY + CLOUDFLARE + B2B (v5.3.2 — NOVIEMBRE 2026) ✅

- **Anti-Spoofing de `CF-Connecting-IP` (`config/trustedproxy.php` + `TrustCloudflareProxy`):** Las cabeceras `CF-Connecting-IP` y `CF-Visitor` únicamente se aceptan cuando el peer TCP inmediato (`REMOTE_ADDR`) pertenece a `TRUSTED_PROXIES` (Caddy local o subred privada Docker). En `bootstrap/app.php`, `trustProxies` deja de usar `'*'` por defecto.
- **Protección de Telemetría Interna (`ProtectMetricsEndpoint` / `metrics.auth`):** `/api/metrics`, `/api/metrics/health` y `/api/health/metrics` bloquean peticiones públicas (`403`) y solo permiten acceso desde `METRICS_ALLOWED_IPS`, con `METRICS_BEARER_TOKEN` válido o usuario autenticado con permiso `ver-configuracion`. Adicionalmente, `docker/caddy/Caddyfile.production` bloquea `/api/metrics*` y `/api/internal/*` desde IPs externas en la capa perimetral.
- **Aislamiento Estricto de Límites SaaS (`EnforceTenantPlanLimits`):** El cálculo de suscripción se vincula siempre al `empresa_id` del usuario autenticado, impidiendo el bypass de cuotas mediante cabeceras `X-Senselab-Tenant-Id` forjadas.
- **Autenticación Máquina-a-Máquina (`AuthenticateApiKey` / `auth.apikey`):** Valida llaves `sl_live_` / `sl_sandbox_` mediante hash SHA-256 (`api_keys.token_hash`), exige empresa activa, aísla el tenant con `makeCurrent()` y audita `last_used_at`.
- **On-Demand TLS Seguro para Caddy (`/api/internal/caddy/ask`):** Restringido por `CADDY_ALLOWED_IPS` o `CADDY_ASK_TOKEN`; autoriza emisión TLS solo a dominios verificados en `tenant_domains` o subdominios activos del ecosistema.
- **Integridad de Webhooks Stripe y Precisión `bcmath`:** `STRIPE_WEBHOOK_SECRET` es obligatorio en `production` (sin payloads sin firmar) y `bootstrap/app.php` falla rápido con `RuntimeException` si falta `php8.4-bcmath` en producción.

---

## 📋 Tabla de Contenidos

1. [OWASP Top 10 - Implementación](#owasp-top-10---implementación)
2. [Gestión de Dependencias (pnpm)](#gestión-de-dependencias-pnpm)
3. [Autenticación y Autorización](#autenticación-y-autorización)
4. [Protección de Datos](#protección-de-datos)
5. [Configuración Segura](#configuración-segura)
6. [Auditoría y Monitoreo](#auditoría-y-monitoreo)
7. [Respuesta a Incidentes](#respuesta-a-incidentes)

---

## 🔐 MEJORAS IMPLEMENTADAS (FEBRERO 2026)

### FASE 1.5 - Rate Limiting Granular ✅
- **7 Limiters independientes** configurados con diferentes umbrales
- **Servicio centralizado** `RateLimitingService` (253 líneas)
- **Middleware mejorado** `ThrottleRequestsWithRetryAfter` con header 429
- **IP blocking** tras múltiples violaciones  
- **Listas de excepción** inteligentes

**Configuración:**
```
API General:      60 reqs/min
Reportes:         5 generaciones/hora
Importaciones:    2/día
Exportaciones:    5/día
Hacienda:         10 envíos/hora
Login:            5 intentos/15 min
Payment:          3 transacciones/hora
```

### FASE 1.6 - Encriptación AES-256-CBC ✅
- **30+ campos sensibles** encriptados automáticamente
- **Búsqueda hash-based** sin desencriptar datos
- **Soporte rotación de claves** para cumplimiento normativo
- **Control de acceso** por IP y rol
- **Campos protegidos:**
  - Usuario: email, teléfono, identificación
  - Empresa: CIF, banco, código DANE
  - Proveedor: cuenta bancaria
  - Transacción: detalles financieros
- **Audit trail** completo de acceso

### FASE 1.7 - Auditoría Completa ✅
- **AuditLog Model** con 23 columnas
- **CRUD automático** en todos los modelos
- **GDPR/LGPD compliance** - Right-to-be-forgotten implementado
- **Máscaras automáticas** de valores sensibles
- **Retención configurable** (90 días default)
- **Full-text search** en cambios de datos
- **13 Scopes** para análisis y reporting

### FASE 2.1 - Hacienda Integration ✅
- **HaciendaComprobante Model** con 13 scopes
- **Servicios refactorizados**: `HaciendaApiClient` (HTTP + rate limiting), `FirmaDigitalService` (XAdES-EPES), `OAuthTokenManager` (OAuth 2.0), `XmlComprobanteBuilder` (XML v4.4)
- **Generador de clave** de 50 dígitos (Algoritmo Mod-9)
- **Firma digital XAdES-EPES** implementada
- **8 endpoints REST** para gestión completa
- **Estados:** pending, signed, sent, accepted, rejected, error

### FASES 4-16 — Mejoras Adicionales de Seguridad (Febrero-Marzo 2026) ✅

| FASE | Mejora de Seguridad | Impacto |
|------|---------------------|--------|
| **4** | PHPStan Level 8 — 0 errores, baseline vacío | Type safety real, eliminados ~2,000 ignores |
| **13** | Eliminación CQRS dead code — 34 archivos | Superficie de ataque reducida |
| **14** | Contract Testing (Pact) + Mutation Testing (Infection) | Verificación de contratos API, calidad de tests |
| **14** | Load Testing (k6) — smoke, carga, detección N+1 | Resiliencia ante picos de tráfico |
| **15** | **11 excepciones de dominio** con handler centralizado | Ya NO se expone `$e->getMessage()` al cliente |
| **15** | **ApiResponse trait** — envelope unificado | Respuestas consistentes: `{success, code, message, data, errors, meta}` |
| **16** | **BaseService abstracto** con hooks tipados | Lógica de negocio aislada de controladores |
| **16** | **63 DTOs** con `readonly` y `fromRequest()` | Validación de tipos en capa de transferencia (~65% cobertura) |
| **17** | Rate limiting normalizado + SecurityHeaders middleware | Headers OWASP aplicados globalmente |
| **18 / 52** | Estrategia Canónica ADR-002 (`/api/*`) + RFC 8594 `SunsetMonitorMiddleware` | Retirados alias inconsistentes; 0 rutas fantasma |
| **18.5** | Seeders MasterData/DemoData separados | Datos de producción aislados de datos demo |
| **19.2 / 55** | Contract Testing con Pact PHP + `/pact/provider-states` (solo `testing`) | Verificación de contratos entre consumidor/proveedor |
| **19.3 / 55** | Mutation Testing con Infection PHP | `--min-msi=60` incluyendo `Services/AI`, `Policies`, `Multitenancy`, `Jobs` |
| **19.4 / 55** | CI Multi-Motor (SQLite + MySQL 8.0 + PostgreSQL 16 + Pint) | 9 workflows CI/CD + PHPStan L8 Honesto (`0` comodines) |
| **19.6 / 47** | Hacienda v4.4 — 9 XSD locales + XAdES-EPES real | Compliance normativo 100% |
| **19.7 / 53** | Cierre real Regla 2 + limpieza de 59 DTOs muertos | 0 lógica de negocio en controladores (`AntigravityRulesComplianceTest`) |
| **20 / 45** | Webhooks + Event-Driven (`SafeHttpClient` anti-SSRF IPv4/IPv6) | HMAC-SHA256, `secret` cifrado `'encrypted'`, sin redirects |
| **21 / 51** | Reporting Engine + Redis Dual (`redis-cache` / `redis-queue`) | Colas `NotTenantAware`, `retry_after=660`, exportaciones aisladas por tenant |
| **22 / 54** | Observabilidad real (`X-Trace-Id` W3C, `/api/observabilidad/colas`, ETag seguro) | Logging JSON post-auth sin paquetes fantasma (sin Horizon ni OpenTelemetry) |

**Resultado acumulado (`v5.10.0`):** `1,970` tests passing en SQLite + `123/123` en MySQL 8.0 real, PHPStan Nivel 8 Honesto (`0` comodines), 9 workflows CI/CD, 82 Policies RBAC y 391 permisos canónicos.

---

## 🔐 OWASP Top 10 — Implementación Completa

### A01:2021 - Broken Access Control ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **Policies Laravel:** **82** políticas de autorización registradas en `AuthServiceProvider` (`391` permisos canónicos)
- **Multi-tenancy:** Aislamiento fail-closed (`1 = 0`) por `empresa_id` en **63/63 modelos `BelongsToTenant`**
- **Tenant Finder & Contexto:** `HeaderSubdomainTenantFinder` + `HasEmpresaContext` + middleware `CheckPermission`

```php
// Ejemplo de protección en controladores
public function show(Venta $venta): VentaResource
{
    $this->authorize('view', $venta); // Policy check + BelongsToTenant fail-closed
    // ...
}
```

**Archivos clave:**
- `app/Policies/*` — 82 archivos de políticas RBAC
- `app/Traits/BelongsToTenant.php` — Global scope calificado y bloqueo cross-tenant
- `app/Multitenancy/TenantFinder/HeaderSubdomainTenantFinder.php` — Resolución segura de inquilino activo

---

### A02:2021 - Cryptographic Failures ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **Contraseñas:** Bcrypt con cost factor 12
- **Tokens:** Laravel Sanctum con tokens SHA-256
- **Certificados:** XAdES-EPES para firma digital
- **TLS:** Forzado en producción (HTTPS)
- **Datos sensibles:** Encriptados con APP_KEY

```php
// Configuración de encriptación
'cipher' => 'AES-256-CBC',
'key' => env('APP_KEY'), // 256-bit key
```

**Variables de entorno sensibles:**
```env
APP_KEY=base64:... # Clave de encriptación
DB_PASSWORD=...     # Nunca en código
HACIENDA_P12_PASSWORD=... # Certificado digital
```

---

### A03:2021 - Injection ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **SQL Injection:** Eloquent ORM con bindings
- **XSS:** Blade escaping automático
- **Command Injection:** **0 usos de `shell_exec()`** en todo `app/`; `FirmaDigitalService::convertirP12Legacy()` ejecuta `openssl` mediante `proc_open()` con arreglo de argumentos y PIN transferido vía descriptor `pass:fd` (nunca expuesto en CLI ni variables de entorno del proceso).
- **LDAP Injection:** No aplica

```php
// ✅ Seguro - Eloquent con bindings
$productos = Producto::where('nombre', 'like', "%{$search}%")->get();

// ❌ NUNCA hacer esto
// DB::raw("SELECT * FROM productos WHERE nombre = '$search'");
```

**FormRequest Validation:**
```php
public function rules(): array
{
    return [
        'email' => ['required', 'email:rfc,dns'],
        'codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9-]+$/'],
    ];
}
```

---

### A04:2021 - Insecure Design ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **Arquitectura:** Separación de capas (Controllers → Services → DTOs → Models)
- **BaseService abstracto:** Hooks tipados (beforeCreate, afterCreate, applyFilters) — FASE 16
- **63 DTOs** con propiedades `readonly` y factory `fromRequest()` — FASES 16-19.7 (~65% cobertura)
- **11 excepciones de dominio** con handler centralizado — FASE 15
- **ApiResponse trait:** Envelope unificado, sin exposición de errores internos — FASE 15
- **170+ FormRequests** con validación comprehensiva
- **Rate Limiting:** 7 limitadores granulares por contexto

```php
// Rate limiting configurado
Route::middleware(['throttle:api'])->group(function () {
    // 60 requests por minuto por defecto
});

Route::middleware(['throttle:login'])->post('/login', ...);
// 5 intentos por minuto
```

---

### A05:2021 - Security Misconfiguration ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **DEBUG:** Deshabilitado en producción
- **Headers:** Configurados correctamente
- **CORS:** Restrictivo por defecto
- **Error Messages:** Genéricos en producción

```php
// config/app.php
'debug' => env('APP_DEBUG', false),

// config/cors.php
'allowed_origins' => explode(',', env('CORS_ALLOWED_ORIGINS', '')),
```

**Headers de seguridad recomendados (nginx):**
```nginx
add_header X-Frame-Options "SAMEORIGIN" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-XSS-Protection "1; mode=block" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Content-Security-Policy "default-src 'self'" always;
```

---

### A06:2021 - Vulnerable and Outdated Components ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **pnpm:** Gestor de paquetes seguro (no npm)
- **Composer audit:** Verificación de vulnerabilidades
- **Dependabot:** Alertas automáticas en GitHub
- **Actualizaciones:** Proceso regular de actualización

```bash
# Auditoría de seguridad
composer audit
pnpm audit

# Actualización segura
composer update --with-all-dependencies
pnpm update --latest
```

#### Remediación Dependabot — 2026-12-11 (`v5.6.2` — `86 advisories → 0`)

| Alerta / Advisory | Paquete | Severidad | Antes | Después | Mecanismo |
|---|---|---|---|---|---|
| `#179` Numeric validation extreme exponent DoS, `#162` JSON DoS, `#166`, `#176`, `#168`, `#163`, `#175` + 22 más | `laravel/framework` | High / Moderate (29) | `12.70.2` | `12.77.0` | `composer.json` + `composer.lock` |
| RSA-to-HMAC key confusion + 6 advisories XMLDSig/XXE | `robrichards/xmlseclibs` | **Critical** / High (7) | `3.1.5` | `4.0.2` | `composer.json` + `composer.lock` + `FirmaDigitalService` (`=== 1`) |
| `#151` Host placeholder access control bypass + 12 más | `symfony/routing`, `http-foundation`, `http-kernel`, `mailer`, `yaml`, `mime` | High / Moderate (13) | `7.4.22` | `7.4.26` | `composer.json` + `composer.lock` |
| Filesystem security advisory | `symfony/filesystem` | High (1) | `8.1.2` | `8.2.1` | `composer.lock` |
| Advisories HTTP / Crypto / Markdown / Date | `guzzlehttp/guzzle`, `phpseclib/phpseclib`, `league/commonmark`, `nesbot/carbon` | High / Moderate (13) | `7.16.1` / `3.0.58` / `2.10.7` / `3.15.1` | `7.18.0` / `3.0.59` / `2.10.12` / `3.15.2` | `composer.lock` |
| Paquete abandonado `doctrine/annotations` (`2.0.2`) | `darkaonline/l5-swagger` (`zircote/swagger-php`) | Supply Chain | `9.0.1` (`5.8.3`) | `10.1.0` (`6.20.4`) | `composer.json` + `composer.lock` |
| `#150`, `#153`, `#154`, `#156`–`#161`, `#180`–`#187` (PAX/symlink escapes & DoS) | `tar` (vía `surge@0.27.3`) | High / Moderate (23) | `tar@7.5.22` | **Eliminado** | Removidos `surge` y override `tar` en `package.json` |

Verificación ejecutada en vivo (`2026-12-11`): `composer audit --locked --no-interaction` → *No security vulnerability advisories found* (`0` abandonados); `pnpm audit` → *No known vulnerabilities found*; suite completa en `senselab_php` → **`1,800 passed (5,584 assertions), 0 failed`**.

---

#### Remediación Dependabot — 2026-12-20 (`v6.1.0`)

| Alerta | Paquete | Severidad | Antes | Después | Mecanismo |
|---|---|---|---|---|---|
| `#190` (`GHSA-p4f5-76q4-ffq7` / `CVE-2026-140097`) RCE en dev server expuesto en red | `vite` | Critical | `7.3.7` | **`7.3.8`** | `devDependency` + `pnpm.overrides` + `server.host: '127.0.0.1'` en `vite.config.js` |
| `PKSA-m2sm-vwsc-j9wy` (`GHSA-jxpx-53gf-mvvw`) Proxy header en CLI servers | `guzzlehttp/guzzle` | High | `7.19.0` | **`7.19.1`** | `composer.lock` |
| `CVE-2026-149647` / `CVE-2026-149648` bypass `UriSigner` / spoofing headers | `symfony/psr-http-message-bridge` | Critical / Medium | `8.2.1` | **`8.2.2`** | `composer.lock` |
| 25 advisories Symfony (`CVE-2026-149601`–`CVE-2026-151726`) | `symfony/{error-handler,http-foundation,http-kernel,mailer,mime,routing}` | High / Medium / Low | `7.4.26` | **`7.4.27`** | `composer.json` + `composer.lock` |

Verificación ejecutada en vivo (`2026-12-20`): `composer audit --locked --format=plain` → *No security vulnerability advisories found* (`0`); `pnpm audit --audit-level=low` → *No known vulnerabilities found* (`0`).

---

#### Remediación Dependabot — 2026-11-02

| Alerta | Paquete | Severidad | Antes | Después | Mecanismo |
|---|---|---|---|---|---|
| #144 TokenGuard bypass (credenciales no-string) | laravel/framework | Critical | 12.67.0 | 12.70.2 | composer.lock |
| #145, #146 XmlScanner bypass (XXE/DoS) | phpoffice/phpspreadsheet | High | 5.9.0 | 5.10.0 | composer.lock |
| #148 ODS `number-rows-repeated` DoS | phpoffice/phpspreadsheet | High | 5.9.0 | 5.10.0 | composer.lock |
| #122 GFM Table DoS cuadrático | league/commonmark | High | 2.10.0 | 2.10.7 | composer.lock |
| #124, #126, #127, #131 Axios SSRF / prototype pollution | axios | High | 1.18.1 | 1.21.0 | devDependency + override |
| #134 `quote()` command injection | shell-quote | Critical | 1.10.0 | ≥1.12.0 | pnpm override |
| #136, #137 fuga de credenciales en redirects | follow-redirects | High | 1.16.0 | ≥1.16.2 | pnpm override |
| #135 DoS por offsets de source-map | source-map-js | High | 1.2.1 | ≥1.2.2 | pnpm override |
| #139 bypass `fs.existsSync()` (Windows) | vite / launch-editor | High | 7.3.6 | 7.3.7 / ≥2.14.2 | devDependency + override |

Adicionalmente, `composer audit` reportó y se corrigieron: `symfony/yaml` 7.4.15 → 7.4.22 (CVE-2026-109413) y `phpseclib/phpseclib` 3.0.56 → 3.0.58.

Verificación: `composer audit --locked` → *No security vulnerability advisories found*; `pnpm audit` → *No known vulnerabilities found*.

> Las dependencias npm afectadas son exclusivamente de desarrollo (build de Vite); no se despliegan en runtime de la API.
---

### A07:2021 - Identification and Authentication Failures ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **Laravel Sanctum:** Tokens seguros para API
- **Password Policy:** Mínimo 8 caracteres, complejidad
- **Session Management:** Tokens con expiración
- **Multi-factor:** Preparado para implementar

```php
// config/sanctum.php
'expiration' => 60 * 24, // 24 horas

// Validación de contraseñas
'password' => ['required', Password::min(8)->mixedCase()->numbers()],
```

---

### A08:2021 - Software and Data Integrity Failures ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **pnpm lockfile:** Integridad verificada
- **Composer.lock:** Versiones fijadas
- **CI/CD:** Pipeline seguro
- **Firma digital:** XAdES-EPES para facturas

```bash
# pnpm verifica integridad automáticamente
pnpm install --frozen-lockfile
```

---

### A09:2021 - Security Logging and Monitoring Failures ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **Laravel Logging:** Configurado para producción
- **Sentry:** Monitoreo de errores
- **Audit Trail:** Registros de cambios
- **Activity Log:** Acciones de usuario

```php
// config/logging.php
'channels' => [
    'stack' => [
        'channels' => ['daily', 'sentry'],
    ],
],
```

---

### A10:2021 - Server-Side Request Forgery (SSRF) ✅

**Estado:** IMPLEMENTADO

**Medidas aplicadas:**
- **URLs validadas:** Solo dominios permitidos
- **Timeout:** Configurado en requests externos
- **Hacienda API:** URLs fijas, no dinámicas

```php
// Solo URLs de Hacienda permitidas
private const HACIENDA_URLS = [
    'production' => 'https://api.comprobanteselectronicos.go.cr',
    'sandbox' => 'https://api-sandbox.comprobanteselectronicos.go.cr',
];
```

---

## 📦 Gestión de Dependencias (pnpm)

### ¿Por qué pnpm en lugar de npm?

| Característica | npm | pnpm |
|---------------|-----|------|
| Almacenamiento | Duplicados | Content-addressable |
| Velocidad | Lento | 2-3x más rápido |
| Seguridad | Vulnerable a supply chain | Mejor aislamiento |
| Integridad | Básica | Verificación estricta |
| Espacio en disco | Alto | Mínimo |

### Instalación de pnpm

```bash
# Instalación global
npm install -g pnpm

# O con corepack (recomendado)
corepack enable
corepack prepare pnpm@latest --activate

# Verificar instalación
pnpm --version
```

### Comandos de seguridad

```bash
# Auditoría de vulnerabilidades
pnpm audit

# Actualizar con parches de seguridad
pnpm update --latest

# Verificar integridad del lockfile
pnpm install --frozen-lockfile

# Listar dependencias outdated
pnpm outdated
```

### Configuración (.npmrc)

```ini
# Usar pnpm exclusivamente
only-allow-pnpm=true

# Verificar integridad
verify-store-integrity=true

# Auditoría automática
audit=true
```

---

## 🔑 Autenticación y Autorización

### Laravel Sanctum

```php
// Protección de rutas API
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('facturas', FacturaController::class);
});
```

### Policies

```php
// Autorización granular
class FacturaPolicy
{
    public function view(User $user, Factura $factura): bool
    {
        return $user->empresa_id === $factura->empresa_id;
    }
}
```

### Roles y Permisos

El sistema implementa RBAC (Role-Based Access Control) con **391 permisos canónicos idempotentes** (`PermisosSeeder`, formato `{acción}-{módulo}`) y **8 roles** segregados Plataforma vs. Tenant en `RolesSeeder`:

- **Super Administrador:** Acceso total de plataforma y administración multi-tenant
- **Administrador:** Acceso total operativo
- **Gerente:** Gestión operacional de la empresa (ventas, compras, reportes)
- **Contador:** Contabilidad, nómina, declaraciones tributarias
- **Vendedor:** Ventas, clientes, productos
- **Comprador:** Compras, órdenes y proveedores
- **Bodeguero:** Inventario, almacenes, movimientos
- **Usuario:** Acceso básico según permisos asignados

**82 policies** (`81` políticas + `BasePolicy`) registradas al 100% en `AuthServiceProvider`, con doble capa (middleware `permission:X` + Policy). *(El endurecimiento del alcance de roles/permisos por empresa y de las rutas sin middleware RBAC está programado en la Fase 44 de [ROADMAP.md](ROADMAP.md)).*

---

## 🛡️ Protección de Datos

### Datos en Tránsito

- TLS 1.3 obligatorio en producción
- HSTS habilitado
- Certificados válidos

### Datos en Reposo

- Encriptación AES-256
- Hashing Bcrypt para contraseñas
- Backups encriptados

### Datos Sensibles

```php
// Modelo con campos ocultos
protected $hidden = [
    'password',
    'remember_token',
    'p12_password',
];

// Campos encriptados
protected $casts = [
    'password' => 'hashed',
    'datos_sensibles' => 'encrypted',
];
```

---

## ⚙️ Configuración Segura

### Variables de Entorno

```env
# Producción
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.tudominio.com

# Base de datos
DB_CONNECTION=mysql
DB_HOST=127.0.0.1  # No exponer externamente

# Cache y sesiones
SESSION_DRIVER=redis
CACHE_DRIVER=redis

# Logging
LOG_CHANNEL=stack
LOG_LEVEL=warning
```

### Headers HTTP

```php
// Middleware de seguridad recomendado
public function handle($request, $next)
{
    $response = $next($request);
    
    return $response
        ->header('X-Frame-Options', 'DENY')
        ->header('X-Content-Type-Options', 'nosniff')
        ->header('X-XSS-Protection', '1; mode=block')
        ->header('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
}
```

---

## 📊 Auditoría y Monitoreo

### Logs de Seguridad

```php
// Registrar eventos importantes
Log::channel('security')->info('Login exitoso', [
    'user_id' => $user->id,
    'ip' => $request->ip(),
    'user_agent' => $request->userAgent(),
]);
```

### Alertas

- Intentos de login fallidos (> 5)
- Acceso denegado repetido
- Cambios en roles/permisos
- Errores 500 en producción

### Sentry Integration

```php
// config/sentry.php
'dsn' => env('SENTRY_LARAVEL_DSN'),
'traces_sample_rate' => 0.2,
```

---

## 🚨 Respuesta a Incidentes

### Proceso

1. **Detección:** Monitoreo automático + reportes
2. **Contención:** Aislar el problema
3. **Erradicación:** Eliminar la causa
4. **Recuperación:** Restaurar operaciones
5. **Lecciones:** Documentar y mejorar

### Contactos de Seguridad

```
Email: seguridad@senselab.com
```

### Checklist de Incidente

- [ ] Identificar alcance
- [ ] Notificar equipo
- [ ] Preservar evidencia
- [ ] Contener amenaza
- [ ] Comunicar a afectados
- [ ] Documentar timeline
- [ ] Implementar mejoras

---

## 📝 Reporte de Vulnerabilidades

Si encuentras una vulnerabilidad de seguridad:

1. **NO** publiques públicamente
2. Envía email a: `seguridad@senselab.com`
3. Incluye:
   - Descripción detallada
   - Pasos para reproducir
   - Impacto potencial
   - Sugerencia de fix (opcional)

Respondemos en máximo 48 horas hábiles.

---

## ✅ Checklist de Despliegue Seguro

### Pre-producción

- [ ] APP_DEBUG=false
- [ ] APP_ENV=production
- [ ] HTTPS configurado
- [ ] Firewall activo
- [ ] Base de datos no expuesta
- [ ] Redis protegido
- [ ] Logs configurados
- [ ] Backups automáticos
- [ ] Monitoreo activo

### Post-despliegue

- [ ] Verificar headers de seguridad
- [ ] Probar autenticación
- [ ] Verificar rate limiting
- [ ] Revisar logs por errores
- [ ] Confirmar SSL/TLS

---

---

## 📊 Estado de Seguridad (Diciembre 2026 — `v5.10.0`)

| Métrica | Valor Verificado (`2026-12-15`) |
|---|---|
| Vulnerabilidades Dependabot (`composer` + `pnpm`) | **0 vulnerabilidades activas** (`0` paquetes abandonados) |
| PHPStan Honesto | **Nivel 8, `[OK] No errors`** (`0` comodines, `897` archivos, `baseline = 3,190 / 3,190`) |
| Tests (`senselab_php`, PHP `8.4.28`) | **`1,970` passing (`7,733` assertions, `0` deprecations)** SQLite + **`123/123`** MySQL 8.0 |
| Aislamiento Multi-Tenant (`BelongsToTenant`) | **`63/63` modelos certificados** (fail-closed `1 = 0`, `empresa_id` fuera de `$fillable`) |
| Políticas RBAC / Permisos | **82** Policies registradas + **391** permisos canónicos (`{acción}-{módulo}`) |
| Autenticación | Sanctum `4.3.3` + Apple RS256 JWKS (`php-jwt 7.1`) + Google OAuth opaco + MFA TOTP + B2B `X-API-Key` SHA-256 |
| Firma XML / Hacienda v4.4 | `robrichards/xmlseclibs 4.0.2` + 9 XSD locales + `proc_open` `pass:fd` (`verify === 1`) |
| Protección SSRF & APIs CR | `SafeHttpClient` (IPv4/IPv6, sin redirects) + `ExternalApiCircuitBreaker` + BCCR `POST` |
| Compliance GDPR vs. CNPT | `StatutoryRetentionRegistry` (piso obligatorio 5 años / `1,826` días) + `ExecuteApprovedGdprRequestsJob` |
| CI/CD workflows | **9** workflows en `.github/workflows/` (matriz SQLite + MySQL 8.0 + PostgreSQL 16 + Pint) |
| Excepciones de dominio | **12** tipadas (`app/Exceptions/`, render centralizado en `bootstrap/app.php`) |
| Auditoría Forense & Roadmap | [AUDITORIA\_MAESTRA\_INTEGRAL\_2026-12-09.md](docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) → **FASES 44–56 cerradas** en [ROADMAP.md](ROADMAP.md) |

---

*Documento mantenido por Senselab — Actualizado `v5.10.0`, 15 de diciembre de 2026*
