# 🛠️ PLAN DE IMPLEMENTACIÓN MAESTRO — `Senselab_Core_API` (`v5.7.0 → v6.0.0`)

> **Blueprint de ingeniería ejecutable archivo por archivo** para ejecutar el 100% del nuevo **[ROADMAP.md](../ROADMAP.md)** (`FASES 44–57`, `56` tareas) y remediar los **74 grupos / 118 hallazgos verificados** de la **[Auditoría Maestra Integral (2026-12-09)](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)** sin romper compatibilidad con los frontends productivos ni introducir deuda técnica nueva.
>
> **Nota de vigencia (2026-12-18):** Este plan conserva las decisiones evaluadas el 11 de diciembre de 2026. La decisión D1 sobre licencia fue posteriormente sustituida: el código fuente del repositorio se distribuye ahora bajo Apache License 2.0 (`Apache-2.0`); consulta [`LICENSE`](../LICENSE).

| Campo | Detalle |
|---|---|
| **Fecha** | 11 de diciembre de 2026 |
| **Base de Código** | `Senselab_Core_API` (`v5.6.1`, commit `ba664d1b`, branch `chore/run-pending-migrations`) |
| **Documentos Vinculados** | [ROADMAP.md](../ROADMAP.md) · [AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) · [ROADMAP_LEGACY_V1_V5_2026-12-09.md](archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md) · [.antigravity-rules.md](../.antigravity-rules.md) |
| **Cobertura** | **14 Fases (`44–57`) · 5 Releases (`v5.7.0 → v6.0.0`) · ~302 h totales (~4 semanas con 2 ingenieros / ~7.5 semanas con 1 ingeniero)** |
| **Principios de Diseño** | Zero-downtime (`expand → backfill → verify → contract`), 100% cumplimiento de las 4 Reglas de Antigravity, cero placeholders, aserciones estrictas en MySQL 8 + PostgreSQL 16 + SQLite |

---

## 1. Decisiones Arquitectónicas que Requieren Confirmación (User Review Required)

> [!IMPORTANT]
> Antes de ejecutar las fases indicadas, confirmar estas **6 decisiones de arquitectura/producto** (se propone una opción recomendada por defecto en cada una):

| ID | Decisión | Fase | Opción A **(Recomendada)** | Opción B (Alternativa) |
|---|---|---|---|---|
| **D1** | **Licencia Legal del Repositorio** | FASE 57 | Alinear `composer.json` y `package.json` a licencia **propietaria** (o `MIT` si es open-source comercial), eliminando conflicto `AGPL-3.0-or-later` vs `MIT`. | Mantener `AGPL-3.0-or-later` en ambos archivos (`composer.json`, `package.json` y `LICENSE`). |
| **D2** | **Runtime Productivo (FrankenPHP)** | FASES 45 & 57 | En FASE 45 pasar `Dockerfile.frankenphp` a **modo clásico no-root** (0 riesgo de fuga); en FASE 57 instalar **`laravel/octane`** con listeners de limpieza + prueba de estrés multi-tenant. | Quedarse permanentemente en **FrankenPHP modo clásico** (sin Octane) priorizando simplicidad operativa y aislamiento por proceso. |
| **D3** | **Monitoreo de Colas (`Horizon`)** | FASE 57 | **Retirar `config/horizon.php`** y consolidar `QueueObservabilityController` (`/api/observabilidad/colas*`) + métricas Prometheus como solución oficial sin dependencias extra. | Instalar realmente `laravel/horizon` en `composer.json`, proteger `/horizon` con `Super Administrador` y desplegar supervisor Horizon. |
| **D4** | **3 Controladores Desmontados con `#[OA\*]`** | FASE 52 | **Montar en `routes/api/`** con RBAC y `BelongsToTenant`: `AuditoriaActividadController` (`/api/auditoria-actividades`), `FeCertificadoDigitalController` (`/api/fe-certificados-digitales`) y `NotificacionController` (`/api/notificaciones`). | Archivar/retirar esos 3 controladores y sus `#[OA\*]` si los frontends ya consumen endpoints alternos. |
| **D5** | **Estrategia de Versionado API (`FASE 18`)** | FASE 52 | **Consolidar en `/api/*` como contrato canónico v5/v6**, retirar `/api/auth/v5/*` accidental y activar cabeceras `Deprecation`/`Sunset` (RFC 8594) sobre los 21 alias duplicados con ventana de 90 días. | Migrar todas las 704 rutas a `/api/v1/*` manteniendo `/api/*` como alias deprecado (mayor impacto en frontends Vercel). |
| **D6** | **Limpieza de Historial Git (`vendor/` + secretos)** | FASES 46 & 57 | **Rotar el 100% de credenciales de inmediato** + `git rm --cached vendor/` hacia adelante; ejecutar `git filter-repo` (force-push coordinado) solo si el repo es o será público/compartido. | Ejecutar `git filter-repo` inmediato sobre `main` y todas las ramas, purgando `vendor/`, `.env.testing` y migraciones `2026_06_15`/`16` del historial completo. |

---

## 2. Estrategia de Ramificación, Ruta Crítica y Despliegue Seguro

### 2.1 Ruta Crítica y Paralelización (Reducción de 7.5 semanas → ~4 semanas con 2 tracks)

```mermaid
flowchart TD
    Start["Inicio: v5.6.1 (5.4/10)"] --> T1A["Track A: FASE 44\nAuth, SSO, RBAC, Fraude (16h)"]
    Start --> T2A["Track B: FASE 46\n56 CVEs, .dockerignore, Deploy (12h)"]
    T1A --> T1B["Track A: FASE 45\nBelongsToTenant, SSRF, Caddy (16h)"]
    T1B --> R57["GATE Release v5.7.0 (7.2/10)\nSeguridad & Perimetro Cerrado"]
    T2A --> R57

    R57 --> F47["Track A: FASE 47\nHacienda v4.4 + XAdES + XSD (30h)"]
    R57 --> F51["Track B: FASE 51\nColas Spatie, Redis Dual, Cache (22h)"]
    F47 --> F48["Track A: FASE 48\nBD CRC 18,2, RESTRICT, Traits (22h)"]
    F48 --> F49["Track A: FASE 49\nContabilidad, CxC/CxP, D104, Bancos (22h)"]
    F48 --> F50["Track B: FASE 50\nInventario, Compras, Ventas (16h)"]
    F49 --> R58["GATE Release v5.8.0 (8.3/10)\nIntegridad Fiscal y Financiera"]
    F50 --> R58

    F47 --> F52["Track A: FASE 52\nRutas Rotas, OpenAPI 0-Ghost, REST (18h)"]
    F51 --> F54["Track B: FASE 54\nGDPR+CNPT 5a, AuditLog, Observab. (14h)"]
    F52 --> F53["Track A: FASE 53\nRegla 2 Services, RBAC 100%, IA (24h)"]
    R58 --> R59["GATE Release v5.9.0 (9.0/10)\nArquitectura, Contratos y Colas"]
    F53 --> R59
    F54 --> R59

    R59 --> F55["Track A: FASE 55\nPHPStan Honesto, CI MySQL/PG, Tests (32h)"]
    R59 --> F56["Track B: FASE 56\nPlanilla CCSS CR, Transporte, CR APIs (24h)"]
    F55 --> R510["GATE Release v5.10.0 (9.3/10)\nQA Real y Cumplimiento CR"]
    F56 --> R510

    R510 --> F57["FASE 57\nFrankenPHP/Octane, K8s, N+1, Git, Docs (34h)"]
    F57 --> R60["GATE Release v6.0.0 GA (9.5+/10)\nCertificacion Produccion Enterprise"]
```

### 2.2 Convención de Ramas, Migraciones Zero-Downtime y Rollback

1. **Ramas por Release y PRs Atómicos por Fase:**
   - Crear ramas de integración por release: `release/v5.7.0`, `release/v5.8.0`, `release/v5.9.0`, `release/v5.10.0`, `release/v6.0.0`.
   - Cada Fase (`44`–`57`) se implementa en su rama dedicada `hardening/fase-XX-<slug>` con PR pequeño, verificable y revisable.
2. **Patrón de Migraciones Zero-Downtime (`Expand → Backfill → Verify → Contract`):**
   - En FASE 47 (`fe_oauth_tokens.empresa_id`, `comprobantes_electronicos_fe.venta_id`), FASE 48 (`decimal(18,2)`, `tiquetes_detalle.active_seat_lock`, FKs `RESTRICT`) y FASE 54 (`audit_logs`/`gdpr_deletion_requests`/`data_retention_policies` `.empresa_id`):
     1. **Expand:** añadir columna nueva `nullable`, índices nuevos o columnas generadas `STORED`.
     2. **Backfill:** rellenar en chunks de `1,000` filas (`chunkById`) dentro de la migración o comando idempotente (evitando bloquear tablas calientes).
     3. **Verify:** comprobar `0` huérfanos / `0` truncamientos (`MAX(LENGTH(...))`, `COUNT(*) WHERE fk IS NULL`).
     4. **Contract:** activar `NOT NULL`, `FOREIGN KEY ... ON DELETE RESTRICT` y retirar índices legacy en un paso separado posterior.
3. **Respaldo Obligatorio Antes de Releases con DDL (`v5.8.0` y `v5.9.0`):**
   - `mysqldump --single-transaction --routines --triggers --hex-blob` cifrado con verificación de restauración en staging antes de ejecutar `php artisan migrate --force` en producción.

---

## 3. Plan Técnico Detallado — Bloque 1: Release `v5.7.0` (`FASES 44–46` · ~44 h)

### 🔴 FASE 44 — Blindaje de Identidad, OAuth/SSO, RBAC, Swagger Auth y Anti-Fraude (`16 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[NEW]` | `app/Services/Auth/AppleOAuthService.php` | Verificación RS256 contra `https://appleid.apple.com/auth/keys` (cache 3600s) con `Firebase\JWT\JWK::parseKeySet()` + `JWT::decode()`; validación estricta de `iss`, `aud` (`config('services.apple.client_id')`), `exp`, `email_verified`; validación de `usuario.activo` y `empresa.activo`. |
| `[NEW]` | `app/Services/Auth/OAuthProvisioningService.php` | Centraliza alta atómica en `DB::transaction()` (`Empresa` → `Usuario` → rol `Administrador` restringido → `Subscription` → `TenantUsage`), validación de `redirect_origin` contra `config('cors.allowed_origins')` (`https://` en prod), emisión de código opaco CSPRNG (64 bytes, SHA-256 en Redis TTL 60s) y canje vía `exchangeCode()` aplicando reto MFA si `MfaService::isEnabled($usuario)`. |
| `[NEW]` | `app/Http/Requests/ExchangeOAuthCodeRequest.php` | Valida `code` (`required|string|size:128`). |
| `[MODIFY]` | `app/Http/Controllers/API/AppleAuthController.php` | Eliminar `base64_decode` en `L83-99`, eliminar lógica de creación/tokens en `L101-195`; delegar 100% en `AppleOAuthService` + `OAuthProvisioningService`; redirigir únicamente `?oauth_code=<opaco>` (0 Bearer tokens en URL). |
| `[MODIFY]` | `app/Http/Controllers/API/GoogleAuthController.php` | Eliminar aprovisionamiento duplicado (`L90-158`) y `?token=` en query (`L182-187`); verificar `email_verified === true`; delegar en `OAuthProvisioningService`; añadir `#[OA\Post('/api/auth/oauth/exchange')]` para el canje. |
| `[MODIFY]` | `routes/api/auth.php` | Registrar `POST /auth/oauth/exchange` con `throttle:login`. |
| `[MODIFY]` | `app/Services/Auth/AuthService.php` | En `attempt()` (`L34-43`) validar `$usuario->empresa && $usuario->empresa->activo` (rechazar `403` si empresa suspendida); misma validación en `app/Services/Auth/MfaChallengeService.php`. |
| `[MODIFY]` | `app/Http/Controllers/API/AuthController.php` | En `logout()` (`L164`) verificar `$token instanceof \Laravel\Sanctum\PersonalAccessToken` antes de llamar `->delete()` (evita crash con `TransientToken` SPA). |
| `[MODIFY]` | `database/seeders/RolesSeeder.php` | Definir constante `PLATFORM_ONLY_PERMISSIONS` (`crear/editar/eliminar-roles`, `crear/editar/eliminar-permisos`, `ver/crear/editar/eliminar-empresas`, `ver-compliance`, `aprobar-gdpr`, `ejecutar-retencion`, `ver-sistema-detalles`) asignada **exclusivamente** a `Super Administrador`; `Administrador` de tenant recibe únicamente permisos operativos de su empresa. |
| `[MODIFY]` | `app/Policies/RolPolicy.php`, `app/Policies/PermisoPolicy.php` | Restringir `create()`, `update()`, `delete()`, `forceDelete()` estrictamente a `$user->hasRole('Super Administrador')`. |
| `[MODIFY]` | `app/Services/RolUsuarioService.php`, `app/Services/UsuarioService.php` | En `asignar()`/`asignarRoles()`/`eliminar()`: (1) resolver usuario destino con `Usuario::where('empresa_id', $actor->empresa_id)->findOrFail($usuarioId)` (salvo `Super Administrador`); (2) lanzar `AuthorizationException` si `$rol->nombre === 'Super Administrador'` y el actor no es `Super Administrador`; (3) ejecutar `$usuario->clearPermissionCache()` inmediatamente tras la mutación. |
| `[MODIFY]` | `app/Http/Controllers/RolUsuarioController.php`, `app/Http/Controllers/API/UsuarioController.php` | Agregar `$this->authorize(...)` en `store()`, `destroy()` y `asignarRoles()`, pasando `$request->user()` como `$actor` al Service. |
| `[MODIFY]` | `routes/api/transporte.php` | Sacar `POST /v1/transport/tickets/verify-failed-booking` del grupo público (`L103-111`) hacia grupo `['auth:sanctum', 'permission:editar-rutas', 'throttle:payment_process']`. |
| `[MODIFY]` | `app/Services/TransportSelfServiceTicketService.php`, `app/Http/Requests/ChangeTripRequest.php` | Eliminar `$estadoCobro = 'confirmado'` (`L308`) y fallback `empresa_id = 1` (`L311`); exigir verificación vía interfaz `PaymentGatewayVerifierInterface` (o confirmación manual de staff autenticado con registro previo existente); remover `horas_minimas_anticipacion` de `ChangeTripRequest.php:25` (leer de `Configuracion`); eliminar `orWhere('id', $codigoBoleto)` (`L58`); exigir `$newTrip->empresa_id === $ticket->empresa_id` (`L102`); si `$diferencia > 0`, crear ticket con `estado => 'PendientePago', estado_pago => 'pendiente'`. |
| `[MODIFY]` | `app/Http/Controllers/API/TransportTripSeatController.php`, `app/Services/TransportSeatHoldingService.php`, `app/Http/Requests/ReleaseSeatRequest.php` | Eliminar `$validated['user_id']` (`L102,160`); usar `auth('sanctum')->id()`; hacer obligatorio `token_bloqueo` (o match autenticado) en `releaseSeat()` (`L325-336`, retornar `403` si falta prueba de propiedad); limitar `holdSeat()` a máx. 6 asientos activos por `(session_id|ip, horario_ruta_id)`. |
| `[MODIFY]` | `app/Http/Controllers/API/TenantSubscriptionController.php`, `app/Http/Middleware/EnforceTenantPlanLimits.php` | Eliminar lectura del header `X-Senselab-Tenant-Id` (`L119-123`); eliminar bypass Enterprise (`L27-28, L443-464`) retornando `503` cuando `!$stripe` fuera de `local`/`testing`; actualizar a `'active'` solo cuando `$stripeSub->status === 'active'` o desde webhook firmado; exigir `STRIPE_WEBHOOK_SECRET` en todo entorno no-`local`/`testing`; usar `Subscription::withoutGlobalScopes()` en `handleStripeWebhook()`; verificar `$subscription->status === 'active'` en `EnforceTenantPlanLimits.php:59` y `Cache::lock` atómico en cuotas IA. |
| `[MODIFY]` | `config/l5-swagger.php` | En `L79-84` configurar `'api' => env('APP_ENV') === 'production' ? ['auth:sanctum'] : []` y `'docs' => env('APP_ENV') === 'production' ? ['auth:sanctum'] : []` (cierra `FASE 17.1`). |

#### Plan de Verificación Automatizada (FASE 44)
- `[NEW]` `tests/Feature/Security/AuthAndOAuthHardeningTest.php`:
  1. `POST /api/apple/callback` con JWT sin firma / algoritmo `none` / `aud` erróneo / `exp` expirado → **401/redirect error**, 0 tokens creados.
  2. `GET /api/google/redirect?redirect_origin=https://evil.example` → **422** (no redirige a dominio externo).
  3. Intercambio `POST /api/auth/oauth/exchange` con código válido retorna `{ mfa_required: true }` si el usuario tiene MFA activo; segundo intento con el mismo código retorna **401** (single-use).
  4. Login de usuario cuya empresa tiene `activo = false` retorna **403**.
- `[NEW]` `tests/Feature/Security/RbacPrivilegeEscalationTest.php`:
  1. Tenant `Administrador` recibe **403** en `POST /api/permisos`, `PUT /api/roles/1`, `POST /api/usuarios/{id}/roles` (con `Super Administrador` o usuario de Tenant B).
  2. Revocar rol de usuario invalida acceso inmediatamente en el siguiente request (sin esperar 3,600 s).
- `[NEW]` `tests/Feature/Security/TransportFraudAndBillingHardeningTest.php`:
  1. `verify-failed-booking` sin token → **401**; `change-trip` hacia viaje de otra empresa → **403/404**; `change-trip` con tarifa mayor deja `estado = PendientePago`.
  2. `release-seat` sin `token_bloqueo` ni dueño autenticado → **403/422**; 7º `hold-seat` de la misma sesión → **429/422**.
  3. `GET /api/v5/tenant/billing` con `X-Senselab-Tenant-Id: sl_tenant_000001` ignora el header y retorna solo datos del usuario autenticado; `upgradeSubscription` sin Stripe en `APP_ENV=staging` retorna **503**.

---

### 🔴 FASE 45 — Cierre Multi-Tenancy (Regla 1), SSRF Cero-Bypass y Perímetro Caddy/Cloudflare (`16 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | `app/Traits/BelongsToTenant.php` | Reescribir `bootBelongsToTenant()` (`L9-30`): (1) `$builder->where($builder->qualifyColumn('empresa_id'), $tenantId)`; (2) `elseif (!app()->runningInConsole()) { $builder->whereRaw('1 = 0'); }`; (3) en `creating`: sobrescribir siempre `$model->setAttribute('empresa_id', $tenantId)` cuando `$tenantId !== null`, lanzar `MultiTenancyException` si queda vacío; (4) en `updating`: si `$model->isDirty('empresa_id') && $model->getOriginal('empresa_id') !== null`, lanzar `MultiTenancyException`. |
| `[MODIFY]` | **23 FormRequests verificados** (`StoreAlmacenRequest`, `StoreClienteRequest`, `StoreCuentaBancariaRequest`, `StoreDeclaracionTributariaRequest`, `StoreMensajeHaciendaRequest`, `StoreMovimientoBancarioRequest`, `StoreOrdenCompraRequest`, `StorePlanillaCcssRequest`, `StoreProductoRequest`, `StoreProveedorRequest`, `StoreRetencionImpuestoRequest`, `StoreSucursalRequest`, `StoreUrlShortenerRequest`, `StoreVentaRequest`, `StoreZonaGeograficaRequest`, `StoreHaciendaComprobanteRequest`, `UpdateCuentaBancariaRequest`, `UpdateDeclaracionTributariaRequest`, `UpdateMensajeHaciendaRequest`, `UpdateMovimientoBancarioRequest`, `UpdatePlanillaCcssRequest`, `UpdateRetencionImpuestoRequest`, `UpdateZonaGeograficaRequest`) | Eliminar regla `'empresa_id' => ...` de `rules()` y agregar `Rule::exists(...)->where('empresa_id', $this->user()->empresa_id)` en todas las claves foráneas de negocio (`cliente_id`, `producto_id`, `almacen_id`, `proveedor_id`, `sucursal_id`, `cuenta_bancaria_id`, etc.) para eliminar oráculos de existencia cross-tenant. |
| `[MODIFY]` | **55 modelos `BelongsToTenant`** | Retirar `'empresa_id'` de `$fillable` (manteniendo asignación automática desde `BelongsToTenant` y `forceFill()` en factories/seeders CLI). |
| `[MODIFY]` | `app/Multitenancy/TenantFinder/HeaderSubdomainTenantFinder.php`, `app/Http/Middleware/AuthenticateApiKey.php` | Filtrar `->where('activo', true)` + caché 60 s en `locateTenant()`; envolver `AuthenticateApiKey::handle()` en `try { return $next($request); } finally { Empresa::forgetCurrent(); }`. |
| `[NEW]` | `app/Services/Http/SafeWebhookHttpClient.php` | Cliente HTTP centralizado para webhooks: (1) valida esquema (`https` en prod), puerto allowlist (`[443]` en prod / `[80, 443]` en dev); (2) resuelve **todos** los registros `DNS_A` y `DNS_AAAA` y rechaza si **cualquier** IP falla `FILTER_FLAG_NO_PRIV_RANGE \| FILTER_FLAG_NO_RES_RANGE` o pertenece a `100.64.0.0/10`, `fc00::/7`, `fe80::/10`, `::ffff:0:0/96`; (3) fija la IP validada vía `CURLOPT_RESOLVE` (inmune a DNS rebinding TOCTOU); (4) deshabilita redirects con `->withoutRedirecting()`; (5) nunca guarda cuerpos crudos de respuestas no-2xx en `webhook_logs`. |
| `[MODIFY]` | `app/Rules/ValidateWebhookUrlRule.php`, `app/Http/Requests/StoreTenantWebhookRequest.php`, `app/Http/Requests/UpdateTenantWebhookRequest.php`, `app/Jobs/DeliverWebhookJob.php`, `app/Services/WebhookService.php` | Unificar validación en `ValidateWebhookUrlRule` (corrigiendo máscara IPv6 `L270` y allowlist de puertos), aplicarla a `Store/UpdateTenantWebhookRequest`, y migrar `DeliverWebhookJob::handle()` y `WebhookService::probar()` a `SafeWebhookHttpClient`. |
| `[MODIFY]` | `app/Services/AI/GeminiService.php`, `app/Services/AI/OpenAIService.php`, `app/Services/AI/OCRService.php` | Eliminar `Http::get($url)` y `file_exists()`/`file_get_contents()` en `prepareImageData()` (`GeminiService:360-404`) y `prepareImageContent()` (`OpenAIService:321-360`); aceptar únicamente `UploadedFile` validado o rutas relativas confinadas dentro de `Storage::disk('private')` sin `..`; mover API key de Gemini desde query `?key=` a header `x-goog-api-key` (`L298,319,348`). |
| `[MODIFY]` | `docker/caddy/Caddyfile.production`, `app/Http/Middleware/TrustCloudflareProxy.php`, `app/Http/Middleware/ProtectMetricsEndpoint.php`, `app/Http/Controllers/API/TenantDomainController.php` | En `Caddyfile.production:93-115`: agregar bloqueo `@internal_only` (`/api/metrics*`, `/api/internal/*`), eliminar proxy a Vite `127.0.0.1:5173`, alinear `on_demand_tls.ask` al puerto/token real y añadir regla que borre `CF-Connecting-IP` si la IP remota no está en CIDRs oficiales de Cloudflare; guardar `ORIG_REMOTE_ADDR` antes de reescribir `REMOTE_ADDR` en `TrustCloudflareProxy` y verificarlo en `ProtectMetricsEndpoint`; hacer `CADDY_ASK_TOKEN` obligatorio (fail-closed `503`/`403`) en `TenantDomainController::caddyAsk()`. |
| `[MODIFY]` | `Dockerfile.frankenphp` | Hotfix inmediato (D2): añadir `adduser -D -u 1000 laravel` + `USER laravel`, quitar temporalmente `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` para operar estable en modo clásico hasta instalar `laravel/octane` en FASE 57. |

#### Plan de Verificación Automatizada (FASE 45)
- `[NEW]` `tests/Feature/Security/TenantSpoofingAndSsrfTest.php`:
  1. `POST /api/clientes`, `/api/productos`, `/api/almacenes` con `empresa_id = $empresaAjena->id` → registro creado pertenece a `$empresaPropia->id`.
  2. `PUT /api/cuentas-bancarias/{id}` intentando mutar `empresa_id` → rechazado / sin cambio en BD.
  3. `POST /api/v5/tenant/webhooks` con `http://169.254.169.254/latest/meta-data/`, `http://[::ffff:127.0.0.1]/`, `http://example.com:2019` → **422**.
  4. `SafeWebhookHttpClient` con `Http::fake()` devolviendo `307 Location: http://169.254.169.254/` → no sigue redirección y no guarda body interno.
  5. `OCRService` recibiendo `"/etc/passwd"` o `"http://169.254.169.254/"` → lanza `InvalidArgumentException`.
  6. `GET /api/metrics` con `CF-Connecting-IP: 127.0.0.1` y peer externo → **403**.

---

### 🔴 FASE 46 — Supply Chain (56 CVEs), Secretos, `.dockerignore` y Deploy Seguro (`12 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | `composer.json`, `composer.lock`, `package.json`, `pnpm-lock.yaml` | Actualizar `laravel/framework` (`>=12.74.0`) y `symfony/*` (`>=7.4.24`) cerrando **33 CVEs**; retirar `doctrine/annotations`; añadir `"ext-bcmath": "*"`, `"ext-openssl": "*"`, `"ext-dom": "*"`, `"ext-simplexml": "*"`, `"ext-libxml": "*"`, `"ext-pdo": "*"`, `"ext-mbstring": "*"` en `composer.json` `require`; eliminar `surge` de `package.json` `devDependencies` y retirar/actualizar override `"tar"` cerrando **23 CVEs pnpm**. |
| `[MODIFY]` | `.dockerignore`, `Dockerfile` | Bloquear en `.dockerignore`: `aws-pem/`, `*.pem`, `*.key`, `*.p12`, `*.pfx`, `.env`, `.env.*`, `!.env.example`, `production_credentials_to_change.txt`, `storage/app/certificates/`, `*.sql`, `*.pdf`, `scripts/purge_secrets.sh`, `.git/`, `tests/`, `docs/`. En `Dockerfile`: fijar tags con digest SHA, purgar `*-dev`/`git` en stage final, aplicar `chown root:laravel` + `chmod 755` al código fuente (solo `storage/` y `bootstrap/cache/` con escritura `laravel`). |
| `[MODIFY]` | `database/migrations/2026_06_15_000000_reset_admin_passwords.php`, `database/migrations/2026_06_16_000000_align_production_founder_emails.php`, `database/seeders/FoundersSeeder.php`, `docker/mysql/init.sql` | Neutralizar ambas migraciones convirtiendo `up()` en no-op documentado (preservando nombres en tabla `migrations` para producción) y creando `[NEW]` `app/Console/Commands/AdminResetPasswordCommand.php` interactivo/env; eliminar líneas `echo` de contraseñas en `FoundersSeeder.php:212,216`; sustituir password literal en `docker/mysql/init.sql:8` por env var / script de entrypoint. |
| `[DELETE]` / `[NEW]` | `.env.testing` → `.env.testing.example`; `.env.docker` → `.env.docker.example` | Sacar archivos con credenciales del tracking Git (`git rm --cached`) y actualizar workflows CI para copiar `.env.testing.example` inyectando `APP_KEY` efímero en runner. |
| `[MODIFY]` | `.github/workflows/*.yml` (9 archivos), `[NEW]` `.github/dependabot.yml`, `scripts/deploy.sh`, `scripts/deploy_gemini_key.sh` | Excluir `.env`, `storage/app/certificates/**` y `storage/app/public/**` en `deploy-production.yml` y `deploy-staging.yml` (ideal: deploy de imagen inmutable por SHA); eliminar job de deploy duplicado en `ci-cd.yml:168-188`; fijar **todas** las actions (incl. `aquasecurity/trivy-action`) a commit SHA de 40 chars; añadir `permissions: contents: read` top-level; corregir `NODE_VERSION: '20'` y dominio `api.scisenselab.com`; agregar jobs `pnpm audit --audit-level=high`, `gitleaks` y `trivy image`; en `scripts/deploy.sh:78` abortar con `exit 1` si fallan los tests; en `scripts/deploy_gemini_key.sh` usar `StrictHostKeyChecking=yes` y `stdin` seguro sin `sed` ni `echo` del prefijo. |

#### Comandos de Verificación Obligatorios (FASE 46)
```bash
composer audit --locked --format=plain        # Esperado: 0 advisories
pnpm audit --audit-level=moderate             # Esperado: 0 vulnerabilities
docker build -f Dockerfile.frankenphp -t senselab-audit:check .
docker run --rm --entrypoint sh senselab-audit:check -c 'whoami && find /app -maxdepth 3 \( -name "*.pem" -o -name "*.p12" -o -name ".env" \)'
# Esperado: laravel (no root) y 0 archivos encontrados
```

---

## 4. Plan Técnico Detallado — Bloque 2: Release `v5.8.0` (`FASES 47–50` · ~90 h)

### 🔴 FASE 47 — Rescate Integral de Facturación Electrónica Hacienda v4.4 y XAdES-EPES (`30 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[NEW]` | `resources/schemas/hacienda/v4.4/*.xsd` (8 archivos oficiales DGT v4.4: `FacturaElectronica_V4.4.xsd`, `NotaDebitoElectronica_V4.4.xsd`, `NotaCreditoElectronica_V4.4.xsd`, `TiqueteElectronico_V4.4.xsd`, `FacturaElectronicaCompra_V4.4.xsd`, `FacturaElectronicaExportacion_V4.4.xsd`, `ReciboElectronicoPago_V4.4.xsd`, `MensajeReceptor_V4.4.xsd`) | Vendoring de los esquemas XSD oficiales v4.4 de Hacienda para validación local determinista `$doc->schemaValidate()` previa a la firma digital. |
| `[MODIFY]` | `app/Services/Hacienda/ClaveNumericaGenerator.php` | Cambiar `PAIS_COSTA_RICA = '506'`, `LONGITUD_PAIS = 3`, `LONGITUD_FECHA = 6`, `formatearFecha()` → `$fecha->format('dmy')`; actualizar offsets en `validar()` y `extraerInformacion()` (`substr($clave, 0, 3) === '506'`, fecha en `substr($clave, 3, 6)`). |
| `[MODIFY]` | `app/Services/Hacienda/Xml/XadesEpesSigner.php`, `config/hacienda.php` | (1) Capturar `$this->signingTime = Carbon::now('America/Costa_Rica')->toIso8601String()` **una sola vez** al iniciar `sign()`; (2) construir y adjuntar el nodo `<ds:Signature>` completo (incluyendo el mismo `DOMElement` `SignedProperties` y `<ds:KeyInfo Id="...">`) dentro de `$this->doc` **antes** de calcular digests C14N de `SignedProperties`, `KeyInfo` y `SignedInfo` in-tree; (3) actualizar `DEFAULT_POLICY_URL` a resolución vigente `MH-DGT-RES-0027-2024` y `DEFAULT_POLICY_HASH` al Base64 real de 32 bytes crudos (44 chars) en `config/hacienda.php:50-59`; (4) usar `gmp_strval(gmp_init($certInfo['serialNumberHex'], 16), 10)` (fallback `bcmath`) para `<ds:X509SerialNumber>`; (5) reescribir `escapeRdn()` con `strtr()` sin doble escape; (6) pasar `LIBXML_NONET` en `loadXML()` y limpiar `$this->privateKey` en `finally`. |
| `[MODIFY]` | `app/Services/Hacienda/Xml/FirmaDigitalService.php` | (1) Implementar `convertirP12Legacy()` real con `proc_open(['openssl', 'pkcs12', '-legacy', '-in', $tmpIn, '-nodes', '-passin', 'fd:3'], ...)` pasando el PIN por pipe descriptor (nunca CLI args); (2) corregir `$certs['key']` → `$certs['pkey']`; (3) exigir `int $empresaId` explícito en `firmar()` (`where('empresa_id', $empresaId)`); (4) en `verificarFirma()` configurar `$objDSig->idKeys = ['Id', 'ID']`, extraer el certificado del propio `<ds:X509Certificate>` y **ejecutar `$objDSig->validateReference()`**; (5) pasar `LIBXML_NONET` en todos los `loadXML()` y eliminar fallback base64 en texto plano tras migración de PINs; limpiar clave en `finally`. |
| `[MODIFY]` | `app/Services/Hacienda/Xml/XmlComprobanteBuilder.php` | (1) Mover `<ProveedorSistemas>` a posición #2 inmediatamente tras `<Clave>` leyendo `config('hacienda.proveedor_sistemas_cedula')`; (2) corregir etiquetas `<TarifaExonerada>`, `<RegistroFiscal8707>` y `<TotalMontoImpuesto>` (restando `exoneracion_monto`); (3) añadir constructores para tipos `08` (FEC), `09` (FEE) y **`10` (REP)**; (4) invocar `$comprobante->loadMissing(['empresa', 'lineasDetalle.impuestos', 'lineasDetalle.descuentos', 'lineasDetalle.codigosComerciales', 'lineasDetalle.detalleSurtido.impuestos', 'mediosPago', 'informacionReferencia', 'otrosCargos'])` al inicio de `build()`; (5) migrar toda acumulación `(float)` a `bcmath` escala 5; (6) usar `createTextNode()` uniformemente; (7) invocar `$this->validarContraXsd($this->doc, $comprobante->tipo_documento)` antes de retornar el XML. |
| `[NEW]` | `database/migrations/2026_12_11_000001_harden_fe_oauth_tokens_and_consolidate_fe.php` | (1) Añadir `empresa_id` (FK `RESTRICT`) e índice `(empresa_id, ambiente, activo)` a `fe_oauth_tokens`; (2) añadir `venta_id` nullable (FK `RESTRICT`) + backfill vía `ventas.clave_numerica_hacienda = comprobantes_electronicos_fe.clave` en `comprobantes_electronicos_fe`; (3) migrar historial útil de `hacienda_comprobantes` a `comprobantes_electronicos_fe`. |
| `[MODIFY]` | `app/Models/FeOAuthToken.php`, `app/Services/Hacienda/OAuthTokenManager.php`, `app/Services/Hacienda/HaciendaApiClient.php` | Añadir `BelongsToTenant` y casts `'encrypted'` (`access_token`, `refresh_token`) a `FeOAuthToken`; corregir `scopeUltimoValido(): Builder` (quitar `->first()`); cambiar `getProximoExpirarAttribute()` a `diffInSeconds <= 45`; exigir `int $empresaId` en `OAuthTokenManager` y envolver refresh en `Cache::lock("hacienda:oauth:{$empresaId}:{$ambiente}", 15)`; preservar `$this->empresaId` en `HaciendaApiClient::setAmbiente()` (`L369`) y retirar `sleep()` síncrono (`L241`). |
| `[MODIFY]` | `app/Jobs/Hacienda/EnviarComprobanteJob.php`, `ConsultarEstadoComprobanteJob.php`, `ProcesarRespuestaHaciendaJob.php`, `app/Jobs/SyncHaciendaJob.php` | (1) Añadir `$this->onQueue('hacienda')`, `int $empresaId` explícito + `try/finally` de tenant y type-hint `\Throwable` en `failed()` en los 3 jobs `Hacienda/*`; (2) corregir `$comprobante->empresa->num_identificacion_dgt` en `EnviarComprobanteJob` y `SyncHaciendaJob`; (3) añadir `Cache::lock("fe:send:{$comprobanteId}", 120)` + `lockForUpdate()` en `EnviarComprobanteJob`; (4) en `ConsultarEstadoComprobanteJob` mapear `ind-estado` y `base64_decode($data['respuesta-xml'])`, persistir `$comprobante->update()` **antes** de despachar `ProcesarRespuestaHaciendaJob`, e incrementar `consultas_estado_count` usando `$this->release($backoff)` acotado por `retryUntil()` (fin del bucle infinito); (5) en `ProcesarRespuestaHaciendaJob` añadir `LIBXML_NONET \| LIBXML_NOCDATA`, guardar XML en ruta relativa `"hacienda/{$empresaId}/{$fecha}/{$clave}.xml"` en disco `'private'`, y reemplazar los stubs de `L217-260` por eventos `FacturaEmitidaEvent` / notificación real. |
| `[MODIFY]` | `app/Services/ConsecutivoFeService.php`, `app/Services/ComprobanteElectronicoService.php`, `[NEW]` `app/Services/Hacienda/HaciendaWorkflowService.php`, `[MODIFY]` `app/Http/Controllers/Api/V1/HaciendaController.php` | En `ConsecutivoFeService::obtenerSiguiente()` validar tope `9999999999` (auto-marcar `'Agotado'`) y bloquear `resetear()` por debajo del último emitido; eliminar `ComprobanteElectronicoService::generarConsecutivo()` (enrutar 100% por `ConsecutivoFeService::obtenerSiguiente()`); en `anular()` poner clave de 50 dígitos en `InformacionReferencia.Numero` + bloqueo idempotente anti-NC duplicada y corregir `clave`/`tipo_documento` en `L333-334`; delegar `HaciendaController` a `HaciendaWorkflowService` operando únicamente sobre `ComprobanteElectronicoFe` con `$this->authorize()` y retiro de `hacienda_comprobantes`. |

#### Plan de Verificación Automatizada (FASE 47)
- `[NEW]` `tests/Unit/Services/Hacienda/HaciendaV44XsdComplianceTest.php`: construye XMLs para tipos `01, 02, 03, 04, 08, 09, 10` con exoneraciones, descuentos, surtidos y otros cargos → **todos pasan `$doc->schemaValidate()` oficial v4.4** y `XadesEpesSigner` + `FirmaDigitalService::verificarFirma()` (con `validateReference() === true`), más test negativo modificando 1 byte del `<TotalComprobante>` tras firmar → `verificarFirma() === false`.
- `[NEW]` `tests/Feature/Hacienda/HaciendaPipelineHardeningTest.php`: verifica clave `506` + `dmy`, aislamiento multi-tenant de `FeOAuthToken` sin cache-miss storm, `ConsultarEstadoComprobanteJob` con `ind-estado`/`respuesta-xml` sin bucle infinito y consecutivos sin colisión.

---

### 🔴 FASE 48 — Migración Maestra BD: Precisión CRC `18,2`, FKs `RESTRICT` y Traits Core (`22 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[NEW]` | `database/migrations/2026_12_11_000002_widen_monetary_and_tax_precision.php` | Amplía las 20 columnas `decimal(10,2)` y 5 `decimal(12,2)` monetarias a **`decimal(18,2)`** (`ventas.*`, `detalle_asientos.debe/haber`, `pagos.monto` + default `'CRC'`, `pagos_nomina.*`, `tiquetes_detalle.*`, `asientos_bloqueos_temporales.monto_pago`, `rutas.tarifa_base`, `ruta_tarifas_tramos.precio_*`, `deducciones_legales.monto_fijo`, `reservas.monto_total`) y las 6 columnas `decimal(4,2)` de impuestos/exoneraciones en `fe_*` a **`decimal(5,2)`**. |
| `[NEW]` | `database/migrations/2026_12_11_000003_enforce_fiscal_restrict_fks_and_missing_indexes.php` | Convierte a `ON DELETE RESTRICT` las 35+ FKs fiscales, contables, bancarias, de planilla, inventario, `auditoria_actividades` y `gdpr_deletion_requests.user_id`; añade las 7 FKs+índices en `pagos` y 4 FKs+índices en `pagos_nomina` + índice `etiquetas.empresa_id`; elimina la FK duplicada contradictoria `cuentas_contables_ibfk_2` y añade columna generada + `UNIQUE(empresa_id, active_codigo)` en `cuentas_contables`; añade timestamps `creado_en`/`actualizado_en` a `modelos_buses` (`DT-1`); añade `activo`/`eliminado` a `configuraciones` (o limpia el modelo). |
| `[NEW]` | `database/migrations/2026_12_11_000004_fix_soft_delete_unique_indexes_and_seat_lock.php` | Reemplaza `unique_horario_asiento` en `tiquetes_detalle` por índice único parcial (MySQL 8: columna generada `STORED` `active_seat_lock`; PostgreSQL: `CREATE UNIQUE INDEX ... WHERE eliminado = false AND estado NOT IN ('Cancelado','Cambiado','Reembolsado')`; SQLite: índice parcial `WHERE` soportado nativamente en SQLite 3.8+!); aplica mismo patrón de unicidad activa a `usuarios(active_email)`, `url_shorter_db(empresa_id, active_slug)`, `productos(empresa_id, active_codigo)` y `ruta_paradas(ruta_id, active_orden)`. |
| `[MODIFY]` | `config/database.php`, `docker/mysql/my.cnf` | En `config/database.php:75-80,92`: usar spread condicional `...(env('DB_READ_WRITE_SPLIT', false) ? ['read' => ..., 'write' => ...] : [])` (evitando 2× PDO por worker) y `'engine' => 'InnoDB'`; en `docker/mysql/my.cnf:16` fijar `innodb_flush_log_at_trx_commit = 1` y retirar directivas deprecadas (`expire_logs_days`, `default-authentication-plugin`). |
| `[MODIFY]` | `database/migrations/2025_11_24_120000_add_foreign_keys_and_missing_indexes.php`, `2026_04_07_000000_hacienda_v44_compliance_full.php`, `2025_11_24_065646_add_composite_indexes_for_performance_optimization.php` | Corregir `dropForeign($constraintName)` sin array en `2025_11_24_120000:101`, reemplazar `DATABASE()`/backticks por introspección portable `Schema::getForeignKeys()` (compatible MySQL 8 + PostgreSQL 16) y excluir filas `WHERE empresa_id IS NULL` del chequeo de huérfanos; quitar shrink destructivo `50 → 29` en `2026_04_07:384-391`; eliminar los 3 índices redundantes en `2025_11_24_065646`. |
| `[MODIFY]` | `app/Traits/HasCustomSoftDeletes.php`, `app/Traits/HasAuditFields.php`, `app/Traits/HasActiveScope.php`, `app/Models/AuditoriaActividad.php` | Reescribir `HasCustomSoftDeletes` como `CustomSoftDeletingScope` registrando macro `onDelete()` (bulk `where()->delete()` pasa a soft-delete real), `withTrashed()`/`onlyTrashed()`/`restore()` encadenables en Builder, persistencia real de `deleted_by`, y `restore()` restableciendo `activo = true` y `$this->exists = true`. En `HasAuditFields`: eliminar doble `json_encode()` (`L146-147`), filtrar `creado_en`/`actualizado_en`, ampliar `$camposSensibles` y eliminar fallback `empresa_id ?? 1` en `AuditoriaActividad::registrar()`. En `HasActiveScope`: soportar `$this->getActiveColumn()` (`'activo'` por defecto, `'activa'` en los 3 modelos femeninos). |
| `[MODIFY]` / `[DELETE]` / `[NEW]` | Modelos y Factories (`Configuracion`, `BusUnidad`, `Reserva`, `ModeloBus`, 8 modelos `HasActiveScope`, 11 modelos sin `HasCustomSoftDeletes`, 4 pivotes `Usuario`/`Rol`/`Permiso`, 6 modelos con `eliminado` en `$fillable`; `[DELETE]` `UsuarioRol.php`, `UserFactory.php`; `[NEW]` 15 factories faltantes) | Corregir 100% de desajustes detectados en Apéndice B de la Auditoría Maestra. |

#### Plan de Verificación Automatizada (FASE 48)
- `[NEW]` `tests/Feature/Database/SchemaIntegrityHardeningTest.php` (ejecutado contra MySQL 8, PostgreSQL 16 y SQLite):
  1. Inserción de `Venta` y `DetalleAsiento` de **₡250,000,000.00** y `FeLineaImpuesto` con `exoneracion_porcentaje = 100.00` sin error `1264`.
  2. `DB::table('empresas')->where('id', $id)->delete()` teniendo ventas/facturas falla con violación FK `RESTRICT`.
  3. `Producto::where('id', $p->id)->delete()` preserva fila con `eliminado = true` (no hard-delete); `$p->restore()` restaura `eliminado = false`, `activo = true`, `$p->exists === true`.
  4. `TiqueteDetalle` marcado `'Cancelado'` o `'Cambiado'` permite vender nuevamente el mismo `(horario_ruta_id, asiento_numero)`.
  5. `Configuracion::obtenerPorClave()` y las 4 relaciones `withTimestamps('creado_en', 'actualizado_en')` operan sin error SQL.

---

### 🔴 FASE 49 — Integridad Contable, CxC/CxP, Declaraciones D-104/D-151 y Bancos (`22 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | `app/Services/PagoService.php`, `app/Services/PagoCuentaCobrarService.php`, `app/Services/PagoCuentaPagarService.php`, `app/Services/CuentaPorCobrarService.php`, `app/Services/CuentaPorPagarService.php` | En los 3 servicios de pagos: adquirir `lockForUpdate()` sobre `CuentaPorCobrar`/`CuentaPorPagar` (y sobre `Pago` en `actualizar`/`eliminar`) dentro de `DB::transaction()`; validar en `bcmath` `bccomp($monto, '0', 2) > 0` y `bccomp($monto, $pendienteActual, 2) <= 0`; actualizar atómicamente `monto_pagado`, **`monto_pendiente = bcsub($montoOriginal, $nuevoPagado, 2)`** y `estado` (revirtiendo a `'Pendiente'`/`'Vencida'` si `$nuevoPagado == '0.00'`); validar idempotencia al eliminar; disparar `PagoRecibidoEvent` en `DB::afterCommit()`; en `CuentaPorCobrarService`/`CuentaPorPagarService::actualizar()` ignorar mutaciones directas de `monto_original`/`monto_pagado`/`monto_pendiente`. |
| `[NEW]` / `[MODIFY]` | `database/migrations/2026_12_11_000005_create_secuencias_contables_table.php`, `app/Services/AsientoContableService.php` | Crear tabla `secuencias_contables(empresa_id, anio, ultimo_numero, UNIQUE(empresa_id, anio))`; en `AsientoContableService`: exigir `int $empresaId` no-nulo, bloquear fila de secuencia con `lockForUpdate()` usando el año de `fecha_asiento`, strip `'estado'` de payloads de `crear()`/`actualizar()`, validar ≥ 2 líneas + cuentas hoja del tenant + `bccomp($debe, $haber, 2) === 0` recomputado desde `detalles` bajo `lockForUpdate()` en `mayorizar()`, bloquear `actualizar()`/`eliminar()` en asientos `'Mayorizado'` o períodos cerrados, e implementar `reversar(AsientoContable $asiento): AsientoContable`. |
| `[MODIFY]` | `app/Services/TaxReportingService.php` | (1) D-104 débito exclusivamente desde `ComprobanteElectronicoFe` (`estado = 'aceptado'`) incluyendo Notas de Crédito (`tipo_documento = '03'`) restando débito sin clamp a `0.00`; (2) D-104 crédito exclusivamente desde `ComprobanteRecibidoElectronico` aceptados respetando `condicion_impuesto` y crédito parcial (retirar `OrdenCompra` del crédito IVA); (3) convertir toda moneda `!= 'CRC'` multiplicando por `tipo_cambio` vía `bcmul(..., 5)`; (4) separar buckets `exento`, `exonerado`, `no_sujeto`, `exportacion` y arrastrar `saldo_a_favor` del período previo; (5) bloquear `guardarBorrador()` si ya existe declaración `'presentada'`/`'pagada'`; (6) en D-151 excluir comprobantes electrónicos según DGT-R-071-2019, aplicar umbral ₡50,000 a servicios (`SP`,`A`,`M`,`I`), usar `bcadd()` y prefijar `'` en celdas CSV que inicien con `=`, `+`, `-`, `@`, `\t`, `\r`. |
| `[NEW]` / `[MODIFY]` | `database/migrations/2026_12_11_000006_create_extractos_bancarios_lineas_table.php`, `app/Models/ExtractoBancarioLinea.php`, `app/Services/ConciliacionBancariaService.php` | Separar líneas del extracto bancario CSV en `extractos_bancarios_lineas` con hash único `(cuenta_bancaria_id, fecha, tipo, monto, ref_50, line_seq)` (eliminando auto-conciliación); reescribir `normalizarMonto()` reconociendo `,dd$` sin punto de miles (`"1250,50"` → `'1250.50'`) y `normalizarFecha()` parseando `d/m/Y H:i:s` antes de `Carbon::parse()`; exigir coincidencia de dirección (`credito`/`debito`) en Pase 1; comparar tolerancias con `bccomp(bcsub(...))`; adquirir `lockForUpdate()` sobre cuenta y candidatos; calcular saldo libros histórico a `periodo_fin`; verificar `AsientoContable::where('empresa_id', $empresaId)->findOrFail($asientoContableId)` en `conciliarManual()`. |

#### Plan de Verificación Automatizada (FASE 49)
- `[NEW]` `tests/Feature/Finance/FinancialIntegrityHardeningTest.php`: cobertura estricta de pagos parciales/totales/reversados (`monto_pendiente` exacto), rechazo de sobrepago (`422`), inmutabilidad de asiento `Mayorizado` (`409`) y `reversar()`, D-104 multicurrency USD→CRC sin crédito de OCs, neutralización CSV D-151 y conciliación bancaria con `"1250,50"` y `"09/12/2026 14:30"`.

---

### 🔴 FASE 50 — Orquestación Atómica de Inventario, Compras B2B, Ventas y Saldos Bancarios (`16 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | `app/Services/EntradaInventarioService.php`, `app/Services/SalidaInventarioService.php` | Bloquear encabezado (`EntradaInventario`/`SalidaInventario`) con `lockForUpdate()` dentro de `DB::transaction()`; exigir `in_array(strtolower($estado), ['pendiente', 'borrador'], true)`; bloquear `actualizar()`/`eliminar()` en estado `'Procesada'`; ordenar `$detalles` por `producto_id` antes de bloquear `InventarioProducto`; validar `cantidad > 0` y `costo_unitario >= 0`; almacenar `costo_promedio` a 4 decimales en `bcmath`; añadir `->where('empresa_id', $entrada->empresa_id)` en `Producto::withoutGlobalScopes()->update()` (`L180-182`); despachar `InventarioBajoEvent` en `DB::afterCommit()`. |
| `[MODIFY]` | `app/Services/OrdenCompraService.php` | Bloquear `OrdenCompra` e `InventarioProducto` (ordenados por `producto_id`) con `lockForUpdate()` en `recibir()`; agrupar y sumar ítems duplicados por `producto_id` validando `cantidad_recibida > 0` y `<= pendiente`; añadir `->where('empresa_id', $empresaId)` en `L741-743`; migrar `crear()` y `obtenerKardexProducto()` a `bcmath`; exigir cuenta contable de IVA explícita (no capitalizar IVA en inventario), usar estado `'Mayorizado'`, inicializar replay de Kardex en `'0.0000'` y ponderar costo por stock entre almacenes; bloquear secuencia de número de orden. |
| `[MODIFY]` | `app/Services/VentaService.php` | Corregir `$venta->cliente->numero_identificacion` (`L107`), `estado_venta` y `monto_total_venta` en `generarReportePdf()` (`L253-265`); eliminar cédula ficticia `'310112345678'` (`L93`); agregar cantidades por `producto_id`, bloquear `InventarioProducto` ordenados y verificar `bccomp($stock, $qty, 4) >= 0` **bajo el lock**; calcular subtotales/descuentos/IVA en `bcmath`; orquestar atómicamente `SalidaInventario`, `CuentaPorCobrar` (crédito), `AsientoContable` y `ComprobanteElectronicoFe` completo con `FeLineaDetalle` + `ConsecutivoFeService::obtenerSiguiente()`, despachando `EnviarComprobanteJob` vía `DB::afterCommit()`; implementar `anular()` idempotente (bajo `lockForUpdate()` sobre `Venta`) revirtiendo inventario, cancelando CxC, posteando contra-asiento y emitiendo NC tipo `03`. |
| `[MODIFY]` | `app/Services/MovimientoBancarioService.php`, `app/Http/Controllers/API/EmpresaController.php` | Añadir `lockForUpdate()` sobre `CuentaBancaria` + aritmética `bcmath` en `MovimientoBancarioService::crear/actualizar/eliminar`; restringir `EmpresaController::index()` (`L98`) a `where('id', $request->user()->empresa_id)` salvo `Super Administrador`. |

#### Plan de Verificación Automatizada (FASE 50)
- `[NEW]` `tests/Feature/Inventory/AtomicOperationsHardeningTest.php`: verifica que (1) `procesar()` repetido o sobre `'Cancelada'` lanza `409`, (2) `OrdenCompraService::recibir()` con `producto_id` duplicado en `items` rechaza sobre-recepción con `422`, (3) `VentaService::crear()` rechaza stock insuficiente bajo lock y genera `SalidaInventario` + `CxC` + `Asiento` + `ComprobanteElectronicoFe` con líneas, (4) `VentaService::anular()` restaura stock y crea NC `03` idempotentemente, (5) `VentaService::generarReportePdf()` produce PDF con montos reales, (6) `GET /api/empresas` como tenant admin retorna solo 1 empresa.

---

## 5. Plan Técnico Detallado — Bloque 3: Release `v5.9.0` (`FASES 51–54` · ~78 h)

### 🔴 FASE 51 — Colas Multi-Tenant, Redis Dual, Caché Seguro y Rate Limiting Post-Auth (`22 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | Todos los **10 Jobs** en `app/Jobs/` (`CleanCacheJob`, `DeliverWebhookJob`, `DispatchScheduledReportsJob`, `GeneratePdfReportJob`, `ProcessImportJob`, `SendEmailJob`, `SyncHaciendaJob`, `Hacienda/EnviarComprobanteJob`, `Hacienda/ConsultarEstadoComprobanteJob`, `Hacienda/ProcesarRespuestaHaciendaJob`) + `app/Listeners/DispatchWebhookListener.php` | Implementar `Spatie\Multitenancy\Jobs\NotTenantAware` en los 7 jobs globales/con `$empresaId` explícito y binding explícito `Empresa::find($this->empresaId)?->makeCurrent()` + `try/finally { Empresa::forgetCurrent(); }` en los 3 `Hacienda/*Job`; añadir `$maxExceptions`, `$backoff` y `failed(\Throwable)` en los faltantes; refactorizar `DispatchScheduledReportsJob` a fan-out de `[NEW]` `app/Jobs/SendSingleScheduledReportJob.php`; reescribir `ProcessImportJob` usando `SplFileObject`/`fgetcsv()` en chunks de 500 filas + idempotencia + disco compartido; marcar `DispatchWebhookListener` como `ShouldQueue` (`$afterCommit = true`). |
| `[MODIFY]` | `config/queue.php`, `docker-compose.yml`, `docker-compose.staging.yml`, `docker/redis/redis.conf`, `[NEW]` `docker/redis/redis-queue.conf` | Fijar `'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 660)` y `'after_commit' => true` en `config/queue.php:43-44,71-73`; dividir Redis en 2 servicios (`redis-cache` con `allkeys-lru` + `requirepass` y `redis-queue` con **`noeviction` + AOF + `requirepass`**, sin exponer puerto `6379` al host en staging/prod); cambiar `CACHE_DRIVER=redis` → `CACHE_STORE=redis` en `docker-compose.yml:50` y `docker-compose.staging.yml:24`; añadir `queue-fast` (`hacienda,webhooks,emails,default`), `queue-heavy` (`reports,imports,maintenance`, `--timeout=600`) y `scheduler` a `docker-compose.staging.yml`. |
| `[MODIFY]` | `app/Traits/HasCacheableQueries.php`, `app/Services/PermissionService.php`, `app/Observers/ProductoObserver.php`, `app/Observers/PermisoObserver.php`, `app/Observers/RolObserver.php`, `app/Services/ReportingService.php`, `app/Services/DashboardService.php`, `app/Console/Commands/CacheWarmupCommand.php`, `app/Services/ReportExportService.php` | En `HasCacheableQueries::getTenantId()` (`L38-47`) resolver `auth('sanctum')->user()?->empresa_id ?? app(config('multitenancy.current_tenant_container_key'))?->getKey()` y **no cachear si retorna `null`/`0`**; añadir rol/sucursal + whitelist+`ksort()` de parámetros y almacenar arrays/DTOs (no `JsonResponse`); reemplazar los 3 `Cache::flush()` (`PermissionService:133`, `ProductoObserver:96`, `CleanCacheJob:73`) por un contador de versión por tenant (`tenant:{id}:ns:{namespace}:v`); en `ProductoObserver` usar `$producto->empresa_id`; en `PermisoObserver` limpiar caché de todos los `Usuario` del rol por chunks; unificar invalidación por versión en `ReportingService` y `DashboardService`; eliminar el warmup muerto de 40,000 claves `catalog:*` en `CacheWarmupCommand.php:219-238`; en `ReportExportService.php:99-103` nombrar `"exports/empresa_{$empresaId}/reporte_{$tipo}_{$uuid}.{$ext}"` en disco compartido (`private`/S3). |
| `[MODIFY]` / `[DELETE]` | `bootstrap/app.php`, `app/Http/Middleware/ETagMiddleware.php`, `app/Services/RateLimitingService.php`, `app/Services/Hacienda/RateLimiter.php`, `routes/console.php`, `app/Console/Commands/TenantMigrateAllCommand.php`, `[DELETE]` `app/Http/Middleware/ThrottleApiRequests.php`, `[DELETE]` `app/Http/Middleware/ThrottleRequestsWithRetryAfter.php` (o mover a post-auth) | Retirar `ThrottleRequestsWithRetryAfter` de global pre-auth (`bootstrap/app.php:110`), retirar `ThrottleApiRequests` (código muerto) y consolidar limitadores nombrados de Laravel (`RateLimiter::for('api'|'login'|'reports'|'imports'|'hacienda'|'ai'|'oauth'|'gdpr')` basados en Lua atómico en Redis, eliminando race `TTL = -1` y regex `'/'`), aplicándolos a las 35 rutas hoy sin throttle; en `app/Services/Hacienda/RateLimiter.php` reemplazar `usleep()` por job middleware `Redis::throttle('hacienda')->allow(8)->every(1)`; mover `ETagMiddleware` después de `SecurityHeaders` y `SunsetMonitorMiddleware` en `bootstrap/app.php:126-133` y añadir `Vary: Authorization, X-Empresa-Id, Origin`; añadir `->onOneServer()` a todas las tareas de `routes/console.php`; añadir guardia anti-corrupción en `TenantMigrateAllCommand` cuando `SwitchTenantDatabaseTask` no está activo; retirar `FixModelTimestamps` e `InstallSecurityFeatures` fuera de `local`. |

#### Plan de Verificación Automatizada (FASE 51)
- `[NEW]` `tests/Feature/Infrastructure/QueuesCacheAndRateLimitTest.php`: verifica (1) ejecución de los 10 jobs bajo `queues_are_tenant_aware_by_default = true`, (2) 0 envenenamiento `tenant_0:*` con `auth.apikey`, (3) `0` llamadas `Cache::flush()` en `app/`, (4) nombres de archivo aislados por `empresa_id` + UUID en `ReportExportService`, (5) cabeceras `SecurityHeaders` intactas en `304 Not Modified`, (6) usuarios autenticados no caen en bucket guest 30 req/min.

---

### 🟠 FASE 52 — Cero Rutas Rotas, Contratos OpenAPI/TS 0-Ghost y Estandarización REST (`18 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | `routes/api/nomina.php`, `routes/api/fe.php`, `routes/api/catalogos.php`, `routes/api/core.php`, `routes/api/configuracion.php`, `routes/api/ventas.php`, `routes/api/tenant.php`, `routes/api/auth.php` + 22 `apiResource` con parámetros mal singularizados | (1) Fijar `->parameters([...])` en `deducciones-legales` (`deduccionLegal`), `mensajes-hacienda` (`mensajeHacienda`), `codigos-actividad-economica` (`codigoActividadEconomica`), `GET /v1/hacienda/{haciendaComprobante}`, `RolUsuarioController::destroy(int $usuario, int $rol)` y los demás `apiResource` en español; (2) subir `GET /entidad-etiquetas/por-entidad` antes de `/{entidadEtiqueta}` (`catalogos.php:108-120`) y `PUT /configuraciones/actualizar-multiples` antes de `/{configuracion}` (`configuracion.php:40-50`); (3) crear `CuentaPorCobrarService::porVencer()` y enlazarlo en `ventas.php:77`; (4) cambiar `mfa-setup` a solo `POST` (`tenant.php:70`); (5) sacar las 2 rutas `/v5/*` de `routes/api/auth.php:53-54` eliminando `/api/auth/v5/*`; (6) aplicar cabeceras `Deprecation`/`Sunset` (D5) vía `SunsetMonitorMiddleware` a los 21 grupos de alias duplicados. |
| `[DELETE]` | `public/docs/api-docs.json`, `public/docs/index.html`, `public/docs/index.php` | Eliminar el spec congelado `v1.0.0` que Nginx/Caddy servían sombreando el `/docs` vivo de L5-Swagger. |
| `[MODIFY]` | **47 controladores con rutas OpenAPI fantasma** (ver manifiesto extraído: `CuentaBancariaController`, `ConsecutivoFeController`, `PlanillaCcssController`, `CodigoActividadEconomicaController`, `DeclaracionTributariaController`, `DeduccionLegalController`, `DetalleAsientoController`, `DetalleOrdenCompraController`, `EntidadEtiquetaController`, `HorarioRutaController`, `InventarioProductoController`, `LogAccesoSistemaController`, `MensajeHaciendaController`, `MovimientoBancarioController`, `RetencionImpuestoController`, `RolPermisoController`, `RolUsuarioController`, `TipoClienteController`, `TipoComprobanteFeController`, `TipoCuentaController`, `ZonaGeograficaController`, `CabyController`, `ComprobanteElectronicoController`, `CuentaPorCobrarController`, `CuentaPorPagarController`, `RutaController`, `TiqueteDetalleController`, `TenantSubscriptionController`, etc.) | Alinear todos los `#[OA\*]` singulares y sub-rutas desalineadas con las URIs exactas en `routes/api/*.php`; corregir los 5 verbos erróneos; resolver las 2 colisiones §4.7.9 (`/api/cabys/{codigo}` y `/api/empresas/{empresa}`); añadir `security: [['apiKey' => []]]` en `GET /api/v5/api-keys/verify`; aplicar decisión **D4** a `AuditoriaActividadController`, `FeCertificadoDigitalController` y `NotificacionController`. |
| `[MODIFY]` | `scripts/export_ts_contracts.mjs`, `bootstrap/app.php`, `app/Http/Controllers/API/TenantSubscriptionController.php`, **36 controladores con `catch (\Exception)`**, `[DELETE]` `app/Http/Controllers/Api/V1/ApiController.php`, `app/Http/Controllers/API/ApiConstants.php`, 3 excepciones muertas (`FacturacionElectronicaException`, `NominaException`, `ReservaException`) | Actualizar `SenselabPaginatedResponse<T>` en `export_ts_contracts.mjs:135-145` para coincidir con `{ data, links, meta }` (estándar Laravel `ResourceCollection` usado en 70 controladores) y regenerar `storage/api-docs/api-docs.json` + `docs/api/senselab-api.types.d.ts`; centralizar renderizado JSON unificado `{ success: false, message, code, errors?, trace_id }` en `bootstrap/app.php:139-160` para `ValidationException`, `AuthenticationException`, `AuthorizationException`, `ModelNotFoundException`, `NotFoundHttpException` y `ThrottleRequestsException`; retirar los 36 `catch (\Exception)` que enmascaran 404/403/422 como 500; eliminar las 4 escrituras DB de `GET /api/v5/user/profile`; retirar `ApiController` y `ApiConstants`. |

#### Plan de Verificación Automatizada (FASE 52)
- `[NEW]` `tests/Feature/Contracts/OpenApiRouterParityTest.php`: compara dinámicamente `Route::getRoutes()` contra `storage/api-docs/api-docs.json` fallando CI si `ghost_ops > 0`, `path_template_collisions > 0` o `undocumented_non_patch_ops > 0`.
- `[NEW]` `tests/Feature/Routing/ImplicitBindingAndShadowedRoutesTest.php`: ejercita las 11 rutas reparadas + 2 des-sombreadas + `por-vencer/list` verificando códigos HTTP reales (`404` ante ID inexistente, mutación real ante ID válido).

---

### 🟠 FASE 53 — Cierre Real Regla 2 (Services), RBAC 100%, Cifrado en Reposo e IA Segura (`24 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[NEW]` | **15 FormRequests IA** en `app/Http/Requests/AI/` + `app/Services/AI/ContentContextService.php` + `app/Services/AI/AiPiiRedactor.php` + `app/Services/AI/AiQuotaGuardService.php` | Eliminar los 15 `Validator::make()` inline de `AnomalyController`, `CabysController`, `ContentController` y `CreditController`; reemplazar los 12 `DB::table()` (y tabla inexistente `facturas`) por Eloquent tenant-scoped (`Cliente`, `Venta`, `CuentaPorCobrar`, `Producto`) con columnas reales (`num_identificacion_dgt`, `numero_identificacion`, `categoria_id`, `cabys_id`, `precio_venta`); redactar/tokenizar PII antes de llamar LLMs + requerir `empresas.ai_data_processing_consent = true` + prohibir Gemini Free Tier en `production` + cuota mensual por tenant en Redis + circuit breaker. |
| `[MODIFY]` | `app/Services/AI/GeminiService.php`, `OpenAIService.php`, `ChatbotService.php`, `OCRService.php`, `PredictionService.php`, `ContentGeneratorService.php`, `app/Http/Controllers/API/AI/ChatbotController.php` | Unificar contrato `AIServiceInterface::chat()` (`content` y `system_prompt`); corregir `PredictionService.php:585` (`dv.subtotal_linea`) y `L670` (`sum('stock_actual')`); corregir `OCRService.php:184` (`numero_identificacion`); inyectar IBAN real de `CuentaBancaria` eliminando el placeholder `ContentGeneratorService.php:294` y escapar HTML en `L170`; filtrar `eliminado = false`/`estado_venta != 'anulada'` y exigir `int $empresaId` no-nulo en `ChatbotService` (corrigiendo `clearCache()`); bloquear roles arbitrarios en `history` (`ChatbotController.php:106`). |
| `[NEW]` / `[MODIFY]` | **22 Services dedicados** para los controladores Tier C1 (`TenantSubscriptionService`, `GdprComplianceService`, `CuentaBancariaService`, `EntidadEtiquetaService`, `TipoCuentaService`, `DetalleAsientoService`, `DeclaracionTributariaService`, `ConfiguracionService`, `RetencionImpuestoService`, `AuditoriaActividadService`, `UrlShortenerService`, `DetallePresupuestoService`, `CargoService`, `ZonaGeograficaService`, `PermisoService`, `TipoClienteService`, `TipoComprobanteFeService`, `InventarioProductoService`, `LogAccesoSistemaService`, `CodigoActividadEconomicaService`, `DeduccionLegalService`, `ReporteProgramadoService`) + limpieza de híbridos (`ComprobanteElectronicoController`, `CabyController`, `PagoNominaController`, `VentaController:182`, `ComplianceDashboardController:237`) | Completar Regla 2 real en el **100% de los controladores de negocio** (transacciones atómicas en `CuentaBancariaService` y `EntidadEtiquetaService`); depurar los **61 DTOs código muerto** (`app/DTOs/`). |
| `[MODIFY]` | `routes/api/ai.php`, `tenant.php`, `inventario.php`, `contabilidad.php`, `ventas.php`, `compras.php`, `fe.php`, `nomina.php`, `transporte.php`, `webhooks.php` + `app/Services/BaseService.php` | Proteger las ~70 rutas autenticadas hoy sin RBAC con `permission:` por verbo HTTP + `$this->authorize()`; dividir los **11 `apiResource`** con lista `OR` en permisos por método HTTP y eliminar notación con punto legacy; añadir `protected array $sortableFields` con whitelist estricto en `BaseService::applyOrdering()` (`L234-240`) y `CabyController:165`. |
| `[MODIFY]` / `[DELETE]` | `app/Models/Webhook.php`, `CuentaBancaria.php`, `FeCertificadoDigital.php`, `ConfiguracionApi.php`, `app/Http/Requests/StoreFeCertificadoDigitalRequest.php`, `config/cors.php`, `app/Services/TenantApiKeyService.php`, `app/Policies/BasePolicy.php`, `app/Services/UsuarioService.php`, `app/Http/Controllers/API/PermisoController.php`, `[NEW]` migración de cifrado de columnas existentes, `[DELETE]` `app/Traits/EncryptsAttributes.php`, `app/Traits/HasEncryptedAttributes.php` | Casts `'encrypted'` nativos en `Webhook.secret`, `CuentaBancaria.numero_cuenta/iban`, `FeCertificadoDigital.password_encrypted`; cifrado en evento `saving` en `ConfiguracionApi`; corregir `hasPermission()` en `StoreFeCertificadoDigitalRequest:15`; eliminar `localhost` en CORS de producción; `random_bytes(32)` en API keys; `array_key_exists` + `(int)` en `BasePolicy::ownsResource()`; corregir `eliminado = true` en `UsuarioService:100` y `PermisoController:234`. |

#### Plan de Verificación Automatizada (FASE 53)
- `[NEW]` `tests/Architecture/AntigravityRulesComplianceTest.php`: escaneo estático ejecutado en PHPUnit que falla CI si existe cualquier `Validator::make(`, `$request->validate(`, `DB::table(`, `DB::beginTransaction(` o `::create(` dentro de `app/Http/Controllers/`.
- `[NEW]` `tests/Feature/Security/RbacCompleteAndEncryptionTest.php`: verifica `403` en las 70 rutas recién blindadas y en los 11 `apiResource` divididos (usuario solo-lectura recibe `403` en `POST`/`PUT`/`DELETE`), rechazo de `sort_by=password_hash`, y verificación cruda `DB::table()` confirmando texto cifrado en `webhooks.secret` y `cuentas_bancarias.iban`.

---

### 🟠 FASE 54 — Gobernanza Legal GDPR vs. CNPT (5 Años), `AuditLog` Tenant y Observabilidad Real (`14 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[NEW]` | `database/migrations/2026_12_11_000007_add_empresa_id_to_compliance_tables.php`, `app/Support/Compliance/StatutoryRetentionRegistry.php`, `app/Jobs/ExecuteApprovedGdprRequestsJob.php` | Añadir `empresa_id` (FK `RESTRICT` + backfill vía `usuarios`) a `audit_logs`, `gdpr_deletion_requests` y `data_retention_policies`; `StatutoryRetentionRegistry` impone piso mínimo `1826` días (5 años, configurable a `3653`) y prohíbe `hard_delete` sobre tablas fiscales/contables/auditoría; `ExecuteApprovedGdprRequestsJob` programado diario con `onOneServer()` ejecutando borrado de PII no-estatutaria + aviso GDPR Art. 17(3)(b) de legal-hold. |
| `[MODIFY]` | `app/Models/AuditLog.php`, `GdprDeletionRequest.php`, `DataRetentionPolicy.php`, `app/Http/Controllers/GdprController.php`, `app/Services/ComplianceDashboardService.php`, `app/Jobs/CleanCacheJob.php`, `routes/api/compliance.php`, `database/seeders/PermisosSeeder.php` | Aplicar `BelongsToTenant` a los 3 modelos; imponer allowlist estática de tablas/columnas + validación de `ALLOWED_OPERATORS` en `executeHardDelete`/`executeSoftDelete`/`executeAnonymize` de `DataRetentionPolicy`; reemplazar `MD5(id)` por `bin2hex(random_bytes(8))`; implementar `executeArchive()` real hacia disco cifrado; impedir a `CleanCacheJob::cleanOldLogs()` purgar auditoría antes de 5 años y usar chunks de 1,000; sincronizar los 8 slugs de `compliance.php`/`HealthCheckController` en `PermisosSeeder`; reemplazar `hasRole('admin')` en `GdprController` por Policies + `empresa_id` y usar `hash_equals()` + máx. 5 intentos OTP. |
| `[MODIFY]` | `app/Http/Controllers/HealthCheckController.php`, `MetricsController.php`, `routes/api/observabilidad.php`, `app/Http/Middleware/RequestMetricsMiddleware.php`, `TracingMiddleware.php`, `LogRequest.php`, `app/Observers/AuditObserver.php`, `app/Services/SentryService.php`, `config/sentry.php`, `config/tracing.php` | Corregir `HealthCheckController:146` (`auth('sanctum')->user()`), `SELECT 1` real + fail `503` si Redis cae, retirar `database.host`/`redis_host`; quitar `throttle:reports` de `/api/metrics`, conectar a Redis DB 1 y a `QueueObservabilityService`; usar `$request->route()?->uri()` con Redis hashes atómicos en `RequestMetricsMiddleware`; consolidar `TracingMiddleware` + `LogRequest` (1 solo `X-Trace-ID`, logging JSON en `php://stderr` desde `terminate()` post-auth, redacción de query params sensibles y `Log::flushSharedContext()`); corregir `AuditObserver` (`auth('sanctum')`, `nombre`, `empresa_id`, `Str::uuid()`, caché de políticas); corregir `SentryService:69` (`\Sentry\Severity`), añadir `'enabled'` a `config/sentry.php` y limpiar claves fantasma de `config/tracing.php`. |

#### Plan de Verificación Automatizada (FASE 54)
- `[NEW]` `tests/Feature/Compliance/GdprAndCnptLegalHoldTest.php`: confirma bloqueo de `hard_delete` / `<1826` días en tablas fiscales, rechazo de SQLi en `DataRetentionPolicy`, aislamiento multi-tenant de `AuditLog`/`GdprDeletionRequest`, ejecución de `ExecuteApprovedGdprRequestsJob` y `GET /api/health/details` retornando `200` autenticado con Sanctum.

---

## 6. Plan Técnico Detallado — Bloque 4: Release `v5.10.0` (`FASES 55–56` · ~56 h)

### 🟠 FASE 55 — PHPStan Nivel 8 Honesto, CI MySQL 8/PG y Cobertura Crítica Sin Tautologías (`32 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` | `phpstan.neon`, `phpstan-no-baseline.neon`, `phpstan-baseline.neon` | Eliminar las 6 familias de comodines (`L68,71,82,89-90,102,108,111,114`), activar `reportUnmatchedIgnoredErrors: true`, corregir los bugs de tipos expuestos en servicios/modelos/controladores y registrar únicamente deuda legítima residual en `phpstan-baseline.neon` con gate en CI que prohíbe incrementar su conteo. |
| `[MODIFY]` | `phpunit.xml`, `[NEW]` `phpunit.mysql.xml`, `.github/workflows/tests.yml`, `.github/workflows/ci-cd.yml`, `.github/workflows/code-analysis.yml`, `.github/workflows/mutation-testing.yml`, `sonar-project.properties`, `infection.json5`, `Makefile`, `app/Http/Controllers/API/AuditoriaActividadController.php` | Ejecutar suite completa contra **MySQL 8.0** en CI (y migraciones + suite core contra **PostgreSQL 16**); corregir `AuditoriaActividadController.php:217-231` con `(clone $query)` (bug `ONLY_FULL_GROUP_BY`); quitar `sed` roto en `code-analysis.yml:39` y `sonar.test.exclusions=tests/**` en `sonar-project.properties:20`; unificar formateador (`laravel/pint` o `php-cs-fixer`) y retirar `phpcpd`; ampliar `infection.json5` a `Services/AI`, `Policies`, `Multitenancy`, `Jobs` con `--min-msi=60`; agregar targets `phpstan` y `cs-check` al `Makefile`. |
| `[MODIFY]` / `[NEW]` | `tests/TestCase.php`, `tests/Feature/MultiTenantIsolationTest.php`, `FinancialModuleTest.php`, `MetricsControllerTest.php`, `[NEW]` suites Feature+Unit para **IA (9 services + 5 controllers)**, **Transporte Self-Service**, **Reservas**, **Stripe Webhook**, **AuditoriaActividad::estadisticas**, **servicios financieros core**, + corrección de ~7 factories y 1,779 deprecaciones PHPUnit 11 + `tests/Load/k6-config.js` + decisión Pact Provider | Reemplazar `TestCase::seedPermisos()` manual por `PermisosSeeder`; eliminar todas las aserciones permisivas (`[200,201,422]`, `>= 0`, `200` sin auth); ampliar `MultiTenantIsolationTest` con `#[DataProvider]` cubriendo los **57/57 modelos `BelongsToTenant`**; implementar `/pact/provider-states` (solo en `testing`) o retirar suite Pact Provider rota. |

#### Comandos de Verificación Obligatorios (FASE 55)
```bash
./vendor/bin/phpstan analyse --configuration=phpstan.neon --memory-limit=2G
DB_CONNECTION=mysql php artisan test --configuration=phpunit.mysql.xml --fail-on-deprecation
php artisan test --filter=MultiTenantIsolationTest   # 57/57 modelos en verde
```

---

### 🟠 FASE 56 — Motor Regulatorio Planilla/CCSS CR, Transporte Blindado y APIs Públicas CR (`24 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[NEW]` | `database/migrations/2026_12_11_000008_create_parametros_planilla_and_tenant_nomina.php`, `app/Models/ParametroPlanilla.php`, `database/seeders/ParametrosPlanillaCrSeeder.php`, `app/Services/Payroll/CostaRicaPayrollCalculatorService.php`, `app/Services/Payroll/SicereExportService.php` | Crear tabla paramétrica versionada por vigencia `parametros_planilla` (tasas CCSS obrero/patronal, INS Riesgos del Trabajo, tramos progresivos Art. 33 LISR y créditos fiscales, validados contra normativa vigente); añadir `empresa_id` + `BelongsToTenant` a `nomina_empleados`; ampliar `deducciones_legales.porcentaje_base` a `decimal(5,3)`; implementar cálculo `bcmath` de CCSS, Renta, horas extra (`1.5x`/`2x`), Aguinaldo (`1/12` exento), Vacaciones y Cesantía + exportador plano SICERE. |
| `[MODIFY]` | `app/Services/PeriodoNominaService.php`, `PlanillaCcssService.php`, `NominaEmpleadoService.php`, `PagoNominaService.php`, `app/Models/NominaEmpleado.php`, `app/Models/DeduccionLegal.php` | Reemplazar stub de `PeriodoNominaService::procesar()` (`L167-195`) por generación atómica bajo `lockForUpdate()` de `NominaEmpleado`, `PagoNomina`, `PlanillaCcss` y `AsientoContable` de planilla; bloquear edición/borrado en períodos `'Cerrado'`/`'Procesado'`, planillas `'enviada'`/`'pagada'` y pagos `'pagado'`; migrar `NominaEmpleado::boot::saving` y `DeduccionLegal::calcularMonto()` a `bcmath` (prohibiendo `salario_neto < 0`). |
| `[MODIFY]` | `app/Services/TransportSeatHoldingService.php`, `TransportSelfServiceTicketService.php`, `HorarioRutaService.php`, `TiqueteDetalleService.php` | Excluir `estado NOT IN ('Cancelado', 'Cambiado', 'Reembolsado')` en todas las queries de ocupación; bloquear `TiqueteDetalle` origen y ambos `HorarioRuta` con `lockForUpdate()` en `changeTrip()`, validando asiento en bus destino, actualizando `asientos_disponibles` y emitiendo Nota de Crédito real (tipo `03`) si `$diferencia < 0`; en `TiqueteDetalleService` bloquear con `lockForUpdate()`, respetar `AsientoBloqueoTemporal`, validar `asientos_disponibles > 0`, asignar `empresa_id` y hacer `cancelar()` idempotente (bloqueando `'Usado'`). |
| `[MODIFY]` | `app/Services/BccrIndicadoresService.php`, `AresepTransportService.php`, `CostaRicaPublicApiService.php`, `[NEW]` `app/Services/Http/ExternalApiCircuitBreaker.php`, `[NEW]` migración `UNIQUE(moneda_origen, moneda_destino, fecha)` en `tipos_cambio_historial` | Cambiar BCCR a `asForm()->post()` + tope 365 días + regex numérico; corregir `AresepTransportService::parseFloat()` (`"450,00"` → `'450.00'`) y match exacto por `codigo_ruta`; en `CostaRicaPublicApiService` solo actualizar caché tras HTTP `200`, cambiar `consultarExoneracion()` a fail-closed (`vigente = false` sin fecha) y usar `upsert()` en `tipos_cambio_historial`; envolver llamadas externas en `ExternalApiCircuitBreaker` (Redis) + `connectTimeout(3)`. |

---

## 7. Plan Técnico Detallado — Bloque 5: Release `v6.0.0` GA (`FASE 57` · ~34 h)

### 🟡 FASE 57 — FrankenPHP/Octane Real, Kubernetes Hardened, 0 N+1, Git Limpio y Certificación GA (`34 h`)

#### Inventario Exacto de Cambios por Archivo

| Acción | Archivo | Especificación Exacta del Cambio |
|---|---|---|
| `[MODIFY]` / `[NEW]` | `composer.json`, `config/octane.php`, `config/logging.php`, `Dockerfile.frankenphp`, `docker/caddy/Caddyfile.tunnel`, `docker/caddy/Caddyfile.production` | Según **D2**: instalar `laravel/octane`, configurar `RequestTerminated` (`ForgetCurrentTenantAction`, `FlushAuthenticationState`, `Log::flushSharedContext()`, Sentry Hub pop), eliminar `UidProcessor` de `config/logging.php:161,181` y activar `octane:frankenphp` como usuario `laravel` (o certificar modo clásico); limpiar proxies fantasma a Horizon/Reverb `:8081` en ambos Caddyfiles; ejecutar migración host (`FASE 25.11`) retirando `artisan serve`. |
| `[MODIFY]` / `[NEW]` | `app/Console/Commands/QueueHealthCommand.php`, `kubernetes/base/deployment.yaml`, `jobs.yaml`, `configmap.yaml`, `statefulset.yaml`, `pvc.yaml`, `ingress.yaml`, `[DELETE]` `kubernetes/base/secret.yaml` → `[NEW]` `external-secret.yaml`, `pdb.yaml`, `networkpolicy.yaml`, `mysql-backup-cronjob.yaml`, `kubernetes/overlays/{development,production}/kustomization.yaml` | Implementar `php artisan queue:health` (verifica conectividad Redis + heartbeat de workers); añadir colas `webhooks,default`, PVC y `terminationGracePeriodSeconds: 660` en `jobs.yaml`; resolver DNS `namePrefix` en overlays; alinear `configmap.yaml` a `CACHE_STORE` y variables reales de `config/hacienda.php`; usar imagen FrankenPHP fijada por digest SHA en `deployment.yaml`; reemplazar PVCs estáticos por `volumeClaimTemplates` + `ReadWriteOnce` (con S3); agregar `securityContext` (`runAsNonRoot`, `readOnlyRootFilesystem`, `drop: [ALL]`), `PodDisruptionBudget`, `NetworkPolicy`, `spec.ingressClassName: nginx` + bloqueo `/api/metrics*`/`/api/internal/*` y CronJob de backup cifrado a S3. |
| `[MODIFY]` / `[DELETE]` | **10 API Resources con N+1** (`Notificacion`, `HorarioRuta`, `TipoCuenta`, `TiqueteDetalle`, `SalidaInventario`, `EntradaInventario`, `DetalleSalidaInventario`, `DetalleEntradaInventario`, `PagoNomina`, `DetallePresupuesto`), `TaxReportingService`, `AnomalyDetectionService`, `ChatbotService`, `ComplianceDashboardService`, `ReportingService`, `NominaEmpleadoService`, `[DELETE]` `app/Traits/UseReadReplica.php` (y `config/horizon.php` según **D3**) | Envolver relaciones anidadas en `whenLoaded()` / `relationLoaded()`; migrar agregaciones pesadas de RAM PHP a SQL (`GROUP BY`/`SUM`/`AVG`/`STDDEV`) o `chunkById()`; cerrar formalmente `FASE 22` con `mysql.read`/`mysql.write` + `'sticky' => true` nativo. |
| `[MODIFY]` | `.gitignore`, `.env.example`, `composer.json`, `package.json`, `README.md`, `ESTADO_ACTUAL_PROYECTO.md`, `SECURITY.md`, `docs/KNOWN_WARNINGS.md`, `docs/INDICE_AUDITORIAS.md`, `docs/README.md`, `ROADMAP.md` | Descomentar `/vendor` en `.gitignore:44` y des-rastrear los 15,368 archivos (`git rm -r --cached vendor/`); sacar los 7 PDFs de raíz fuera de Git; agregar las 186–190 env vars faltantes a `.env.example` (sin secretos ni `010647095827.p12`); aplicar decisión **D1** de licencia; unificar dominio `api.scisenselab.com`; actualizar toda la documentación con conteos verificados, eliminar las 5 referencias a archivos inexistentes y certificar el 100% del **Checklist Go/No-Go** ([Apéndice C](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md#apéndice-c--checklist-gono-go-para-certificación-productiva-en-costa-rica)). |

---

## 8. Matriz de Impacto en Frontends y Plan de Rollback por Release

| Release | Cambios con Impacto en Frontends (`app` / `portal` / `mobile`) | Mitigación de Compatibilidad | Estrategia de Rollback |
|---|---|---|---|
| **`v5.7.0`** | OAuth callback cambia `?token=` → `?oauth_code=` + `POST /api/auth/oauth/exchange`; `verify-failed-booking` requiere auth; `release-seat` requiere `token_bloqueo`; `GET /api/v5/tenant/billing` ignora `X-Senselab-Tenant-Id`. | Desplegar primero soporte de `oauth_code` en frontends (o feature flag de transición máx. 48 h en staging); actualizar `senselab-api.types.d.ts` en el mismo PR. | Revert de código/imagen Docker (sin cambios destructivos de BD en `v5.7.0`). |
| **`v5.8.0`** | `VentaService::generarReportePdf` corrige totales reales; `AsientoContable` mayorizado rechaza `PUT`/`DELETE` con `409` (usar nuevo endpoint `POST /reversar`); `PagoService` rechaza sobrepagos con `422`. | Documentar nuevo endpoint `/reversar` en OpenAPI/TS; sin cambios de breaking-schema en JSON de lectura. | Migraciones diseñadas *expand-only* (`decimal(18,2)` y tablas nuevas); restaurar snapshot MySQL `--single-transaction` solo en fallo crítico de migración. |
| **`v5.9.0`** | Corrección de 176 rutas fantasma en `senselab-api.types.d.ts` (los frontends que ya llamaban a las URLs plurales reales no se rompen); `GET /mfa-setup` pasa a `POST`; error envelope unificado agrega `success`/`code`/`trace_id` manteniendo `message`/`errors`. | Mantener alias duplicados activos con cabeceras `Deprecation`/`Sunset` durante 90 días (D5); regenerar y validar contratos TS antes de taggear. | Revert de imagen + re-ejecutar `php artisan route:cache`; rollback de `redis-queue` reversible cambiando `REDIS_QUEUE_HOST`. |
| **`v5.10.0`** | Nuevos campos calculados automáticamente en Planilla/CCSS (`deducciones_ccss`, `deducciones_impuesto_renta`) manteniendo claves JSON existentes. | Retrocompatible en lectura; nuevos endpoints de exportación SICERE y parámetros de planilla. | Revert de imagen (tabla `parametros_planilla` es aditiva). |
| **`v6.0.0`** | Ningún breaking change en contratos HTTP (solo runtime FrankenPHP/Octane, Kubernetes, N+1 y limpieza Git). | Prueba de carga k6 + smoke suite completa contra staging antes de cambiar tráfico Cloudflare/Caddy. | Switch inmediato en Caddy/Ingress al pod/imagen anterior (`v5.10.0`) en < 30 segundos. |

---

## 9. Runbook de Arranque Inmediato (Sprint 0 — Primeras 72 Horas tras Aprobación)

Una vez aprobadas las decisiones **D1–D6** y este plan, la ejecución arranca en dos tracks paralelos:

1. **Hora 0–4 (Contención Operativa Urgente — FASE 46.2/46.3):**
   - Rotar credenciales expuestas (admins, MySQL, `APP_KEY`, AWS PEM).
   - Aplicar fix inmediato en `.dockerignore`, `deploy-production.yml` y `deploy-staging.yml` (evitando fuga en builds y borrado de `.env`/certificados en despliegues).
2. **Hora 4–16 (Parcheo Supply Chain + Auth Crítico — FASES 46.1 & 44.1–44.3):**
   - Ejecutar `composer update laravel/framework symfony/*` + retirar `surge` (`56 → 0 CVEs`).
   - Implementar `AppleOAuthService` (RS256 JWKS), `OAuthProvisioningService` (allowlist + código opaco + MFA) y segregación `RolesSeeder` (`Administrador` vs `Super Administrador`).
3. **Hora 16–32 (Multi-Tenancy, SSRF, Fraude y Perímetro — FASES 44.4–44.6 & 45):**
   - Endurecer `BelongsToTenant.php` + 23 FormRequests + 55 modelos.
   - Implementar `SafeWebhookHttpClient`, cerrar SSRF/LFI en `GeminiService`/`OpenAIService`, cerrar fraude en `TransportSelfServiceTicketService`/`TenantSubscriptionController`, proteger Swagger en prod y blindar `Caddyfile.production:443` + `Dockerfile.frankenphp` no-root.
4. **Hora 32–44 (Verificación Gate `v5.7.0`):**
   - Correr todas las nuevas suites de seguridad (`AuthAndOAuthHardeningTest`, `RbacPrivilegeEscalationTest`, `TransportFraudAndBillingHardeningTest`, `TenantSpoofingAndSsrfTest`), `composer audit`, `pnpm audit` y `trivy image`, y emitir **Release `v5.7.0` (`5.4 → 7.2/10`)**.
