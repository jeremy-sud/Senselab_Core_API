# 🛡️ AUDITORÍA MAESTRA INTEGRAL — `Senselab_Core_API`

> **El análisis técnico, forense, de seguridad, base de datos, dominio regulatorio de Costa Rica, concurrencia, DevOps y arquitectura más exhaustivo jamás ejecutado sobre el repositorio completo de `Senselab_Core_API`.**

| Campo de Control | Valor Verificado en Tiempo Real |
|---|---|
| **Fecha de Auditoría** | 9 de diciembre de 2026 |
| **Repositorio / Rama** | `Senselab_Core_API` — branch `chore/run-pending-migrations` |
| **Commit Auditado (`HEAD`)** | `ba664d1b` (*feat: implement ARESEP transport integration and BCCR multi-indicator service with legacy code cleanup*) |
| **Versión Declarada en Docs** | `v5.6.1` (43/43 Fases de Roadmap declaradas como completadas) |
| **Stack Runtime Verificado** | PHP `8.4.11` · Laravel Framework `v12.70.2` · Sanctum `v4.3.3` · Spatie Multitenancy `v4.2.0` · L5-Swagger `9.0.1` · PHPUnit `11.5.56` · PHPStan `2.2.8` / Larastan `3.10.0` |
| **Alcance Exacto Escaneado** | **100% del repositorio**: `909` archivos PHP en `app/` (`109,830` LOC), `119` migraciones (`112` tablas), `109` modelos, `112` archivos de controladores (`109` controladores concretos), `103` archivos en `Services/`, `232` FormRequests, `81` Resources, `82` Policies, `76` DTOs, `710` rutas (`704` `/api/*`), `190` archivos de tests (`40,222` LOC), `9` workflows CI/CD, Docker/FrankenPHP/Caddy/Kubernetes y auditorías en vivo (`phpstan`, `route:list`, `composer audit`, `pnpm audit`) |
| **Metodología** | Auditoría adversarial de caja blanca (Red-Team + Principal Systems Architecture + Regulatory Compliance DGT/CCSS/PRODHAB/GDPR) con telemetría AST/estática determinista y verificación directa línea por línea en código fuente |
| **Política de Secretos** | Todos los literales de contraseñas, llaves y credenciales encontrados en archivos rastreados han sido **redactados** (`<REDACTED>`) en este documento; se reportan únicamente rutas exactas, líneas y vectores de riesgo |
| **Veredicto Ejecutivo** | 🔴 **5.4 / 10 — NO APTO PARA PRODUCCIÓN FINANCIERA/FISCAL EN VIVO SIN EJECUTAR REMEDIACIÓN P0** |

---

## 📑 Índice Maestro Navegable

1. [Capítulo 1 — Resumen Ejecutivo, Calificación Forense Real y Evolución Histórica](#capítulo-1--resumen-ejecutivo-calificación-forense-real-y-evolución-histórica)
2. [Capítulo 2 — Radiografía Cuantitativa Exacta del Codebase y Mapa Arquitectónico Real](#capítulo-2--radiografía-cuantitativa-exacta-del-codebase-y-mapa-arquitectónico-real)
3. [Capítulo 3 — Scorecard de Cumplimiento: Las 4 Reglas Obligatorias de Antigravity](#capítulo-3--scorecard-de-cumplimiento-las-4-reglas-obligatorias-de-antigravity)
4. [Capítulo 4 — Auditoría Red-Team de Seguridad, Multi-Tenancy, RBAC y OWASP API Top 10 (2023)](#capítulo-4--auditoría-red-team-de-seguridad-multi-tenancy-rbac-y-owasp-api-top-10-2023)
5. [Capítulo 5 — Auditoría Profunda de Base de Datos, Esquema, Migraciones y Modelos Eloquent](#capítulo-5--auditoría-profunda-de-base-de-datos-esquema-migraciones-y-modelos-eloquent)
6. [Capítulo 6 — Auditoría de Arquitectura API, Service Layer (Regla 2), Contratos OpenAPI/TS (Regla 3) y Diseño REST](#capítulo-6--auditoría-de-arquitectura-api-service-layer-regla-2-contratos-openapits-regla-3-y-diseño-rest)
7. [Capítulo 7 — Auditoría de Lógica de Dominio ERP y Cumplimiento Regulatorio Costa Rica](#capítulo-7--auditoría-de-lógica-de-dominio-erp-y-cumplimiento-regulatorio-costa-rica)
8. [Capítulo 8 — Auditoría de Performance, Concurrencia, Colas, Caché, Observabilidad y FrankenPHP/Octane](#capítulo-8--auditoría-de-performance-concurrencia-colas-caché-observabilidad-y-frankenphpoctane)
9. [Capítulo 9 — Auditoría de Testing, Quality Gates, Análisis Estático y Paridad SQLite vs. MySQL/PostgreSQL](#capítulo-9--auditoría-de-testing-quality-gates-análisis-estático-y-paridad-sqlite-vs-mysqlpostgresql)
10. [Capítulo 10 — Auditoría de Infraestructura, Docker, Caddy, Kubernetes, CI/CD y Cadena de Suministro (56 CVEs)](#capítulo-10--auditoría-de-infraestructura-docker-caddy-kubernetes-cicd-y-cadena-de-suministro-56-cves)
11. [Capítulo 11 — Auditoría de Integridad Documental: Documentación Declarada vs. Realidad del Código](#capítulo-11--auditoría-de-integridad-documental-documentación-declarada-vs-realidad-del-código)
12. [Capítulo 12 — Plan Maestro de Remediación Ejecutable (Roadmap de 6 Semanas / 4 Fases)](#capítulo-12--plan-maestro-de-remediación-ejecutable-roadmap-de-6-semanas--4-fases)
13. [Apéndices Técnicos de Referencia Completa (A: Índice Maestro de Hallazgos · B: Inventario de 109 Modelos · C: Gate Go/No-Go)](#apéndices-técnicos-de-referencia-completa)

---

## Capítulo 1 — Resumen Ejecutivo, Calificación Forense Real y Evolución Histórica

### 1.1 Veredicto Real vs. Percepción Histórica

`Senselab_Core_API` es una plataforma ERP SaaS multi-inquilino de alcance extraordinariamente ambicioso para Costa Rica: abarca ventas, inventario multi-almacén, compras B2B, contabilidad de partida doble, conciliación bancaria SINPE/ACH, declaraciones tributarias D-104/D-151, Facturación Electrónica Hacienda v4.4 con firma XAdES-EPES, planilla/CCSS, transporte público con reserva de asientos e integración ARESEP/RECOPE/BCCR, portal de tenants con facturación Stripe, webhooks HMAC, GDPR/compliance y 10 servicios de Inteligencia Artificial.

Sin embargo, al someter el repositorio `v5.6.1` a una **auditoría adversarial de caja blanca real** —ignorando los conteos declarativos de la documentación y verificando línea por línea el comportamiento en tiempo de ejecución— emerge una **brecha crítica entre la madurez percibida (`9.2/10` en reportes anteriores) y la madurez operativa real (`5.4/10`)**.

> **Comentario Arquitectónico Avanzado — ¿Por qué las auditorías anteriores no detectaron estos fallos P0?**  
> El proyecto sufrió un fenómeno clásico en sistemas ERP de rápido crecimiento conocido como **"Teatro de Calidad en Cascada" (*Cascading Quality Theater*)**:
> 1. **PHPStan Level 8 reportaba `0 errores`** porque `phpstan.neon:68-114` contiene **42 reglas `ignoreErrors` comodín** que silencian globalmente llamadas a métodos inexistentes (`Call to an undefined method .*`), propiedades inexistentes (`Access to an undefined property .*`), desajustes de parámetros (`Parameter .* expects .*, .* given`) y desreferencias nulas (`.* on .*|null`) — anulando en la práctica los niveles 0 al 8.
> 2. **Los 1,958 tests pasaban en SQLite `:memory:`** porque `phpunit.xml:37` fuerza SQLite incluso en el workflow `ci-cd.yml` que levanta MySQL 8.0. SQLite convierte los 11 `lockForUpdate()` en no-ops, omite las 37 FKs de `2025_11_24_120000`, ignora `ONLY_FULL_GROUP_BY` y no aplica desbordamientos estrictos de `DECIMAL(10,2)` ni `DECIMAL(4,2)`.
> 3. **Varias suites contenían aserciones tautológicas**, como `FinancialModuleTest.php:99` aceptando `[200, 201, 422]` al probar asientos desbalanceados o `MultiTenantIsolationTest.php` probando solo 2 de los 57 modelos `BelongsToTenant`.
> 4. **Ningún test verificaba la paridad entre el enrutador real de Laravel y `storage/api-docs/api-docs.json`**, permitiendo que 176 operaciones OpenAPI fantasma (25.7%) se propagaran silenciosamente al contrato TypeScript (`docs/api/senselab-api.types.d.ts`).

### 1.2 Scorecard Ponderado por Dimensión (12 Pilares)

| # | Dimensión Auditada | Peso | Nota Real | Estado | Razón Técnica Principal |
|---|---|---:|---:|---|---|
| 1 | **Seguridad & Autenticación (OWASP API 2023)** | 15% | **3.5 / 10** | 🔴 Crítico | Bypass total de auth/MFA en Apple JWT (`SEC-01`), Open Redirect con token en query (`SEC-05`), SSRF sin filtro en webhooks del portal (`SEC-06`), 56 CVEs activos (`33` Composer + `23` pnpm). |
| 2 | **Aislamiento Multi-Inquilino (Regla 1)** | 12% | **4.0 / 10** | 🔴 Crítico | `empresa_id` en `$fillable` de 55 modelos + 25 FormRequests sin overwrite en `BelongsToTenant` (`SEC-02`), `FeOAuthToken`/`AuditLog`/`GdprDeletionRequest`/`DataRetentionPolicy` sin tenant, `HasCacheableQueries` envenenando `tenant_0:*`, colisión multi-tenant en `ReportExportService`. |
| 3 | **Autorización RBAC & Policies** | 8% | **4.5 / 10** | 🔴 Crítico | Auto-registro SSO otorga `Administrador` con los 378 permisos sobre tablas `roles`/`permisos` globales (`SEC-03`), 84 rutas autenticadas con 0 RBAC, 11 `apiResource` con lógica `OR`, caché de permisos obsoleto 1h tras revocación. |
| 4 | **Facturación Electrónica Hacienda v4.4 & XAdES** | 12% | **3.8 / 10** | 🔴 Crítico | `ClaveNumericaGenerator` genera `5`+`dmY` en vez de `506`+`dmy`, doble `Carbon::now()` y hash de política corrupto en `XadesEpesSigner`, orden XSD v4.4 inválido en `XmlComprobanteBuilder`, `ConsultarEstadoComprobanteJob` leyendo claves JSON inexistentes (`estado` vs `ind-estado`), split-brain de 3 tablas. |
| 5 | **Integridad Financiera, Contable, Planilla y Transporte** | 10% | **4.2 / 10** | 🔴 Crítico | `monto_pendiente` nunca se actualiza en `PagoService`, asientos `Mayorizado` editables/borrables, D-104 toma crédito IVA ilegal de Órdenes de Compra y mezcla USD+CRC, conciliación bancaria se concilia contra sí misma e infla montos 100×, `PlanillaCcssService` sin cálculo CCSS/Renta, emisión gratuita de tiquetes en transporte. |
| 6 | **Arquitectura de Base de Datos & Migraciones** | 10% | **5.2 / 10** | 🟠 Alto | `decimal(10,2)` desborda en ₡99.99M (`ventas`, `detalle_asientos`, `pagos`, `pagos_nomina`), `decimal(4,2)` impide exoneración `100.00%`, 97 `ON DELETE CASCADE` sobre tablas fiscales/auditoría, `tiquetes_detalle` bloquea asientos cancelados, `config/database.php` abre 2× conexiones PDO, credenciales en texto plano en 2 migraciones. |
| 7 | **Arquitectura API, Service Layer (Regla 2) & REST** | 8% | **6.0 / 10** | 🟠 Alto | Solo 56/109 (51.4%) controladores son thin reales; 24 de negocio sin servicio; 11 rutas rotas por implicit model binding; 2 rutas sombreadas; 5 formatos incompatibles de paginación; 61/76 DTOs (80.3%) código muerto. |
| 8 | **Contratos OpenAPI / Swagger & TypeScript (Regla 3)** | 5% | **5.0 / 10** | 🟠 Alto | 100% atributos PHP 8 `#[OA\*]` sin `@OA\` legacy (fortaleza), pero 176/684 ops (25.7%) son rutas fantasma por desajuste singular/plural, 244/752 ops vivas sin documentar, 2 colisiones §4.7.9 y `public/docs/api-docs.json` congelado en `v1.0.0`. |
| 9 | **Performance, Concurrencia, Colas, Caché & FrankenPHP** | 8% | **4.8 / 10** | 🔴 Crítico | `Dockerfile.frankenphp` activa worker mode sin `laravel/octane`; `queues_are_tenant_aware_by_default => true` rompe los 10 jobs sin `NotTenantAware`; `retry_after=90 < timeout=600`; Redis compartido 256MB `allkeys-lru` expulsa colas; split-brain `CACHE_DRIVER` vs `CACHE_STORE`; `ThrottleRequestsWithRetryAfter` degrada usuarios autenticados a guest 30 req/min. |
| 10 | **Testing & Quality Gates** | 5% | **5.5 / 10** | 🟠 Alto | Gran volumen de suites (190 archivos, 40,222 LOC, 1,958 casos), pero 0 ejecución MySQL/PG en CI, 42 supresiones comodín en `phpstan.neon`, 0 tests en módulo IA/Transporte Self-Service/Stripe Webhook, aserciones permisivas en pruebas financieras y de aislamiento. |
| 11 | **DevOps, Docker, Kubernetes & CI/CD** | 4% | **4.2 / 10** | 🔴 Crítico | `.dockerignore` expone `aws-pem/*.pem` y `.p12`; `deploy-*.yml` ejecuta `rsync --delete` borrando `.env` y certificados; K8s `CrashLoopBackOff` por comando inexistente `queue:health`; `trivy-action@master`; 0 actions fijadas a SHA; `vendor/` (15,368 archivos / 242 MB) rastreado en Git. |
| 12 | **Módulo IA, GDPR & Higiene Documental** | 3% | **4.5 / 10** | 🟠 Alto | SSRF/LFI en `GeminiService`/`OpenAIService`, envío de PII fiscal sin redactar a Gemini Free Tier, conflicto legal GDPR vs. retención tributaria de 5 años CNPT Art. 109, paquetes fantasma en docs (Horizon, Octane, Reverb, Pennant, OpenTelemetry). |
| — | **CALIFICACIÓN GLOBAL PONDERADA** | **100%** | **5.4 / 10** | 🔴 **NO APTO PROD** | **Arquitectura base rica y recuperable; requiere sprint dedicado de endurecimiento P0/P1 antes de tráfico fiscal/financiero real.** |

### 1.3 Evolución Histórica Verificada de Auditorías (Noviembre 2025 → Diciembre 2026)

| Fecha | Documento de Referencia | Versión / Rama | Nota Declarada | Hallazgos Reportados | Lectura Forense Retrospectiva |
|---|---|---|---:|---|---|
| 22 Nov 2025 | `docs/archive/AUDITORIA_CODEBASE_COMPLETA.md` | Laravel 12.37 | 7.5 / 10 | 419/423 rutas sin RBAC, `config/auth.php` roto | Diagnóstico temprano correcto de brechas base. |
| 22 Feb 2026 | `docs/archive/AUDITORIA_COMPLETA_2026-02-22.md` | `main` (88k LOC) | 6.5 / 10 | 42/86 modelos tenant, 0 modelos cifrados, CQRS parcial | Buena fotografía; detectó `DB::table()` en IA y falta de cifrado. |
| 09 Mar 2026 | `docs/AUDITORIA_TECNICA_2026-03-09.md` | Pre-Roadmap | 7.8 / 10 | 21 hallazgos (5 críticos) | Impulsó fases 13–19 y retiro de CQRS muerto. |
| 24 Mar 2026 | `docs/AUDITORIA_TECNICA_2026-03-24.md` | Post-Fase 21 | 8.9 / 10 | Reporting & Dashboard KPIs | No auditó `phpstan.neon` ni SQLite-only testing. |
| 13 Abr 2026 | `docs/AUDITORIA_TECNICA_2026-04-13.md` | `v5.0.0` (Fase 22) | 9.2 / 10 | 3 críticos cerrados; declara Horizon/OTel/Read Replicas | **Punto de inflación**: certificó componentes cuya dependencia nunca se instaló (`laravel/horizon`, `open-telemetry/sdk`). |
| 01 May 2026 | `docs/AUDITORIA_DEUDA_TECNICA_2026-05-01.md` | `v5.0.2` | 8.0 / 10 | 9 hallazgos (0 críticos, 2 altos) | Detectó deuda en IA/DTOs pero pasó por alto `AppleAuthController`, Hacienda XAdES/Clave, `BelongsToTenant`, K8s y CVEs. |
| **09 Dic 2026** | **`docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md` (Esta Auditoría)** | **`v5.6.1` (`ba664d1b`, 109.8k LOC)** | **5.4 / 10** | **118 hallazgos únicos verificados (`38` P0 Críticos · `39` P1 Altos · `29` P2 Medios · `12` P3 Bajos)** | **Primera auditoría adversarial forense 100% código + runtime + supply chain + regulatorio CR. La caída en nota NO refleja retroceso del producto, sino eliminación total del sesgo optimista.** |

### 1.4 Top 15 Showstoppers de Producción (Bloqueantes Go/No-Go)

1. **`SEC-01` (CVSS 9.8) — Bypass total de Autenticación y MFA vía Apple Sign-In:** `AppleAuthController.php:83-99` decodifica el `id_token` con `base64_decode()` sin verificar firma criptográfica JWKS ni `iss`/`aud`/`exp` → toma total de cuenta de cualquier usuario o Super Admin en 1 petición HTTP.
2. **`SEC-02` (CVSS 9.4) — Inyección y Secuestro Cross-Tenant vía `empresa_id` fillable:** `BelongsToTenant.php:21-29` solo asigna `empresa_id` si viene vacío y no tiene hook `updating`; 55 modelos + 25 FormRequests aceptan `empresa_id` del cliente.
3. **`SEC-03` (CVSS 9.6) — Escalada de Auto-Registro SSO a Super Administrador:** Google/Apple SSO asignan `Administrador` (los 378 permisos sobre tablas `roles`/`permisos` globales) y `POST /api/usuarios/{usuario}/roles` permite asignar `Super Administrador` sin verificar tenant ni rol del actor.
4. **`SEC-05` (CVSS 9.1) — Open Redirect OAuth con Robo de Sanctum Bearer Token:** `GoogleAuthController.php:34,182` y `AppleAuthController.php:33,190` redirigen `?token=<bearer>` a cualquier `redirect_origin` suministrado por un atacante.
5. **`SEC-06` (CVSS 9.1) — SSRF sin Filtro en Webhooks del Portal + Exfiltración vía Redirect 307:** `StoreTenantWebhookRequest` omite `ValidateWebhookUrlRule`; `DeliverWebhookJob.php:117` sigue redirects a `169.254.169.254` / `127.0.0.1:8000/api/metrics` y guarda 2,000 bytes de la respuesta en `webhook_logs`.
6. **`DOM-01` / `DOM-02` / `DOM-04` (Regulatorio DGT) — 100% de Facturas Electrónicas Inválidas ante Hacienda v4.4:** `ClaveNumericaGenerator.php:29` antepone `'5'` + `dmY` en lugar de `'506'` + `dmy`; `XadesEpesSigner` ejecuta doble `Carbon::now()` y usa política fake `DGT-R-000-2024.pdf` + hash corrupto de 88 chars; `XmlComprobanteBuilder` coloca `ProveedorSistemas` en posición incorrecta; `ConsultarEstadoComprobanteJob` lee `$data['estado']` en vez de `ind-estado`.
7. **`DOM-05` / `DB-03` (Financiero) — Corrupción de Saldos CxC/CxP, Desbordamiento CRC y Crédito Fiscal Ilegal D-104:** `PagoService` nunca actualiza `monto_pendiente`; `ventas.monto_total_venta`, `detalle_asientos.debe/haber`, `pagos.monto` y `pagos_nomina.*` son `decimal(10,2)` (techo ₡99.99M); `fe_linea_impuestos.exoneracion_porcentaje` `decimal(4,2)` rechaza exoneraciones del `100.00%`; `TaxReportingService` declara crédito IVA de Órdenes de Compra (ilegal bajo Ley 9635 Art. 21) sin convertir USD a CRC.
8. **`SEC-04` / `DB-05` (Fraude + Integridad) — Emisión Gratuita de Tiquetes de Transporte + Bloqueo Permanente de Asientos:** `TransportSelfServiceTicketService.php:308` fija `$estadoCobro = 'confirmado'` permitiendo crear boletos `'Vendido'/'pagado'` sin pagar ni autenticarse; `unique_horario_asiento` en `tiquetes_detalle` impide revender cualquier asiento cancelado o cambiado.
9. **`OPS-01` / `OPS-02` (Secretos & Deploy Destructivo):** `.dockerignore` incluye `aws-pem/Senselab-key-holder.pem` y certificados `.p12` en cada build Docker; `deploy-production.yml` y `deploy-staging.yml` sobrescriben `.env` con `APP_KEY` nuevo y borran certificados vía `rsync --delete`.
10. **`PERF-01` / `PERF-02` / `PERF-03` (Runtime & Colas):** `Dockerfile.frankenphp:65` activa worker mode sin `laravel/octane` (crash-loop + riesgo de fuga de tenant); `queues_are_tenant_aware_by_default => true` falla los 10 jobs sin `NotTenantAware`; `retry_after=90 < timeout=600` provoca doble ejecución en colas.
11. **`PERF-04` / `PERF-05` (Caché & Rate Limiting):** `HasCacheableQueries` envenena `tenant_0:*` en rutas `auth.apikey`; `ThrottleRequestsWithRetryAfter` corre antes de `auth:sanctum` degradando a todos los usuarios autenticados a límite guest `30 req/min` + bloqueo de IP 1h.
12. **`SEC-07` / `DOM-14` (SQLi + Conflicto Legal CNPT vs. GDPR):** `DataRetentionPolicy` ejecuta SQL sin whitelist de tablas/columnas/operadores sobre todos los tenants y permite `hard_delete` de facturas/asientos violando la retención fiscal obligatoria de 5–10 años (CNPT Art. 51/109).
13. **`API-01` / `API-02` / `API-03` (Contratos & Rutas Rotas):** 11 rutas vivas devuelven HTTP 200 silencioso con modelos vacíos por desajuste de implicit route-model binding; 2 rutas 100% sombreadas; 176 operaciones OpenAPI fantasma (25.7%) exportadas al contrato TypeScript; `ContentController` falla 500 consultando tabla inexistente `facturas` y filtra `clientes` cross-tenant.
14. **`OPS-04` / `OPS-05` (Supply Chain & QA Theater):** **56 CVEs activos** (`33` en Composer incl. `laravel/framework v12.70.2`, `23` en pnpm vía `surge`→`tar`), `phpstan.neon` con 42 supresiones comodín, 0 tests contra MySQL/PostgreSQL en CI y `kubernetes/base/jobs.yaml:88` en `CrashLoopBackOff` por `php artisan queue:health` inexistente.
15. **`SEC-08` (Credenciales en Migraciones Públicas):** `2026_06_15_000000_reset_admin_passwords.php` y `2026_06_16_000000_align_production_founder_emails.php` contienen contraseñas administrativas en texto plano dentro de migraciones versionadas en Git.

### 1.5 Fortalezas Arquitectónicas Genuinas Verificadas en Código

Una auditoría rigurosa también reconoce los pilares sólidos ya construidos que acelerarán enormemente la remediación:
* ✅ **Implementación criptográfica sólida de MFA TOTP (`app/Services/Auth/MfaService.php`, `MfaChallengeService.php`):** `mfa_secret` y `mfa_recovery_codes` utilizan casts `'encrypted'` nativos y `$hidden`; protección atómica anti-replay TOTP mediante `UPDATE` condicional sobre `mfa_last_used_step` (`L162-172`); códigos de respaldo hasheados con SHA-256 y validados con `hash_equals()` bajo `lockForUpdate()` (`L183-206`); challenges opacos de 64 caracteres hasheados en caché con TTL 5 min y bloqueo tras 5 intentos.
* ✅ **Ciclo de vida seguro de API Keys B2B (`app/Services/TenantApiKeyService.php:45-126`):** Solo persiste el hash SHA-256 (`token_hash`), enmascara claves en listados y valida tanto `api_keys.activo` como `empresa.activo`.
* ✅ **Cabeceras de seguridad OWASP (`app/Http/Middleware/SecurityHeaders.php`):** Emite `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store` en `/api/*`, HSTS preload en producción, CSP estricto de API (`default-src 'none'; frame-ancestors 'none'`) y `Permissions-Policy`.
* ✅ **Migración 100% a PHP 8 Attributes en OpenAPI:** `0` docblocks legacy `@OA\*` en `app/` — todos los controladores documentados utilizan `#[OA\*]` modernos (lo que simplifica corregir el drift de rutas).
* ✅ **Seguridad XML en `BccrIndicadoresService.php:295,303` y guardias `bcmath` en `bootstrap/app.php:3-11`:** Buen patrón de referencia (`LIBXML_NONET | LIBXML_NOCDATA`, guardia estricta de `ext-bcmath` en producción y `hash_equals()` para `CADDY_ASK_TOKEN`).
* ✅ **Registro explícito de 81 Policies en `AuthServiceProvider.php`** y adopción correcta de `authorizeResource()` en `ReservaController.php:23`.
* ✅ **Riqueza de dominio ERP & volumen de pruebas:** 109 modelos, 704 rutas y 190 archivos de pruebas (40,222 LOC) ofrecen una base funcional muy amplia sobre la cual ejecutar un endurecimiento quirúrgico sin reescribir desde cero.

---

## Capítulo 2 — Radiografía Cuantitativa Exacta del Codebase y Mapa Arquitectónico Real

### 2.1 Censo Exacto por Capa (Verificado Automatizadamente el 2026-12-09)

| Capa / Directorio | Archivos PHP | Líneas de Código (LOC) | % de `app/` | Observación Forense |
|---|---:|---:|---:|---|
| `app/Http/Controllers` | **112** | **34,196** | 31.1% | 109 controladores concretos + `Controller`, `ApiController`, `ApiConstants`. Capa más pesada (síntoma de violación parcial de Regla 2). |
| `app/Services` | **103** | **26,294** | 23.9% | 101 servicios concretos + `BaseService` + `AIServiceInterface` (incl. 10 servicios IA, Hacienda FE, APIs CR). |
| `app/Models` | **109** | **14,065** | 12.8% | 57 con `BelongsToTenant`, 65 con `HasCustomSoftDeletes`, 0 con traits de encriptación propios, 1 (`Usuario`) con cast `'encrypted'`. |
| `app/Http/Requests` | **232** | **13,124** | 11.9% | 25 aceptan `empresa_id` del cliente (`SEC-02`); faltan 15 FormRequests para los 4 controladores IA en `Api/V1/AI/`. |
| `app/DTOs` | **76** | **4,329** | 3.9% | **61 de 76 (80.3%) son código muerto** (0 referencias en `app/`). |
| `app/Http/Resources` | **81** | **4,003** | 3.6% | 10 contienen trampas N+1 verificadas sin `whenLoaded()` / `relationLoaded()`. |
| `app/Policies` | **82** | **3,026** | 2.8% | 81 registradas explícitamente en `AuthServiceProvider` + `BasePolicy`. |
| `app/Jobs` | **10** | **2,155** | 2.0% | **0/10** declaran `NotTenantAware`/`TenantAware`; 3 jobs de Hacienda caen en cola `default`. |
| `app/Traits` | **13** | **2,142** | 2.0% | `UseReadReplica`, `HasEncryptedAttributes` y `EncryptsAttributes` tienen 0 usos en `app/`. |
| `app/Http/Middleware` | **14** | **1,497** | 1.4% | Fallas graves de orden global (`ThrottleRequestsWithRetryAfter`, `LogRequest`, `ETagMiddleware`). |
| `app/Console/Commands` | **9** | **1,476** | 1.3% | Comandos de scaffolding (`FixModelTimestamps`, `InstallSecurityFeatures`) siguen registrados en prod. |
| `app/Http/Schemas` | **34** | **1,212** | 1.1% | 34 schemas OpenAPI exportados a `senselab-api.types.d.ts`. |
| `app/Providers` | **3** | **559** | 0.5% | `AppServiceProvider`, `AuthServiceProvider`, `ObserverServiceProvider`. |
| `app/Observers` | **4** | **541** | 0.5% | `AuditObserver`, `ProductoObserver`, `PermisoObserver`, `RolObserver`. |
| `app/Exceptions` | **15** | **530** | 0.5% | 3/15 clases (`FacturacionElectronicaException`, `NominaException`, `ReservaException`) son código muerto. |
| `app/Rules` | **3** | **401** | 0.4% | `ValidateWebhookUrlRule` omitida en webhooks del portal tenant (`SEC-06`). |
| `app/Events` + `Listeners` | **7** | **130** | 0.1% | 6 Events + 1 Listener (`DispatchWebhookListener`, síncrono en el request/TX). |
| `app/Multitenancy` + `Mail` | **2** | **150** | 0.1% | `HeaderSubdomainTenantFinder` sin caché + 1 Mailable. |
| **SUBTOTAL `app/`** | **909** | **109,830** | **100.0%** | — |
| `database/migrations` | **119** | **6,829** | — | 112 tablas creadas; 2 migraciones con credenciales y `down()` vacío; 1 incompatible con PostgreSQL. |
| `database/factories` + `seeders` | **168** | **5,653** | — | 94 factories (16 modelos sin factory, 1 `UserFactory` roto) + 74 seeders (`PermisosSeeder` = 378 permisos). |
| `routes/` + `config/` | **48** | **6,498** | — | 710 rutas totales (`704` `/api/*` en 19 archivos), 26 configs con 311 `env()` (`186–190` faltantes en `.env.example`). |
| `tests/` (`Unit` + `Feature` + `Contract` + base) | **190** | **40,222** | — | `73` Unit (`15,635` LOC) + `108` Feature (`22,889` LOC) + `8` Contract (`1,012` LOC) + `TestCase` (`686` LOC) + `5` k6 JS. **Ratio test/código: 36.6%**. |
| **Higiene del Repositorio Git** | — | — | — | **`.git`: 149 MB** · **`vendor/`: 242 MB (`15,368` archivos RASTREADOS en Git!)** · **`storage/`: 122 MB** · **`7` PDFs en raíz (8.3 MB)** |

### 2.2 Topología Arquitectónica Real y Puntos de Ruptura Verificados

```mermaid
flowchart TD
    Client["Cliente Web / Movil / B2B / Atacante"] --> CF["Cloudflare Edge / Internet"]
    CF --> Caddy["Caddy TLS (:443 Custom Domains SIN @internal_only)"]
    Caddy -->|"Custom Domain -> Vite :5173 (BUG)"| Vite["127.0.0.1:5173 (Dev Server)"]
    Caddy -->|"CF-Connecting-IP spoofing -> 127.0.0.1"| Runtime["PHP-FPM / FrankenPHP (Worker SIN Octane = Crash/Leak)"]

    subgraph MW["Pipeline Middleware Global (bootstrap/app.php) — Orden Deficiente"]
        direction TB
        M1["1. TrustCloudflareProxy (confia en RFC1918)"]
        M2["2. ThrottleRequestsWithRetryAfter (antes de auth -> 30 req/min guest + regex '/')"]
        M3["3. RequestMetricsMiddleware (raw path -> explosion cardinalidad Redis)"]
        M4["4. LogRequest (web guard -> user=null + loguea query string PII)"]
        M5["5. ETagMiddleware (304 elimina SecurityHeaders)"]
        M6["6. auth:sanctum / auth.apikey / CheckPermission (84 rutas sin RBAC)"]
        M1 --> M2 --> M3 --> M4 --> M5 --> M6
    end

    Runtime --> MW

    subgraph AppLayer["Capa Aplicacion (109 Controllers · 101 Services · 109 Models)"]
        direction LR
        Thin["56 Controllers Thin (51.4%)"] --> Services["101 Services (487 float casts)"]
        Fat["53 Controllers Hibridos/Fat (48.6%)"] -->|"Bypass Regla 2 + DB::table"| DB
        Services --> Models["109 Models (55 fillable empresa_id · 0 cifrado)"]
        AI["7 Controllers AI (0 RBAC · 15 Validator::make)"] -->|"PII a Gemini Free + SSRF/LFI"| ExtAI["Gemini Free / OpenAI"]
        Hac["Hacienda v4.4 (Clave '5'+dmY · XAdES roto)"] --> ExtHac["Ministerio de Hacienda CR"]
    end

    MW --> AppLayer

    subgraph DataLayer["Capa Datos & Async (Spoke Failures)"]
        DB[("MySQL 8 (2x PDO con read=[] · 97 CASCADE · decimal 10,2)")]
        Redis[("Redis Unico 256MB (allkeys-lru · Sin Auth · DB0 Colas + DB1 Cache)")]
        Queue["Queue Worker (0/10 NotTenantAware · retry_after 90s < timeout 600s)"]
    end

    Models --> DB
    Services --> Redis
    Services --> Queue
    Queue --> DB
    Queue --> Redis
```

---

## Capítulo 3 — Scorecard de Cumplimiento: Las 4 Reglas Obligatorias de Antigravity

Las cuatro reglas de [`.antigravity-rules.md`](../.antigravity-rules.md) gobiernan el desarrollo del repositorio. A continuación se audita su cumplimiento real contra evidencia de código fuente:

| Regla | Requisito Obligatorio | Declarado en Docs | Veredicto Forense Real | Brechas Cuantificadas |
|---|---|---|---|---|
| **Regla 1: Multi-Tenancy** | Todos los modelos con datos de cliente usan `BelongsToTenant` + columna `empresa_id` (excepción: catálogos globales) | "100% verificado (`57` modelos)" | 🔴 **NO CUMPLE** | 1) `BelongsToTenant.php:12-29` es bypasseable en `create()` (55 modelos + 25 FormRequests aceptan `empresa_id`), carece de guard en `updating`, es fail-open si tenant es `null` y usa `empresa_id` sin calificar tabla.<br>2) **Modelos críticos de cliente SIN `BelongsToTenant` ni `empresa_id`**: `FeOAuthToken` (robo de tokens Hacienda), `AuditLog`, `GdprDeletionRequest`, `DataRetentionPolicy`, `NominaEmpleado`, `TenantUsage` (solo string).<br>3) `Usuario` omite `BelongsToTenant` y falla aislamiento en `RolUsuarioController::store`.<br>4) `roles`/`permisos` globales editables por cualquier tenant `Administrador`.<br>5) `DB::table('clientes')` sin `empresa_id` en `ContentController`, `Producto::withoutGlobalScopes()->update()` sin `empresa_id` en `EntradaInventarioService:180` y `OrdenCompraService:741`, `HasCacheableQueries` en `tenant_0:*`, y `ReportExportService` sobrescribiendo archivos entre tenants. |
| **Regla 2: Service Layer** | Controladores sin lógica de negocio ni manipulación directa de BD; inyectar Services en constructor | "100% Regla 2 en 110 controladores (`0 $request->validate()`, `0 DB::beginTransaction()`)" | 🔴 **NO CUMPLE** | 1) `0 DB::beginTransaction()` en controladores ✅ (**cumplido**).<br>2) Solo **56 / 109 (51.4%)** controladores concretos cumplen Regla 2.<br>3) **24 controladores de negocio** no inyectan ningún Service y ejecutan CRUD/writes/Stripe/Mail/Cache directamente (`TenantSubscriptionController` 625 LOC / 11 writes, `GdprController` 485 LOC, `TipoCuentaController` 535 LOC, `DetalleAsientoController` 539 LOC, `GoogleAuthController`/`AppleAuthController`, etc.).<br>4) **26 controladores híbridos** mezclan Services con queries/writes directos (`HaciendaController` 18 queries/writes, `ContentController` 11 `DB::table()`, `CabysController` 1 `DB::table()`, `CabyController`, `PagoNominaController`, `ComprobanteElectronicoController`).<br>5) **15 validaciones inline `Validator::make()`** siguen activas en los 4 controladores de `Api/V1/AI/`. |
| **Regla 3: OpenAPI / Swagger Activa** | Cada endpoint nuevo/modificado con atributos PHP 8 `#[OA\*]` sincronizados y documentación actualizada | "100% `#[OA\*]` (`0` legacy `@OA\`), `457` endpoints sincronizados" | 🟠 **PARCIAL / ROTO EN CONTRATO** | 1) `0` anotaciones `@OA\` legacy ✅ (**cumplido**).<br>2) **176 / 684 operaciones OpenAPI (25.7%) son rutas FANTASMA** que devuelven 404/405 en Laravel (137 por rutas `#[OA\*]` en singular vs. `apiResource` en plural, 34 de 3 controladores y 15 métodos desmontados, 5 verbos HTTP erróneos) — todas exportadas a `docs/api/senselab-api.types.d.ts`!<br>3) **244 / 752 operaciones vivas (32.4%) no están documentadas** (`67` `PATCH` + `177` no-`PATCH`).<br>4) **2 colisiones de plantillas OpenAPI §4.7.9** (`/api/cabys/{codigo}` vs `{id}`, `/api/empresas/{id}` vs `{empresa}`).<br>5) **`public/docs/api-docs.json` congelado en `v1.0.0`** (253 paths / 462 ops), servido directamente por Nginx/Caddy sobre `/docs/`. |
| **Regla 4: Zero Placeholders** | Prohibir TODOs, mockups, respuestas simuladas o atajos en código de producción | "Último mock eliminado en v5.4.3" | 🔴 **NO CUMPLE** | **7 violaciones activas en código de producción verificadas:**<br>1) `TenantSubscriptionController.php:27-28,443-464`: `// Modo Simulado (Bypass...)` otorga plan `enterprise` gratis si falta `STRIPE_SECRET`.<br>2) `TransportSelfServiceTicketService.php:308`: `$estadoCobro = 'confirmado'` hardcodeado sin consultar pasarela bancaria.<br>3) `DataRetentionPolicy.php:285-294`: `executeArchive()` devuelve `'Archivado pendiente de implementación'` con `success => true`.<br>4) `PeriodoNominaService.php:167-195`: `procesar()` promete generar pagos de nómina pero solo cambia `estado => 'Procesado'`.<br>5) `ProcesarRespuestaHaciendaJob.php:217-260`: `enviarNotificaciones()` y `ejecutarHooks()` son stubs con llamadas comentadas.<br>6) `ContentGeneratorService.php:294`: prompt literal `7. Incluir datos bancarios para pago (placeholder)`.<br>7) `VentaService.php:93` (`'310112345678'` cédula ficticia) y `XadesEpesSigner.php:62` (`DGT-R-000-2024.pdf` URL placeholder). |

---

## Capítulo 4 — Auditoría Red-Team de Seguridad, Multi-Tenancy, RBAC y OWASP API Top 10 (2023)

### 4.1 Matriz de Cumplimiento OWASP API Security Top 10 (2023)

| Categoría OWASP API 2023 | Estado Real | Severidad Máxima | Hallazgos Verificados Mapeados |
|---|---|---|---|
| **API1:2023** Broken Object Level Authorization (BOLA / IDOR) | 🔴 **Fallido** | **CRÍTICO** | `SEC-02` (55 modelos `empresa_id` fillable + 25 FormRequests), `SEC-03` (`RolUsuarioController` sin tenant), `SEC-04` (`changeTrip` cross-tenant), `SEC-07` (`AuditLog`/`GDPR` global), `SEC-09` (`ContentController` `DB::table('clientes')`), `SEC-10` (`EmpresaController::index`, `withoutGlobalScopes()`), `SEC-11` (`X-Senselab-Tenant-Id`), `SEC-14` (`releaseSeat` sin ownership), `PERF-04`/`PERF-10` (`tenant_0:*`, `ReportExportService`). |
| **API2:2023** Broken Authentication | 🔴 **Fallido** | **CRÍTICO** | `SEC-01` (Apple JWT sin verificación de firma JWKS = 1-request Super Admin ATO), `SEC-05` (Open Redirect OAuth con token en query + bypass MFA en Google/Apple SSO), `SEC-19` (login permitido en tenant suspendido + crash `TransientToken`). |
| **API3:2023** Broken Object Property Level Authorization (BOPLA) | 🔴 **Fallido** | **CRÍTICO** | `SEC-02` (`empresa_id` en `$fillable` y `Update*Request`), `DB-07` (`eliminado` en `$fillable` de modelos de transporte/webhooks/reportes), `DOM-05` (`AsientoContableService` permite `'estado' => 'Mayorizado'` en `crear`/`actualizar`, `CuentaPorCobrarService` permite sobrescribir saldos), `SEC-14` (`user_id` spoofing en body de transporte). |
| **API4:2023** Unrestricted Resource Consumption | 🔴 **Fallido** | **ALTO** | `SEC-17` / `PERF-05` (regex roto en `ThrottleRequestsWithRetryAfter`, 35 rutas sin throttle incl. OAuth/GDPR/Reservas, 38 endpoints IA sin cuota de tokens por tenant, Redis OOM DoS vía `RequestMetricsMiddleware`), `SEC-14` (sin límite de `holdSeat` por sesión/IP), `CVE-2026-142610`/`142612`. |
| **API5:2023** Broken Function Level Authorization (BFLA) | 🔴 **Fallido** | **CRÍTICO** | `SEC-03` (tenant `Administrador` con los 378 permisos sobre `roles`/`permisos` globales y auto-asignación de `Super Administrador`), `SEC-13` (84 rutas autenticadas con 0 RBAC incl. cancelar inventario, activar/finalizar presupuestos, webhooks del portal y 38 rutas IA + 11 `apiResource` con lógica `OR` + caché de permisos obsoleto 1h), `SEC-18` (8 slugs ingleses inexistentes en `PermisosSeeder`). |
| **API6:2023** Unrestricted Access to Sensitive Business Flows | 🔴 **Fallido** | **CRÍTICO** | `SEC-04` (emisión gratuita de tiquetes `'Vendido'/'pagado'` y disparo no autenticado de webhooks de reembolso en `verifyFailedBooking`), `SEC-11` (bypass gratuito a plan `enterprise` en `upgradeSubscription` + `EnforceTenantPlanLimits` ignora `status !== 'active'`). |
| **API7:2023** Server Side Request Forgery (SSRF) | 🔴 **Fallido** | **CRÍTICO** | `SEC-06` (0 validación SSRF en `Store/UpdateTenantWebhookRequest` y `WebhookService::probar()`; redirects 307 seguidos en `DeliverWebhookJob` con respuesta interna guardada en `webhook_logs.respuesta`; bypass DNS rebinding/IPv6/puertos), `DOM-12` (SSRF + LFI arbitraria en `GeminiService::prepareImageData()` / `OpenAIService::prepareImageContent()`). |
| **API8:2023** Security Misconfiguration | 🔴 **Fallido** | **CRÍTICO** | `SEC-07` (`DataRetentionPolicy` SQLi), `SEC-08` (credenciales hardcoded en migraciones/seeders/`.env.testing`/`init.sql`), `SEC-12` (`TrustCloudflareProxy` + Caddy `:443` IP spoofing), `SEC-15` (`BaseService::applyOrdering` SQLi), `SEC-16` (secretos en texto plano + bug mutador `ConfiguracionApi`), `OPS-01` (`.dockerignore` filtra `.pem`/`.p12`), `OPS-04` (`56` CVEs activos). |
| **API9:2023** Improper Inventory Management | 🟠 **Deficiente** | **ALTO** | `API-02` (176 ops fantasma en OpenAPI/TS, `public/docs/api-docs.json` congelado en `v1.0.0`), `API-04` (4 esquemas de versionado `/api`, `/api/v1`, `/api/v5`, `/api/auth/v5` + 21 grupos de rutas duplicadas), `DB-01` (`hacienda_comprobantes` duplicado y activo en `/api/v1/hacienda/*`), 3 controladores con `#[OA\*]` sin montar. |
| **API10:2023** Unsafe Consumption of APIs | 🟠 **Deficiente** | **ALTO** | `DOM-04` (`ProcesarRespuestaHaciendaJob.php:154` `simplexml_load_string` sin `LIBXML_NONET`, `FirmaDigitalService`/`XadesEpesSigner` `loadXML` sin `LIBXML_NONET`), `DOM-11` (`CostaRicaPublicApiService` exoneraciones fail-open y `AresepTransportService` 100× parseFloat, sin circuit breakers), `DOM-12` (prompt injection directo/indirecto en servicios IA). |

### 4.2 Diagrama de Cadenas de Explotación Críticas (Red-Team Kill Chains)

```mermaid
flowchart LR
    subgraph KC1["Kill Chain 1: Toma Total de Super Admin sin Credenciales (SEC-01)"]
        A1["Atacante Remoto (Sin Auth)"] -->|"JWT forjado sin firma: email=admin@scisenselab.com"| A2["POST /api/apple/callback (AppleAuthController:89)"]
        A2 -->|"base64_decode sin JWKS ni MFA"| A3["Sanctum Bearer Token Super Admin"]
    end

    subgraph KC2["Kill Chain 2: Escalada Auto-Registro SSO -> Plataforma Global (SEC-03 + SEC-07)"]
        B1["Google SSO Gratuito"] -->|"Asigna rol Administrador (378 permisos)"| B2["POST /api/usuarios/{id}/roles (Sin verificar tenant ni Super Admin)"]
        B2 -->|"Asigna rol_id=1 Super Administrador"| B3["POST /api/permisos + ComplianceDashboard"]
        B3 -->|"AuditLog sin empresa_id + DataRetentionPolicy SQLi"| B4["Lectura y Borrado Global Multi-Tenant"]
    end

    subgraph KC3["Kill Chain 3: SSRF a Metadatos Cloud / Metricas Internas (SEC-06)"]
        C1["Usuario Bajo Privilegio"] -->|"POST /api/v5/tenant/webhooks (0 RBAC, 0 SSRF rule)"| C2["URL: http://169.254.169.254 o 307 Redirect"]
        C2 -->|"DeliverWebhookJob sin withoutRedirecting()"| C3["webhook_logs.respuesta guarda 2,000 bytes internos"]
        C3 -->|"GET /api/webhooks/{id}/logs"| C4["Exfiltracion de Credenciales IAM / Metricas"]
    end

    subgraph KC4["Kill Chain 4: Spoofing IP Cloudflare via Custom Domain (SEC-12)"]
        D1["Atacante Externo"] -->|"Header CF-Connecting-IP: 127.0.0.1 a dominio custom :443"| D2["Caddy :443 (Sin @internal_only ni strip header)"]
        D2 -->|"TrustCloudflareProxy reescribe REMOTE_ADDR=127.0.0.1"| D3["Bypass ProtectMetricsEndpoint + caddyAsk + Rate Limit"]
    end
```

---

### 4.3 Catálogo Forense de Hallazgos de Seguridad (`SEC-01` a `SEC-21`)

#### 🔴 `SEC-01` — Bypass Total de Autenticación y MFA vía Apple Sign-In `id_token` Sin Verificación Criptográfica
* **Severidad:** CRÍTICO (CVSS 9.8) · **OWASP:** API2:2023 · **Ubicación:** `app/Http/Controllers/API/AppleAuthController.php:76-99, 179` (`routes/api/auth.php:38`)
* **Análisis Técnico:** `handleCallback()` recibe `id_token` en un endpoint público (`POST /api/apple/callback`), lo divide por `.` (`L83`) y ejecuta directamente `json_decode(base64_decode(... $parts[1]), true)` (`L89`). **Jamás verifica la firma RS256 contra las claves públicas JWKS de Apple (`https://appleid.apple.com/auth/keys`), ni valida `iss`, `aud`, `exp`, `nonce` ni `email_verified`, ni verifica `$usuario->mfa_enabled`.** Acto seguido busca `Usuario::where('email', $email)->first()` (`L99`) y emite un Sanctum Bearer token (`L179`).
* **Escenario de Explotación:** Un atacante no autenticado construye `base64url({"alg":"none"}).base64url({"email":"admin@scisenselab.com"}).sig`, lo envía por `POST /api/apple/callback` y obtiene acceso inmediato como cualquier usuario o Super Administrador de la plataforma, anulando contraseña y MFA.
* **Remediación de Producción (extraer a `AppleOAuthService` — Regla 2):**
```php
// app/Services/Auth/AppleOAuthService.php
$jwks = Cache::remember('oauth:apple:jwks', 3600, static function (): array {
    return Http::timeout(5)->connectTimeout(2)
        ->get('https://appleid.apple.com/auth/keys')
        ->throw()
        ->json();
});

$keys = \Firebase\JWT\JWK::parseKeySet($jwks);
// Enforce RS256 strictly; JWT::decode validates signature, exp, nbf
$claims = \Firebase\JWT\JWT::decode($idToken, $keys);

if (($claims->iss ?? null) !== 'https://appleid.apple.com'
    || ($claims->aud ?? null) !== config('services.apple.client_id')
    || empty($claims->email)
    || !filter_var($claims->email_verified ?? false, FILTER_VALIDATE_BOOL)) {
    throw new \Illuminate\Auth\AuthenticationException('Invalid Apple identity token.');
}
// Luego delegar a AuthService para validar usuario.activo, empresa.activo y reto MFA.
```

#### 🔴 `SEC-02` — Inyección y Reasignación Cross-Tenant vía `empresa_id` en `$fillable` + `BelongsToTenant` Bypasseable
* **Severidad:** CRÍTICO (CVSS 9.4) · **OWASP:** API1:2023 / API3:2023 · **Ubicación:** `app/Traits/BelongsToTenant.php:12-29, 40-53`; **55/57** modelos `BelongsToTenant` (`+ Usuario` = 56) declaran `'empresa_id'` en `$fillable`; **25 FormRequests** validan `empresa_id` enviado por el cliente (`16` `Store*Request` + `7` `Update*Request`, p. ej. `StoreClienteRequest.php:33`, `StoreProductoRequest.php:33`, `UpdateCuentaBancariaRequest.php:33`, `UpdateDeclaracionTributariaRequest.php:30`, `UpdateMovimientoBancarioRequest.php:31`, `UpdatePlanillaCcssRequest.php:30`, `UpdateRetencionImpuestoRequest.php:30`, `UpdateMensajeHaciendaRequest.php:30`, `UpdateZonaGeograficaRequest.php:33`).
* **Análisis Técnico:**
  1. **Bypass en `creating` (`L21-29`):** Usa `if (empty($model->empresa_id))` — si el atacante incluye `"empresa_id": 1` en el payload JSON, `empty()` es `false` y el trait **respeta el `empresa_id` malicioso**, inyectando registros en el tenant víctima.
  2. **Transferencia de propiedad en `updating`:** No existe ningún hook `updating`. En los 7 `Update*Request` que aceptan `empresa_id`, un usuario de Tenant B puede actualizar un registro propio con `"empresa_id": 1` y traspasarlo al Tenant A.
  3. **Global Scope fail-open y columna sin calificar (`L12-18`):** Si `resolveTenantId()` devuelve `null` (rutas públicas, jobs, CLI, usuario sin empresa), **no aplica ningún `WHERE`**, exponiendo filas de todos los tenants. Además `$builder->where('empresa_id', $tenantId)` (`L16`) sin calificar tabla provoca `SQLSTATE[23000]: 1052 Column 'empresa_id' is ambiguous` en cualquier `JOIN` entre dos tablas multi-tenant.
* **Remediación de Producción:** Eliminar `'empresa_id'` de los 25 FormRequests y endurecer `app/Traits/BelongsToTenant.php`:
```php
protected static function bootBelongsToTenant(): void
{
    static::addGlobalScope('tenant', function (Builder $builder) {
        $tenantId = static::resolveTenantId();
        if ($tenantId !== null) {
            $builder->where($builder->qualifyColumn('empresa_id'), $tenantId);
        } elseif (!app()->runningInConsole()) {
            $builder->whereRaw('1 = 0'); // Fail-closed en peticiones HTTP sin contexto de tenant
        }
    });

    static::creating(function ($model) {
        $tenantId = static::resolveTenantId();
        if ($tenantId !== null) {
            $model->setAttribute('empresa_id', $tenantId); // Sobrescribe SIEMPRE input no confiable
        } elseif (empty($model->empresa_id)) {
            throw new \App\Exceptions\MultiTenancyException('Contexto de tenant requerido.');
        }
    });

    static::updating(function ($model) {
        if ($model->isDirty('empresa_id') && $model->getOriginal('empresa_id') !== null) {
            throw new \App\Exceptions\MultiTenancyException('Prohibido transferir registros entre tenants.');
        }
    });
}
```

#### 🔴 `SEC-03` — Envenenamiento Global de RBAC y Escalada de Tenant-Admin a Super Administrador
* **Severidad:** CRÍTICO (CVSS 9.6) · **OWASP:** API5:2023 / API1:2023 · **Ubicación:** `database/seeders/RolesSeeder.php:73-76`, `app/Http/Controllers/API/GoogleAuthController.php:130-135`, `app/Models/Rol.php:23`, `app/Policies/BasePolicy.php:35-49`, `app/Http/Controllers/RolUsuarioController.php:79-88, 124-132`, `app/Services/RolUsuarioService.php:43-46`, `app/Http/Requests/StoreRolUsuarioRequest.php:15-18`, `app/Http/Controllers/API/UsuarioController.php:253-266`, `app/Http/Requests/AsignarRolesRequest.php:23`.
* **Análisis Técnico:**
  1. Todo usuario que se auto-registra por Google/Apple SSO recibe el rol **`Administrador`** en su nueva empresa (`GoogleAuthController.php:130-135`), pero `RolesSeeder.php:74-76` asigna a `Administrador` **los 378 permisos del sistema** (idéntico a `Super Administrador`), incluyendo CRUD sobre las tablas **globales** `roles`, `permisos` y `roles_permisos` (que carecen de `empresa_id`, haciendo que `BasePolicy::ownsResource()` devuelva `true` en `L48`).
  2. **Cadena A (Auto-otorgamiento de permisos de plataforma y destrucción RBAC):** Un tenant recién registrado puede crear permisos (`view audit logs`, `execute retention policies`, `view.admin`), crear un rol `"admin"` (evadiendo `GdprController::hasRole('admin')`) o modificar/quitar permisos del rol global `Super Administrador` (`PUT /api/roles/1`).
  3. **Cadena B (Auto-asignación directa de `Super Administrador`):** `POST /api/usuarios/{usuario}/roles` (`RolUsuarioController::store`) no invoca `$this->authorize`, valida `exists:usuarios,id` y `exists:roles,id` globalmente (`StoreRolUsuarioRequest.php:16-17`), y ejecuta `RolUsuario::create($data)` sin validar que el `usuario_id` pertenezca a la empresa del actor ni impedir asignar `Super Administrador`. Lo mismo ocurre en `UsuarioController::asignarRoles()` (`L253-266`).
* **Remediación:** Separar estrictamente permisos de plataforma (`Super Administrador`) de permisos de tenant (`Administrador` sin permisos de escritura sobre `roles`/`permisos`/`empresas` globales); prohibir asignar `Super Administrador` salvo que el actor ya sea `Super Administrador`; verificar `Usuario::where('empresa_id', $actor->empresa_id)->findOrFail($usuarioId)` e invalidar la caché de permisos del usuario afectado inmediatamente.

#### 🔴 `SEC-04` — Emisión Gratuita de Boletos de Transporte, Robo Cross-Tenant de Viajes y Disparo No Autenticado de Reembolsos
* **Severidad:** CRÍTICO (CVSS 9.3) · **OWASP:** API6:2023 / API1:2023 · **Ubicación:** `routes/api/transporte.php:103-111`, `app/Services/TransportSelfServiceTicketService.php:44-184, 273-421`, `app/Http/Requests/ChangeTripRequest.php:25`.
* **Análisis Técnico:**
  1. `POST /api/v1/transport/tickets/verify-failed-booking` es **público (sin autenticación)**. La línea `308` fija `$estadoCobro = 'confirmado';` sin consultar ninguna pasarela de pago. Con `action = 'reissue'` (`L329-379`), cualquier atacante pasa una `referencia_pasarela` inventada + `horario_ruta_id` + `asiento_numero` libre y genera un boleto confirmado `'estado' => 'Vendido', 'estado_pago' => 'pagado'` **gratis** (y `L311` cae en `empresa_id = 1`).
  2. Con `action = 'refund'` (`L394-421`), cualquiera que conozca/adivine un `codigo_boleto`, `referencia_pasarela` o `session_id` cancela el boleto de otro pasajero y dispara el webhook firmado `transport.booking.refund_triggered` hacia la pasarela.
  3. En `POST /api/v1/transport/tickets/change-trip`: acepta `horas_minimas_anticipacion` desde el cliente (`ChangeTripRequest.php:25`), busca boletos por PK secuencial `orWhere('id', $codigoBoleto)` (`L58`), omite verificar `$newTrip->empresa_id === $ticket->empresa_id` (`L102` — permite mover boletos a buses de otro tenant), y cuando el viaje nuevo es más caro (`$diferencia > 0`) igualmente emite el boleto como `'Vendido'` y `'pagado'` sin cobrar la diferencia (`L157-176`).
* **Remediación:** Retirar `verify-failed-booking` del grupo público (exigir `auth:sanctum` + RBAC o verificación criptográfica server-to-server contra la pasarela de pago real); eliminar `horas_minimas_anticipacion` del Request y `orWhere('id', ...)`; exigir `$newTrip->empresa_id === $ticket->empresa_id`; y dejar el boleto en `'PendientePago'` cuando `$diferencia > 0`.

#### 🔴 `SEC-05` — Open Redirect en OAuth (Google/Apple) con Exfiltración de Sanctum Token en Query String + Bypass de MFA
* **Severidad:** CRÍTICO (CVSS 9.1) · **OWASP:** API2:2023 · **Ubicación:** `app/Http/Controllers/API/GoogleAuthController.php:34-43, 62-72, 83-85, 166, 182-187`, `app/Http/Controllers/API/AppleAuthController.php:33-34, 64-74, 179, 190-195`.
* **Análisis Técnico:** Ambos controladores aceptan `?redirect_origin=https://evil.example` **sin lista blanca**, lo cifran dentro de `state` y tras autenticar redirigen con `redirect()->away($redirectOrigin . '?token=' . $token . '&user=...')`. Cifrar `state` no impide que el atacante genere un enlace legítimo contra `/api/google/redirect?redirect_origin=https://evil.example` y robe el Bearer token en 1 clic. Además, pasar tokens en query strings filtra credenciales en historial, `Referer`, logs de Caddy y `LogRequest.php:62`. Ninguno de los dos controladores verifica `$usuario->mfa_enabled`, `email_verified` ni `$usuario->empresa->activo`.
* **Remediación:** Validar `redirect_origin` estrictamente contra `config('cors.allowed_origins')` (solo `https://` en producción), emitir un código de intercambio opaco de un solo uso (TTL 60s, hasheado en Redis) para canjear vía `POST /api/auth/oauth/exchange`, y delegar la emisión de sesión/MFA a `AuthService`.

#### 🔴 `SEC-06` — SSRF Sin Restricciones en Webhooks del Portal + Bypass por Redirect 307 / DNS Rebinding / IPv6
* **Severidad:** CRÍTICO (CVSS 9.1) · **OWASP:** API7:2023 · **Ubicación:** `app/Http/Requests/StoreTenantWebhookRequest.php:23`, `app/Http/Requests/UpdateTenantWebhookRequest.php:23`, `routes/api/tenant.php:52-56`, `app/Services/WebhookService.php:84-124`, `app/Jobs/DeliverWebhookJob.php:98-117, 224-254`, `app/Rules/ValidateWebhookUrlRule.php:22-73, 173-207, 256-280`.
* **Análisis Técnico:**
  1. `StoreTenantWebhookRequest` y `UpdateTenantWebhookRequest` solo validan `'url'` sin aplicar `ValidateWebhookUrlRule`; `WebhookService::probar()` realiza `Http::post($webhook->url)` sin validar IP/host; y `routes/api/tenant.php:52-56` carece de middleware `permission:`.
  2. Ni `DeliverWebhookJob.php:98-108` ni `WebhookService.php:96-105` llaman a `->withoutRedirecting()`. Un servidor externo que responda `307` hacia `http://169.254.169.254/latest/meta-data/` o `http://127.0.0.1:8000/api/metrics` hace que `DeliverWebhookJob` siga la redirección y **guarde los primeros 2,000 bytes de la respuesta interna en `webhook_logs.respuesta` (`L117`)**, leíble por el atacante en `GET /api/webhooks/{id}/logs`.
  3. `ValidateWebhookUrlRule` solo revisa el primer registro `AAAA` (ignorando `A` y secundarios), omite rangos `fc00::/7`, `fe80::/10`, `::ffff:0:0/96`, `100.64.0.0/10`, calcula mal la máscara IPv6 en `L270` (`ceil($bits / 8)`), y usa lista negra de puertos (permitiendo `2019` Caddy Admin, `2375` Docker, `8000`, `9090`, `10250`). `DeliverWebhookJob::isUrlSafe()` (`L240`) usa `gethostbynamel()` (solo IPv4) sin fijar la IP con `CURLOPT_RESOLVE` (vulnerable a DNS rebinding TOCTOU).
* **Remediación:** Aplicar `ValidateWebhookUrlRule` endurecida (solo `https://` puertos `[443]` en prod, todos los registros `A` + `AAAA`, `FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE` + CGNAT/IPv4-mapped) a ambos FormRequests y crear un `SafeWebhookHttpClient` compartido con `->withoutRedirecting()` y `CURLOPT_RESOLVE` pinning.

#### 🔴 `SEC-07` — Exposición Cross-Tenant de `AuditLog`/`GDPR` y SQL Injection + Borrado Masivo Global en `DataRetentionPolicy`
* **Severidad:** CRÍTICO (CVSS 9.0) · **OWASP:** API1:2023 / API8:2023 · **Ubicación:** `app/Models/DataRetentionPolicy.php:123-149, 204-274, 305-343`, `app/Services/ComplianceDashboardService.php:37-160`, `app/Models/AuditLog.php`, `app/Models/GdprDeletionRequest.php`.
* **Análisis Técnico:** Ninguno de los 3 modelos tiene `empresa_id` ni `BelongsToTenant`. `DataRetentionPolicy` ejecuta `\DB::table($this->table_name)` sin allowlist de tablas ni columnas; mientras `getAffectedRecordsCount()` valida `$operator` contra `ALLOWED_OPERATORS` (`L131`), **`executeHardDelete()` (`L211`), `executeSoftDelete()` (`L251`) y `executeAnonymize()` (`L316`) pasan `$condition['operator']`, `$condition['field']` y `anonymize_columns` (`L328`) SIN validación alguna**, permitiendo SQLi y destrucción de tablas arbitrarias (`usuarios`, `empresas`, `personal_access_tokens`) en todos los tenants. `L329` usa `MD5(id)` reversible; `L286` (`executeArchive()`) es un placeholder no implementado (Regla 4).
* **Remediación:** Agregar `empresa_id` + `BelongsToTenant` a los 3 modelos, imponer una lista blanca estática de tablas/columnas/operadores en un `buildScopedQuery()` centralizado, sustituir `MD5(id)` por `bin2hex(random_bytes(8))` y blindar con retención legal mínima de 5 años (ver §7.6).

#### 🔴 `SEC-08` — Credenciales Administrativas en Texto Plano en Migraciones Públicas, Logs de Seeders e Higiene de Secretos
* **Severidad:** CRÍTICO (CVSS 8.8) · **OWASP:** API8:2023 · **Ubicación:** `database/migrations/2026_06_15_000000_reset_admin_passwords.php:14-31`, `database/migrations/2026_06_16_000000_align_production_founder_emails.php:14-80`, `database/seeders/FoundersSeeder.php:212,216`, `.env.testing:3,21` (rastreado), `.env.docker:25,28,39` (rastreado), `docker/mysql/init.sql:8` (rastreado), `kubernetes/base/secret.yaml:11-25`, `scripts/deploy_gemini_key.sh:53,71-96`.
* **Análisis Técnico:** Las dos migraciones de junio 2026 embeben `<REDACTED_ADMIN_PASSWORD>` dentro de `Hash::make(...)` y resetean las contraseñas de `admin@scisenselab.com` y `deadmooncr@gmail.com` en cada despliegue limpio. `FoundersSeeder.php:212,216` imprime las contraseñas en texto plano en `stdout`/CI incluso en producción. `.env.testing` y `docker/mysql/init.sql` versionan `<REDACTED_DB_PASSWORD>` y `<REDACTED_APP_KEY>`. `scripts/deploy_gemini_key.sh` usa `StrictHostKeyChecking=no` (`L53`), interpola `${GEMINI_KEY}` dentro de `sudo sed` sin escapar (riesgo de inyección y exposición en `ps`/`sudo` logs) e imprime los primeros 10 caracteres de la clave (`L95`).
* **Remediación:** Rotar de inmediato contraseñas de ambos administradores, credenciales DB, `APP_KEY` y llaves SSH; neutralizar las migraciones de reseteo y limpiar historial con `git filter-repo`; eliminar `echo` de contraseñas en `FoundersSeeder`; dejar de rastrear `.env.testing`; migrar K8s a ExternalSecrets/SealedSecrets.

#### 🟠 `SEC-09` — Exfiltración Cross-Tenant de PII en IA `ContentController` y Fallo 500 por Tabla Inexistente `facturas`
* **Severidad:** ALTO · **OWASP:** API1:2023 / API5:2023 · **Ubicación:** `app/Http/Controllers/Api/V1/AI/ContentController.php:54-56, 81, 84, 162, 184, 237, 262, 274, 411`.
* **Análisis Técnico:** `DB::table('clientes')->where('id', $clienteId)->first()` (`L81, L184, L274`) omite `->where('empresa_id', $empresaId)`, permitiendo a cualquier tenant leer datos de clientes ajenos vía `POST /api/ai/content/thank-you`. Las reglas `exists:clientes,id` y `exists:productos,id` operan como oráculo de existencia cross-tenant. Además, `L56, L84, L237, L262` consultan `DB::table('facturas')`, tabla que **no existe** en el esquema (garantizando HTTP 500 `SQLSTATE[42S02]`), y leen columnas inexistentes (`empresa.cedula`, `cliente.cedula`, `producto.categoria`, `producto.precio`).
* **Remediación:** Extraer `ContentContextService` usando modelos Eloquent con `BelongsToTenant` (`Cliente`, `Venta`/`CuentaPorCobrar`, `Producto`) y `Rule::exists(...)->where('empresa_id', $empresaId)`.

#### 🟠 `SEC-10` — Enumeración Global de Tenants (`EmpresaController::index`) y Corrupción de Costos Cross-Tenant (`withoutGlobalScopes()`)
* **Severidad:** ALTO · **OWASP:** API1:2023 · **Ubicación:** `app/Http/Controllers/API/EmpresaController.php:89-117`, `app/Services/EntradaInventarioService.php:180-182`, `app/Services/OrdenCompraService.php:741-743`, `app/Services/ConciliacionBancariaService.php:321-323`, `app/Services/AsientoContableService.php:186-187`.
* **Análisis Técnico:** `EmpresaController::index()` (`L98`) ejecuta `Empresa::query()` sin filtrar por `$request->user()->empresa_id` (y todo tenant `Administrador` posee `ver-empresas`), listando todas las empresas de la plataforma. `EntradaInventarioService.php:180` y `OrdenCompraService.php:741` ejecutan `Producto::withoutGlobalScopes()->where('id', $productoId)->update(['precio_compra' => ...])` sin `->where('empresa_id', $empresaId)`. `ConciliacionBancariaService::conciliarManual()` (`L321`) vincula cualquier `$asientoContableId` sin validar pertenencia al tenant. `AsientoContableService::generarNumeroAsiento()` (`L186`) falla abierto si `$empresaId` es `null`.
* **Remediación:** Restringir `EmpresaController::index()` a `where('id', $user->empresa_id)` salvo `Super Administrador`, y agregar `->where('empresa_id', $empresaId)` a todas las escrituras con `withoutGlobalScopes()`.

#### 🟠 `SEC-11` — Secuestro de Suscripción/Uso vía `X-Senselab-Tenant-Id` y Bypass Gratuito a Plan `Enterprise`
* **Severidad:** ALTO · **OWASP:** API1:2023 / API6:2023 · **Ubicación:** `app/Http/Controllers/API/TenantSubscriptionController.php:24-31, 119-139, 180-183, 442-464, 530-539, 572-584`, `app/Http/Middleware/EnforceTenantPlanLimits.php:59-66, 108-122`.
* **Análisis Técnico:** `getProfile()` (`L119-123`) aún confía en el header `X-Senselab-Tenant-Id` del cliente, permitiendo leer la facturación de otro tenant y sobrescribir su tabla `tenant_usages` (`L180-183`). `upgradeSubscription()` (`L443`) activa el bypass simulado `// Modo Simulado` si falta `STRIPE_SECRET` incluso en `production`/`staging`, otorgando plan `enterprise` (`max_users = 999999`) gratis; `L530` marca `status => 'active'` aunque Stripe devuelva `requires_payment_method`; `EnforceTenantPlanLimits.php:59` otorga cuota ilimitada a `business`/`enterprise` sin verificar `$subscription->status === 'active'`; y `handleStripeWebhook()` (`L581-584`) acepta webhooks sin firma en `staging`.
* **Remediación:** Derivar siempre `$tenantId` desde `$user->empresa_id`, responder `503` si falta Stripe fuera de `local`/`testing`, exigir `$subscription->status === 'active'` en `EnforceTenantPlanLimits` y exigir `STRIPE_WEBHOOK_SECRET` en todo entorno no-local/testing.

#### 🟠 `SEC-12` — IP Spoofing vía `TrustCloudflareProxy` + Caddy `:443` Evadiendo `ProtectMetricsEndpoint`, `caddyAsk` y Rate Limiting
* **Severidad:** ALTO · **OWASP:** API8:2023 · **Ubicación:** `app/Http/Middleware/TrustCloudflareProxy.php:33-43, 60-81`, `docker/caddy/Caddyfile.production:44-48, 93-106`, `app/Http/Middleware/ProtectMetricsEndpoint.php:45-55`, `app/Http/Controllers/API/TenantDomainController.php:140-177`, `config/trustedproxy.php:18-51`.
* **Análisis Técnico:** `TrustCloudflareProxy` confía en `CF-Connecting-IP` y sobrescribe `REMOTE_ADDR` whenever el peer TCP pertenece a RFC1918 (`127.0.0.1`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` — es decir, el propio Caddy/Docker local). El bloque `:443` de dominios personalizados en `Caddyfile.production:93-106` proxya `/api/*` directo a PHP-FPM **sin `@internal_only` y sin limpiar `CF-Connecting-IP`**. Un atacante externo envía `CF-Connecting-IP: 127.0.0.1` a cualquier dominio custom y logra: (1) leer `/api/metrics` y `/api/health/metrics`, (2) enumerar dominios en `/api/internal/caddy/ask` si falta `CADDY_ASK_TOKEN`, y (3) evadir rate limiting/bloqueos de IP.
* **Remediación:** Agregar `@internal_only` al bloque `:443`, instruir a Caddy para eliminar `CF-Connecting-IP` si la IP remota no está en rangos oficiales de Cloudflare, hacer obligatorio `CADDY_ASK_TOKEN` (fail-closed) y validar la IP de socket original no reescrita en `ProtectMetricsEndpoint`.

#### 🟠 `SEC-13` — 84 Rutas Autenticadas Sin RBAC, 11 `apiResource` con Lógica `OR` y Caché de Permisos Obsoleto por 1 Hora
* **Severidad:** ALTO · **OWASP:** API5:2023 · **Ubicación:** `routes/api/ai.php` (38 rutas), `routes/api/tenant.php:32-98` (11 rutas), `routes/api/inventario.php:155,159`, `routes/api/contabilidad.php:47-48,77-80`, `routes/api/ventas.php:76-78`, `routes/api/compras.php:71-72,87`; 11 `apiResource` con lista separada por comas (`CheckPermission.php:50-56` usa `userHasAnyPermission()` = lógica `OR`); `app/Traits/HasPermissionCache.php:155-170`, `app/Services/UsuarioService.php:110-116`.
* **Análisis Técnico:** Cualquier empleado autenticado con privilegios mínimos puede cancelar entradas/salidas de inventario, activar/finalizar presupuestos, crear/borrar/probar webhooks de la empresa, consultar facturas y logs de seguridad del portal, ver resúmenes de CxC/CxP/pagos y consumir los 38 endpoints de IA (auditoría de anomalías contables, scoring crediticio y chatbot). Además, las 11 rutas `apiResource` con `permission:ver-x,crear-x,editar-x,eliminar-x` permiten a un usuario con solo `ver-x` pasar el middleware en `POST`/`PUT`/`DELETE`. Finalmente, revocar un rol en `UsuarioService::asignarRoles()` o `RolUsuarioService` **no llama a `$usuario->clearPermissionCache()`**, reteniendo permisos revocados hasta 3,600 segundos.
* **Remediación:** Aplicar middleware `permission:` por verbo HTTP (o `$this->authorize` verificado) a las ~70 rutas administrativas/financieras/IA expuestas; dividir los 11 `apiResource` con permisos por método; y llamar `$usuario->clearPermissionCache()` en toda mutación de `rol_usuario` / `roles_permisos`.

#### 🟠 `SEC-14` — Liberación No Autenticada de Asientos Ajenos y Spoofing de `user_id` en Transporte
* **Severidad:** ALTO · **OWASP:** API1:2023 / API4:2023 · **Ubicación:** `app/Http/Controllers/API/TransportTripSeatController.php:102,160`, `app/Http/Requests/ReleaseSeatRequest.php:19-23`, `app/Services/TransportSeatHoldingService.php:208, 318-360`.
* **Análisis Técnico:** En `releaseSeat()` (`L325-336`), si el cliente omite tanto `passenger_session_id` como `user_id` (ambos `nullable`), **no se aplica ningún filtro de propiedad**, liberando el bloqueo de cualquier pasajero. Además el controlador prioriza `$validated['user_id']` del body HTTP sobre `auth('sanctum')->id()`, permitiendo suplantar otro usuario. Sin tope de reservas simultáneas por sesión/IP, un bot bloquea toda la flota.
* **Remediación:** Tomar `$userId` exclusivamente de `auth('sanctum')->id()`, exigir `token_bloqueo` criptográfico emitido en `holdSeat()` para liberar asientos, y limitar a máx. 6 asientos activos por sesión/IP por viaje.

#### 🟠 `SEC-15` — Vector SQL Injection vía `sort_by` Sin Lista Blanca en `BaseService::applyOrdering()` y `CabyController`
* **Severidad:** ALTO · **OWASP:** API8:2023 · **Ubicación:** `app/Services/BaseService.php:234-240` (heredado por 22+ servicios), `app/Services/CuentaPorCobrarService.php:92-97`, `app/Services/CuentaPorPagarService.php:95-100`, `app/Services/ComprobanteElectronicoService.php:88`, `app/Http/Controllers/API/CabyController.php:165`.
* **Análisis Técnico:** `$filtros['sort_by']` y `$filtros['sort_order']` pasan directos a `$query->orderBy($sortBy, $sortDir)` sin whitelist, permitiendo ordenar por columnas sensibles (`password_hash`, `mfa_secret`) como oráculo o inyectar operadores JSON `->` en MySQL.
* **Remediación:** Declarar `protected array $sortableFields` en `BaseService` (sobrescrito por servicio) y forzar validación estricta `in_array($requested, $this->sortableFields, true)` y `desc`/`asc`.

#### 🟠 `SEC-16` — Credenciales en Texto Plano en BD, Bug de Orden en Mutador `ConfiguracionApi` y Traits de Cifrado Sin Uso
* **Severidad:** ALTO · **OWASP:** API8:2023 · **Ubicación:** `app/Models/FeOAuthToken.php:29-53`, `app/Models/Webhook.php:33-57`, `app/Models/CuentaBancaria.php:32-57`, `app/Models/ConfiguracionApi.php:108-115, 139-151`, `app/Http/Requests/StoreFeCertificadoDigitalRequest.php:15,33`, `app/Traits/HasEncryptedAttributes.php`, `app/Services/EncryptionService.php:128-140, 286-301`.
* **Análisis Técnico:** `0 / 109` modelos usan `HasEncryptedAttributes`/`EncryptsAttributes` y solo `Usuario` usa casts `'encrypted'`. Tokens OAuth de Hacienda, secretos HMAC de webhooks y números IBAN/cuenta bancaria residen en **texto plano**. En `ConfiguracionApi::establecer()` (`L144-150`), `'valor'` se asigna **antes** que `'encriptado'`, por lo que `setValorAttribute()` (`L108`) evalúa `$this->encriptado` como `false` y guarda secretos en texto plano marcados como cifrados. `StoreFeCertificadoDigitalRequest.php:15` invoca el método inexistente `hasPermissionTo()` (debe ser `hasPermission()`). `HasEncryptedAttributes` calcula lookup hashes sobre texto cifrado aleatorio (no determinístico) y `EncryptionService::putInCache()` (`L299`) almacena texto plano descifrado en Redis compartido sin aislamiento por tenant.
* **Remediación:** Aplicar casts nativos `'encrypted'` de Laravel en `FeOAuthToken`, `Webhook`, `CuentaBancaria` y `FeCertificadoDigital`; cifrar `ConfiguracionApi` en evento `saving`; corregir `hasPermission()` y retirar los traits duplicados/muertos.

#### 🟡 `SEC-17` a `SEC-21` — Hallazgos de Seguridad Medios y Bajos Verificados

| ID | Sev. | Ubicación (`file:line`) | Defecto Verificado | Remediación Concreta |
|---|---|---|---|---|
| **`SEC-17`** | 🟡 MEDIO | `ThrottleRequestsWithRetryAfter.php:28-37,71-94`, `RequestMetricsMiddleware.php:64-87`, `PermissionService.php:133` | `$routeMap` usa prefijo `'/'` que nunca coincide con `$request->path()` (sin `'/'`); `RequestMetricsMiddleware` sufre OOM DoS por raw paths; `PermissionService` ejecuta `Cache::flush()` borrando retos MFA y bans IP. | Normalizar rutas con `ltrim()`, usar `$request->route()?->uri()` para métricas, reemplazar `Cache::flush()` por claves versionadas por tenant. |
| **`SEC-18`** | 🟡 MEDIO | `routes/api/compliance.php:42-88`, `ComplianceDashboardController.php:30`, `HealthCheckController.php:146`, `GdprController.php:227,276` | 8 slugs ingleses (`approve gdpr requests`, `view audit logs`, `view.admin`, etc.) **no existen** en `PermisosSeeder.php` (378 slugs en español); `GdprController` usa `hasRole('admin')` (rol sembrado es `Administrador`) y compara OTP con `!==` sin tope de intentos. | Unificar slugs RBAC en `PermisosSeeder`, migrar `GdprController` a `Super Administrador`/Policies con tenant, usar `hash_equals()` + máximo 5 intentos OTP. |
| **`SEC-19`** | 🟡 MEDIO | `AuthService.php:34-43`, `HeaderSubdomainTenantFinder.php:79-94`, `AuthController.php:164`, `AuthenticateApiKey.php:52`, `HasCacheableQueries.php:38-47` | Usuarios de empresas suspendidas (`empresas.activo = false`) pueden iniciar sesión; `TenantFinder` resuelve empresas inactivas; `AuthenticateApiKey` nunca llama `Empresa::forgetCurrent()` en `finally`; `logout()` falla en `TransientToken` SPA. | Validar `$usuario->empresa?->activo` en login/MFA; filtrar `where('activo', true)` en `TenantFinder`; envolver `AuthenticateApiKey` en `try/finally { Empresa::forgetCurrent(); }`. |
| **`SEC-20`** | 🟡 MEDIO | `AuditObserver.php:28-41,166,182-183`, `LogRequest.php:38-40,62`, `TracingMiddleware.php:69-74` | `request_id` usa `substr(md5(time()), 0, 8)` (colisiona cada segundo); `AuditObserver` lee `$user->name` y `$model->tenant_id` (siempre `null`) y omite redactar `clave`/`llave`/`certificado`/`iban`/`mfa`; `LogRequest` corre antes de `auth:sanctum` y loguea query strings sin redactar (`?token=`, `?code=`). | Usar `Str::uuid()`/`trace_id` unificado, leer `$user->nombre` y `$model->empresa_id`, redactar query params sensibles y poblar contexto de log post-auth. |
| **`SEC-21`** | 🔵 BAJO | `config/cors.php:67-70`, `TenantApiKeyService.php:49`, `BasePolicy.php:38-48`, `UsuarioService.php:100`, `PermisoController.php:234` | Orígenes `localhost` en fallback por defecto con `supports_credentials => true`; API keys de 128 bits (`random_bytes(16)`); `BasePolicy::ownsResource()` cae en `true` si `empresa_id` es `null` y compara estricto `===` sin cast `(int)`; `UsuarioService`/`PermisoController` asignan `now()` a columna booleana `eliminado`. | Quitar `localhost` en producción; subir API keys a `random_bytes(32)`; usar `array_key_exists` + `(int)` en `BasePolicy`; asignar `true` a `eliminado`. |

### 4.4 Auditoría del Pipeline de los 14 Middlewares (`app/Http/Middleware/*`)

| # | Middleware | Registro (`bootstrap/app.php`) | Estado | Defecto Crítico Detectado |
|---|---|---|---|---|
| 1 | `TrustCloudflareProxy` | Global prepended | 🟠 | Confía en `CF-Connecting-IP` desde cualquier IP RFC1918 (`SEC-12`). |
| 2 | `ThrottleRequestsWithRetryAfter` | Global (`L110`) | 🔴 | Corre **antes** de `auth:sanctum` (todos degradados a guest 30 req/min) + regex con `'/'` nunca matchea (`PERF-05`). |
| 3 | `RequestMetricsMiddleware` | Global (`L118`) | 🔴 | Usa `$request->path()` crudo → explosión de cardinalidad + 2 round-trips Redis/request sin lector activo. |
| 4 | `TracingMiddleware` | Global | 🟠 | Llama `Log::shareContext()` sin flush (leak en worker mode) y lee `X-Empresa-Id` sin validar; colisiona con `LogRequest` en `X-Trace-ID`. |
| 5 | `LogRequest` | Global | 🟠 | Corre antes de `auth:sanctum` (`user_id = null`), loguea query string PII y hace 2 escrituras síncronas a disco por request. |
| 6 | `ETagMiddleware` | Global (`L126`) | 🟠 | Ejecuta controlador completo antes de hashear; su respuesta `304` **elimina todos los `SecurityHeaders`** por orden de registro (`L126-133`) y omite `Vary: Authorization, X-Empresa-Id`. |
| 7 | `SecurityHeaders` | Global (`L130`) | ✅ | Sólido (HSTS, CSP estricta API, `no-store`, `nosniff`, `DENY`), afectado únicamente cuando `ETagMiddleware` devuelve `304`. |
| 8 | `SunsetMonitorMiddleware` | Global (`L133`) | ✅ | Funcional pero sus cabeceras se pierden en `304` y aún no marca los 21 grupos de rutas duplicadas. |
| 9 | `CheckPermission` | Alias `permission:` | 🟠 | Usa lógica `OR` (`userHasAnyPermission`) sobre listas separadas por coma, rompiendo 11 `apiResource` (`SEC-13`). |
| 10 | `AuthenticateApiKey` | Alias `auth.apikey` | 🟠 | Sólido SHA-256 + `empresa.activo`, pero no ejecuta `Empresa::forgetCurrent()` en `finally` ni actualiza `HasCacheableQueries`. |
| 11 | `EnforceTenantPlanLimits` | Alias `tenant.limits` | 🟠 | Ya deriva tenant desde `$user->empresa_id` (bien), pero ignora `$subscription->status !== 'active'` y tiene TOCTOU en `ai_queries_count` (`SEC-11`). |
| 12 | `ProtectMetricsEndpoint` | Alias `metrics.protect` | 🟠 | Permite todo RFC1918 sin token; vulnerable al spoofing `CF-Connecting-IP: 127.0.0.1` vía Caddy `:443` (`SEC-12`). |
| 13 | `ThrottleApiRequests` | **No registrado** (0 referencias en `app/`, `routes/`, `bootstrap/`, `config/`) | 🟡 | Código muerto: implementación funcional con `RateLimiter` (`L24-30`) que nunca se ejecuta. Mientras tanto `bootstrap/app.php:137` activa `throttleApi()` **además** de `ThrottleRequestsWithRetryAfter` global (`L110`) → doble throttling. Eliminar o consolidar en un solo limitador post-auth. |
| 14 | `HandleCorsAdvanced` | Global (`L122`) + alias `cors.advanced` | 🟡 | Se ejecuta **además** de `Illuminate\Http\Middleware\HandleCors` (prepend `L102`): dos capas CORS sobre la misma respuesta, riesgo de cabeceras `Access-Control-*` duplicadas o contradictorias. Mantener una sola fuente de verdad (`config/cors.php`). |

---

## Capítulo 5 — Auditoría Profunda de Base de Datos, Esquema, Migraciones y Modelos Eloquent

> **Inventario verificado:** `119` migraciones · `112` tablas (`108` de dominio + `4` infraestructura Laravel) · `109` modelos · `94` factories · `74` seeders.

### 5.1 Resumen de Severidad del Pilar de Datos

| Severidad | Cantidad | Titulares |
|---|---:|---|
| 🔴 CRÍTICO | 9 | Contraseñas en migraciones (`SEC-08`), split-brain fiscal de 3 tablas (`DB-01`), desbordamiento CRC `decimal(10,2)` (`DB-03`), `tiquetes_detalle` bloquea asientos (`DB-05`), 97 `ON DELETE CASCADE` en tablas fiscales (`DB-04`), `Configuracion` consulta columnas inexistentes (`DB-06`), `fe_oauth_tokens` sin `empresa_id` (`DB-08`), `HasCustomSoftDeletes` hace hard-delete en bulk (`DB-09`), doble pool PDO (`DB-10`). |
| 🟠 ALTO | 11 | 8 modelos con `HasActiveScope` sobre columna inexistente, 11 modelos con `eliminado` sin soft delete, 4 pivotes `withTimestamps()` rotos, `porVenta()` sobre columna inexistente `venta_id`, doble JSON-encode en auditoría, `BelongsToTenant` sin calificar, `down()` roto, FKs contradictorias en `cuentas_contables`, `pagos`/`pagos_nomina` sin FKs, `decimal(4,2)` en porcentajes de exoneración. |
| 🟡 MEDIO | 7 | Fragmentación de soft-delete en 4 patrones, 30+ `UNIQUE` incompatibles con soft-delete, doble tabla de auditoría, pivote duplicado `RolUsuario`/`UsuarioRol`, `$fillable` incompleto en `BusUnidad`, 16 modelos sin factory, scope con tipo de retorno roto. |
| 🔵 BAJO | 3 | `Reserva` sin `$table` explícito, índices redundantes, script `validate_database_integrity.sql` con bugs. |

### 5.2 `DB-01` 🔴 — Split-Brain Fiscal de Tres Vías: `hacienda_comprobantes` vs `comprobantes_electronicos_fe` vs `ventas`

* **Evidencia:** `database/migrations/2025_02_08_create_hacienda_comprobantes_table.php:14-35` + `app/Models/HaciendaComprobante.php`; `2025_11_26_184030_create_comprobantes_electronicos_fe_table.php:14-95` + `app/Models/ComprobanteElectronicoFe.php`; `2025_11_19_100126_000000_create_ventas_table.php:25-44`; uso activo en `app/Http/Controllers/Api/V1/HaciendaController.php:56-414`.
* **Análisis:**
  1. `hacienda_comprobantes.clave` nació como `VARCHAR(29)` (la clave numérica de Hacienda **siempre** ha sido de 50 dígitos); se corrigió a `VARCHAR(50)` en `2026_04_07_000000_hacienda_v44_compliance_full.php:35-38`, **pero su `down()` (`L384-386`) la reduce nuevamente a 29**, lo que falla en modo estricto o trunca claves reales.
  2. **No es código muerto**: `/api/v1/hacienda/*` lee `ComprobanteElectronicoFe` para generar/firmar/enviar, pero **escribe el estado y el XML únicamente en `hacienda_comprobantes`** (`L119, L173-174, L229, L284`), sin actualizar nunca `comprobantes_electronicos_fe.estado` ni `ventas.estado_hacienda`. Tres fuentes de verdad divergentes para el mismo documento fiscal.
  3. `HaciendaComprobante.php:20,266-274` mapea `03=NotaCredito, 04=NotaDebito, 05=Tiquete, 07=ComprobanteEgreso` — **incorrecto según DGT v4.4** (`01=FE, 02=ND, 03=NC, 04=TE, 05-07=Mensajes Receptor, 08=FEC, 09=FEE, 10=REP`).
  4. `hacienda_comprobantes.empresa_id` es `unsignedBigInteger` mientras `empresas.id` es `increments()` (`unsignedInteger`): **imposible crear FK** sin alterar tipos; tampoco existe FK en `comprobante_id`.
  5. `ComprobanteElectronicoService.php:106` consulta `ComprobanteElectronicoFe::where('venta_id', ...)` — **la columna `venta_id` no existe** (`SQLSTATE[42S22]`); el vínculo real es `ventas.clave_numerica_hacienda → comprobantes_electronicos_fe.clave` (string nullable sin FK).
* **Remediación:** Designar `comprobantes_electronicos_fe` como única fuente de verdad, migrar el historial de `hacienda_comprobantes` y retirarla; agregar `venta_id` (FK `RESTRICT`) con backfill por `clave`; corregir el `down()` destructivo.

### 5.3 `DB-03` 🔴 — Desbordamiento Monetario CRC y Deriva de Redondeo Entre Capas

En colones (~₡505–₡520 por USD), **`decimal(10,2)` tiene techo duro de ₡99,999,999.99 (~US$195,000)**. Con `'strict' => true` (`config/database.php:91`), cualquier monto ≥ ₡100M produce `SQLSTATE[22003]: Numeric value out of range: 1264`.

| Tabla.Columna | Tipo | Migración (`file:line`) | Inconsistencia con Tablas Hermanas |
|---|---|---|---|
| `ventas.monto_total_venta` | `decimal(10,2)` | `2025_11_19_100126:32`, `2025_11_21_090347:15` | Sus propios subtotales son `decimal(12,2)` y `detalle_ventas.total_linea` es `decimal(15,2)`: **el total es más estrecho que sus componentes**. |
| `detalle_asientos.debe` / `haber` | `decimal(10,2)` | `2025_11_19_100140:18-19` *(verificado)* | El encabezado `asientos_contables.total_debe/haber` es `decimal(15,2)`. Una sola línea contable > ₡100M (inmueble, préstamo, cierre de planilla) revienta el asiento. |
| `pagos.monto` | `decimal(10,2)` | `2025_11_19_100080:24` | CxC/CxP y sus pagos son `decimal(15,2)`; además `moneda` por defecto `'USD'` (`L25`) en un ERP costarricense. |
| `pagos_nomina.monto_bruto` / `total_deducciones` / `monto_neto_pagado` | `decimal(10,2)` | `2025_11_19_100085:20-22` | `periodos_nomina` y `nomina_empleados` son `decimal(15,2)`. |
| `tiquetes_detalle.precio_final_tiquete`, `diferencia_tarifa_cambio`; `rutas.tarifa_base`; `ruta_tarifas_tramos.precio_*` (4); `asientos_bloqueos_temporales.monto_pago`; `deducciones_legales.monto_fijo` | `decimal(10,2)` | `2025_11_19_100145:21`, `2026_10_29_083600:56,101`, `2025_11_19_100123:22`, `2026_10_29_082500:135-138`, `2025_11_22_150700:21` | Inconsistentes con el estándar ERP `decimal(15,2)` usado en 84 columnas. |
| Tablas `fe_*` (50 columnas) | `decimal(18,5)` | `2025_11_26_184030:35-51`, `2026_04_07:122-324`, etc. | Correcto: Hacienda v4.4 exige `DecimalDineroType` (18,5). |

**`DB-03b` 🟠 — Porcentajes `decimal(4,2)` impiden exoneraciones del 100%:** `fe_linea_impuestos.exoneracion_porcentaje` (`2026_04_17_000000:92`), `tarifa` (`2026_04_07:244`), `porcentaje` (`L250`), `exoneracion_tarifa_exonerada` (`L263`), `fe_lineas_detalle.exoneracion_tarifa_exonerada` (`L228`) y `fe_surtido_impuesto.tarifa` (`2026_04_10:96`) tienen máximo `99.99`. **No pueden almacenar `100.00`**, valor estándar para Zonas Francas, CCSS, Cruz Roja y exenciones diplomáticas.

> **Comentario Avanzado — Deriva de redondeo en el pipeline fiscal:** `DetalleVenta (15,2)` → suma PHP `float` en `VentaService.php:78-84` → `ventas (10,2/12,2)` → copia a `comprobantes_electronicos_fe (18,5)` → conciliación contra `cuentas_por_cobrar (15,2)`, `pagos (10,2)`, `detalle_asientos (10,2)`. La regla aritmética *suma de redondeados ≠ redondeo de la suma* produce diferencias de ₡0.01–₡5.00+ por factura multi-línea (IVA 13% con precios fraccionarios o conversión USD→CRC con `tipo_cambio (18,5)`), generando discrepancias entre el `TotalComprobante` del XML, el libro mayor y la D-104.

**Migración de remediación (Fase 1):**
```php
// database/migrations/2026_12_xx_widen_monetary_columns_to_decimal_18_2.php
public function up(): void
{
    Schema::table('ventas', function (Blueprint $table) {
        foreach (['subtotal_bruto_total', 'monto_descuento_total', 'subtotal_neto_total',
                  'monto_impuesto_total', 'monto_total_venta'] as $col) {
            $table->decimal($col, 18, 2)->default(0)->change();
        }
    });
    Schema::table('detalle_asientos', function (Blueprint $table) {
        $table->decimal('debe', 18, 2)->default(0)->change();
        $table->decimal('haber', 18, 2)->default(0)->change();
    });
    Schema::table('pagos', function (Blueprint $table) {
        $table->decimal('monto', 18, 2)->change();
        $table->string('moneda', 3)->default('CRC')->change();
    });
    Schema::table('pagos_nomina', function (Blueprint $table) {
        foreach (['monto_bruto', 'total_deducciones', 'monto_neto_pagado'] as $col) {
            $table->decimal($col, 18, 2)->change();
        }
    });
    Schema::table('fe_linea_impuestos', function (Blueprint $table) {
        foreach (['tarifa', 'porcentaje', 'exoneracion_porcentaje', 'exoneracion_tarifa_exonerada'] as $col) {
            $table->decimal($col, 5, 2)->nullable()->change();
        }
    });
}

public function down(): void
{
    // Intencionalmente no reduce precisión: reducir columnas monetarias con datos
    // reales provocaría truncamiento/errores 1264. Documentado como migración forward-only.
}
```

### 5.4 `DB-04` 🔴 — 97 `ON DELETE CASCADE` sobre Tablas Fiscales, Contables y de Auditoría (Violación de Retención DGT)

* **Conteo verificado:** **97 FKs con `ON DELETE CASCADE`** (51 sobre `empresa_id → empresas.id` y 46 padre→hijo); de ellas **35 sobre tablas fiscales/contables/financieras** detectadas por el escáner estático.
* **Marco regulatorio:** El Código de Normas y Procedimientos Tributarios (CNPT, Art. 109) y las resoluciones DGT de comprobantes electrónicos exigen conservar comprobantes, XML, libros contables, declaraciones y registros de planilla **por al menos 5 años** (hasta 10 en ciertos supuestos).
* **Contradicción interna:** `2025_11_24_120000_add_foreign_keys_and_missing_indexes.php:12` declara la política *"ON DELETE RESTRICT para no borrar datos históricos accidentalmente"*, pero `L72` hace `continue` si ya existe una FK sobre `empresa_id` — por lo que **todas** las FKs `CASCADE` previas y posteriores permanecieron intactas.
* **Tablas afectadas (muestra representativa):** `ventas`, `detalle_ventas`, `comprobantes_electronicos_fe` y sus 8 tablas hijas `fe_*`, `consecutivos_fe`, `comprobantes_recibidos_electronicos`, `mensajes_hacienda`, `asientos_contables`, `detalle_asientos`, `declaraciones_tributarias`, `retenciones_impuestos`, `cuentas_por_cobrar/pagar` y sus pagos, `cuentas_bancarias`, `movimientos_bancarios`, `conciliaciones_bancarias`, `caja_chica`, `periodos_nomina`, `nomina_empleados`, `planillas_ccss`, `entradas/salidas_inventario`, `ordenes_compra`, **`auditoria_actividades`** (borrar un tenant borra su rastro de auditoría) y **`gdpr_deletion_requests.user_id`** (borrar al usuario borra la prueba legal de su solicitud de borrado).
* **Remediación:** Migración que reemplace cada FK fiscal por `->restrictOnDelete()`, y desactivación de tenants vía `empresas.activo = false` (nunca `DELETE`) con purga programada tras vencer la retención legal.

### 5.5 `DB-05` 🔴 — `tiquetes_detalle`: Bloqueo Permanente de Asientos Cancelados, Cambiados o Multitramo

* **Evidencia:** `2025_11_19_100145_000000_create_tiquetes_detalle_table.php:31` → `unique(['horario_ruta_id', 'asiento_numero'], 'unique_horario_asiento')` *(verificado)*; ninguna migración posterior lo elimina.
* **Prueba en código de servicio:** `TransportSelfServiceTicketService.php:180,238` marca el boleto viejo como `'Cambiado'` y responde al cliente `'Cambiado (Asiento liberado)'` — pero la fila permanece, así que **el siguiente cliente que intente comprar ese asiento "liberado" recibe `SQLSTATE[23000] 1062 Duplicate entry`**. Además, `2026_10_29_082500:227-234` agregó `parada_origen_id`/`parada_destino_id` (multitramo), y el índice impide revender tramos que no se traslapan.
* **Remediación (MySQL 8 — índice único parcial vía columna generada):**
```sql
ALTER TABLE tiquetes_detalle
  DROP INDEX unique_horario_asiento,
  ADD COLUMN active_seat_lock VARCHAR(80) GENERATED ALWAYS AS (
    IF(eliminado = 0 AND estado NOT IN ('Cancelado', 'Cambiado', 'Reembolsado'),
       CONCAT(horario_ruta_id, '#', asiento_numero, '#',
              COALESCE(parada_origen_id, 0), '-', COALESCE(parada_destino_id, 0)),
       NULL)
  ) STORED,
  ADD UNIQUE KEY uq_tiquetes_active_seat_segment (active_seat_lock);
-- MySQL permite múltiples NULL en un UNIQUE: los asientos liberados quedan disponibles
-- de forma atómica. Complementar con SELECT ... FOR UPDATE sobre rangos de `orden` de paradas.
```

### 5.6 Matriz de Colisiones `UNIQUE` vs. Soft-Delete

| Tabla | Restricción (`file:line`) | ¿Por tenant? | ¿Colisiona con soft-delete? | Impacto |
|---|---|---|---|---|
| `usuarios` | `UNIQUE(email)` (`2025_11_19_100025:19`) + índice redundante `:33` | Global | Sí (`eliminado`) | Un usuario dado de baja jamás puede re-registrarse con su correo. |
| `url_shorter_db` | `UNIQUE(url_corta)`, `UNIQUE(slug)` (`2025_11_22_142109:19-20`) | **No** | Sí | Tenants colisionan en slugs comunes (`/promo`); slugs borrados quedan quemados. |
| `ruta_paradas` / `ruta_tarifas_tramos` | `UNIQUE(ruta_id, orden)` / `UNIQUE(ruta_id, origen, destino)` (`2026_10_29_082500:121,150`) | Vía ruta | Sí | No se puede reemplazar una parada o tarifa ARESEP borrada lógicamente. |
| `productos` | `UNIQUE(empresa_id, codigo)` (`2025_11_19_100121:47`); `codigo_barras` solo índice simple | Parcial | Sí | SKU borrado queda quemado; códigos de barras duplicados permitidos en el mismo tenant. |
| `clientes` / `proveedores` | `UNIQUE(empresa_id, tipo_identificacion, numero_identificacion)` | Sí | Sí | No se puede reactivar por recreación un cliente/proveedor con la misma cédula. |
| **`cuentas_contables`** | `INDEX(empresa_id, codigo)` (`2025_11_19_100058:30`) — **NO es UNIQUE** | Solo índice | N/A | 🟠 **Se permiten códigos de cuenta duplicados en el catálogo contable de una misma empresa.** Además existen **dos FKs contradictorias** sobre `cuenta_padre_id` (`L34` `RESTRICT` vs `L39` `SET NULL`; en InnoDB `RESTRICT` siempre gana). |

> **Patrón recomendado:** columnas generadas `active_key = IF(eliminado = 0, <clave_negocio>, NULL)` con `UNIQUE(empresa_id, active_key)`, idéntico al de `DB-05`.

### 5.7 `DB-06` a `DB-10` — Defectos Críticos de Modelos, Traits y Configuración

| ID | Sev. | Ubicación | Defecto Verificado | Remediación |
|---|---|---|---|---|
| **`DB-06`** | 🔴 | `app/Models/Configuracion.php:47-48,55-56,75-76,179-180` vs `2025_11_19_100114` | La tabla `configuraciones` **no tiene columnas `activo` ni `eliminado`** *(verificado)*, pero el modelo las declara en `$fillable`/`$casts` y `scopeActivas()` + `obtenerPorClave()` filtran por ellas → `SQLSTATE[42S22] Unknown column 'activo'` garantizado. Además `L149` evalúa `where('id', '!=', null)` en `create()` (chequeo de unicidad muerto). | Agregar columnas vía migración **o** retirarlas del modelo; usar `when($model->exists, ...)`. |
| **`DB-07`** | 🟠 | `BusAsiento`, `BusPlantillaAsiento`, `RutaParada`, `RutaTarifaTramo`, `ReporteProgramado`, `Webhook` | Exponen `'eliminado'` en `$fillable` (mass-assignment del ciclo de soft-delete); los 4 de transporte declaran `use HasFactory` sin factory existente; `BusUnidad` omite `cantidad_pisos`, `plantilla_id`, `layout_matriz_cache` de `$fillable`. | Retirar `eliminado` de `$fillable`; crear factories; completar `BusUnidad`. |
| **`DB-08`** | 🔴 | `2025_11_26_184143` (`fe_oauth_tokens`), `app/Models/FeOAuthToken.php:16-41,87-93` | Sin `empresa_id`: cada contribuyente tiene credenciales ATV propias, pero los tokens se comparten por `ambiente` → **colisión/robo de tokens Hacienda entre tenants**. `scopeUltimoValido(): Builder` retorna `->first()` → `TypeError`. | Agregar `empresa_id` + FK + `BelongsToTenant` + cast `'encrypted'`; corregir el scope. |
| **`DB-09`** | 🔴 | `app/Traits/HasCustomSoftDeletes.php:33-36,54-63,73-99,126-139` | (1) `Model::where(...)->delete()` en bulk ejecuta **HARD DELETE** (no registra macro en el Builder, a diferencia de `SoftDeletingScope`) y dispara cascadas; (2) `deleted_by` se asigna al objeto pero no se persiste; (3) `restore()` no restablece `activo = true` ni `$this->exists = true` (un `save()` posterior intenta `INSERT` duplicado); (4) `withTrashed()`/`onlyTrashed()` son `static` no encadenables. | Reescribir como Global Scope + macros de Builder (`onDelete`, `withTrashed`, `onlyTrashed`, `restore`), o migrar a `SoftDeletes` nativo con `DELETED_AT = 'eliminado_en'`. |
| **`DB-10`** | 🔴 | `config/database.php:75-80,92` *(verificado)* | `'read' => []` y `'write' => []` se definen aunque `DB_READ_WRITE_SPLIT=false`; `ConnectionFactory` usa `isset($config['read'])` (verdadero para arrays vacíos) y crea conexión R/W → **2 conexiones PDO por worker**, duplicando la presión sobre `max_connections`. `'engine' => null` arriesga fallback a MyISAM. | Usar spread condicional `...(env('DB_READ_WRITE_SPLIT') ? ['read' => ..., 'write' => ...] : [])` y `'engine' => 'InnoDB'`. |

### 5.8 Desajustes Sistemáticos Trait ↔ Esquema en los 109 Modelos

1. **8 modelos usan `HasActiveScope` (filtra `<tabla>.activo`) en tablas sin esa columna:** `CuentaBancaria`, `DeduccionLegal`, `ZonaGeografica` (usan `activa` femenino) y `DeclaracionTributaria`, `MensajeHacienda`, `MovimientoBancario`, `PlanillaCcss`, `RetencionImpuesto` (sin columna alguna). Llamar `::activo()`, `activar()` o `toggleActivo()` falla con `Unknown column`.
2. **11 modelos tienen columna `eliminado` pero NO usan `HasCustomSoftDeletes`:** `Archivo`, `BusAsiento`, `BusPlantillaAsiento`, `BusUnidad`, `Cabys`, **`ComprobanteRecibidoElectronico` (fiscal)**, **`ConsecutivoFe` (fiscal)**, `HorarioRuta`, `RutaParada`, `RutaTarifaTramo`, `TiqueteDetalle`. `->delete()` ejecuta borrado físico y las consultas por defecto devuelven filas eliminadas.
3. **4 relaciones pivote con `->withTimestamps()` rotas:** `Usuario.php:128`, `Rol.php:107,117`, `Permiso.php:70` esperan `created_at`/`updated_at`, pero `rol_usuario` y `roles_permisos` usan `creado_en`/`actualizado_en`. Deben ser `->withTimestamps('creado_en', 'actualizado_en')`.
4. **`HasAuditFields.php:146-147` — doble codificación JSON:** pasa `json_encode($datos)` a `AuditoriaActividad::create()`, cuyo `$casts` ya declara `'array'` (`AuditoriaActividad.php:35-36`) → JSON doblemente escapado que rompe `getCambiosAttribute()`. Además `AuditoriaActividad::registrar()` (`L98`) usa `empresa_id ?? 1` (escribe auditoría huérfana en el Tenant 1), `L68` no filtra `creado_en`/`actualizado_en`, y `L129` solo enmascara 3 campos (omite `mfa_secret`, `token_hash`, `access_token`, `refresh_token`, `secret`).
5. **Fragmentación de soft-delete en 4 patrones:** `eliminado` booleano (75 tablas — pierde la *fecha* de borrado, necesaria para calcular vencimientos de retención legal), `deleted_at` (2), `eliminado_en` (1, `reservas`) y sin soft-delete (34).
6. **Pivote duplicado:** `RolUsuario` y `UsuarioRol` apuntan ambos a `rol_usuario`; `UsuarioRol` tiene 0 referencias. **Doble tabla de auditoría:** `auditoria_actividades` (con `empresa_id`, `registro_id` 32-bit) vs `audit_logs` (sin `empresa_id`, `old/new_values` como `text`).

### 5.9 Reversibilidad de Migraciones y Paridad de Entornos

| Migración | Defecto | Severidad |
|---|---|---|
| `2026_06_15_000000_reset_admin_passwords.php` | Contraseña en texto plano + `down()` vacío (`L36-39`); resetea credenciales en cada `migrate` limpio. | 🔴 |
| `2026_06_16_000000_align_production_founder_emails.php` | Contraseña en texto plano (`L19,28,52`), `down()` vacío (`L95-98`), `rol_id = 1/2` hardcodeados (`L58-79`), colisión `UNIQUE(email)` si coexisten ambos correos. | 🔴 |
| `2025_11_24_120000_add_foreign_keys_and_missing_indexes.php` | `down()` usa `dropForeign([$name])` con nombre dentro de array (Laravel lo trata como columna → nombre `_foreign_foreign`), sin `try/catch` → rollback falla en MySQL; omite FKs si `empresa_id` es `NULL` legítimo (`L64-69`); se salta completo en SQLite (`L39,92`); usa `DATABASE()` y backticks → **falla en PostgreSQL**. | 🟠 |
| `2026_04_07_000000_hacienda_v44_compliance_full.php` | `down()` reduce `clave` 50→29, `receptor_numero_identificacion` 20→12, `receptor_email` 160→100 → `SQLSTATE[22001] Data too long`. | 🟠 |
| `2025_11_24_065646_add_composite_indexes...` | Se omite en `testing`; crea 3 índices duplicados de UNIQUEs existentes. | 🟡 |
| `2025_11_21_090347_add_default_to_monto_total_venta...` | `down()` con closure vacía. | 🔵 |

---

## Capítulo 6 — Auditoría de Arquitectura API, Service Layer (Regla 2), Contratos OpenAPI/TS (Regla 3) y Diseño REST

### 6.1 Clasificación Completa de los 109 Controladores Concretos

| Nivel | Clasificación | Cantidad | % | Característica |
|---|---|---:|---:|---|
| **A1** | Thin puros | **45** | 41.3% | Service inyectado; 0 consultas/escrituras directas; 0 validación inline. |
| **A2** | Thin + `findOrFail` solo para `authorize()` | **11** | 10.1% | `Almacen`, `Cliente`, `Empleado`, `HorarioRuta`, `Notificacion`, `OrdenCompra`, `Producto`, `Proveedor`, `Rol`, `Sucursal`, `Usuario`. Aceptable. |
| **B1** | Híbridos severos (Service + writes directos / `DB::table` / `Validator::make`) | **9** | 8.3% | `ContentController`, `CabysController` (IA), `AnomalyController`, `CreditController`, `HaciendaController`, `CabyController`, `ComprobanteElectronicoController`, `VentaController`, `ComplianceDashboardController`. |
| **B2** | Híbridos de lectura (Service para escritura, lecturas/agregaciones/caché directas) | **17** | 15.6% | `PagoNomina`, `TiqueteDetalle`, `CajaChica`, `DetalleEntrada/SalidaInventario`, `Archivo`, `Caja`, `MovimientoBancario`, `CategoriaProducto`, `DetalleOrdenCompra`, `DetalleVenta`, `Empresa`, `Etiqueta`, `ModeloBus`, `NominaEmpleado`, `RegimenTributario`, `TipoCambioHistorial`. |
| **C1** | **Fat — controladores de negocio SIN ningún Service** | **24** | 22.0% | `TenantSubscription` (625 LOC), `DetalleAsiento` (539), `TipoCuenta` (535), `Gdpr` (485), `DeclaracionTributaria` (386), `EntidadEtiqueta` (374), `Configuracion` (370), `RetencionImpuesto` (370), `AuditoriaActividad` (340), `UrlShortener` (330), `CuentaBancaria` (324), `DetallePresupuesto` (319), `Cargo` (312), `ZonaGeografica` (304), `Permiso` (280), `TipoCliente` (275), `TipoComprobanteFe` (272), `InventarioProducto` (242), `GoogleAuth` (202), `AppleAuth` (202), `LogAccesoSistema` (190), `CodigoActividadEconomica` (185), `DeduccionLegal` (182), `ReporteProgramado` (147). |
| **C2** | Infraestructura sin Service | **3** | 2.8% | `HealthCheckController`, `MetricsController`, `SystemInfoController` (aceptable con matices). |
| | **Total** | **109** | 100% | **56 limpios (51.4%) · 26 híbridos (23.9%) · 27 sin Service (24.8%)** |

**Casos destacados:**
* **`TenantSubscriptionController`** — 11 escrituras Eloquent directas + SDK Stripe instanciado en el controlador; `GET /api/v5/user/profile` realiza **4 escrituras en BD y una llamada HTTP síncrona a Stripe** (violación de semántica `GET` segura/idempotente).
* **`GoogleAuthController` / `AppleAuthController`** — ~100 LOC duplicados de aprovisionamiento (`Empresa::create` → `Usuario::create` → roles → `Subscription` → `TenantUsage`) **sin transacción**: un fallo intermedio deja tenants huérfanos.
* **`CuentaBancariaController:150-156,249-256`** y **`EntidadEtiquetaController::sincronizar():352-366`** — operaciones multi-paso no transaccionales (reset de `es_principal`; soft-delete masivo seguido de `create()` en bucle).
* **`HaciendaController`** — 18 consultas/escrituras directas, **cero `$this->authorize()`**, permite filtrar `empresa_id` arbitrario (`L362-364`) y lee la columna inexistente `empresa->numero_identificacion` (`L220`; real: `num_identificacion_dgt`).

### 6.2 Drift del Contrato OpenAPI y TypeScript (Regla 3)

| Métrica | Laravel en vivo | `storage/api-docs/api-docs.json` (v5.6.0) | `public/docs/api-docs.json` (v1.0.0) |
|---|---:|---:|---:|
| Rutas / paths | 704 rutas | 457 paths | 253 paths |
| Operaciones `(verbo, path)` | **752** | **684** | **462** |
| Operaciones coincidentes | — | **508 / 752 (67.6%)** | — |
| **Operaciones fantasma (404/405)** | — | **176 / 684 (25.7%)** | — |
| **Operaciones vivas no documentadas** | — | **244 / 752 (32.4%)** (67 `PATCH` + 177 otras) | — |
| Operaciones sin `security` | — | 16 (incl. `GET /api/v5/api-keys/verify` que exige `X-API-Key`) | — |

**Cuatro causas raíz de las 176 operaciones fantasma:**
1. **Slug singular en `#[OA\*]` vs. plural en `Route::apiResource()` (137 ops):** p. ej. `CuentaBancariaController.php:42` documenta `/api/cuenta-bancaria` mientras la ruta real es `/api/cuentas-bancarias` (`routes/api/configuracion.php:126`); igual con `consecutivo-fe`, `planilla-ccss`, `declaracion-tributaria`, `deduccion-legal`, `entidad-etiqueta`, `inventario-producto`, `horarios-rutas`, `tipos-cuenta`, `zona-geografica`, etc. Incluye sub-rutas desalineadas (`/comprobantes/estadisticas` vs `/estadisticas/resumen`; `/rol-permiso*` vs `/roles/{rol}/permisos*`).
2. **Controladores completos con `#[OA\*]` pero sin rutas montadas (19 ops):** `AuditoriaActividadController` (4), `FeCertificadoDigitalController` (9 — pese a que v5.6.0 le agregó 5 atributos), `NotificacionController` (6); más 15 acciones sueltas desmontadas (`RolPermisoController` ×7, `TasaImpuestoController` ×3, etc.).
3. **Verbo HTTP incorrecto (5 ops):** `CabyController` documenta `POST/PUT/DELETE /api/cabys` cuando solo existe `GET`; `EntradaInventarioController` documenta `PUT .../procesar` cuando la ruta es `POST`.
4. **Colisiones de plantillas (OpenAPI §4.7.9):** `/api/cabys/{codigo}` vs `/api/cabys/{id}` y `/api/empresas/{id}` vs `/api/empresas/{empresa}` — validadores estrictos rechazan el spec.

> **Impacto en el contrato TypeScript:** `scripts/export_ts_contracts.mjs:25` lee `storage/api-docs/api-docs.json` y exporta las 176 operaciones fantasma a `SenselabApiPaths` en `docs/api/senselab-api.types.d.ts`, omitiendo 244 operaciones reales. Además `L135-145` define `SenselabPaginatedResponse<T>` como `{ data, pagination: {...} }`, formato que **coincide con 0 de 704 endpoints**.
>
> **Doble spec servido:** L5-Swagger sirve `storage/api-docs/api-docs.json` en `/docs`, pero `public/docs/api-docs.json` (v1.0.0, mayo 2026) + `public/docs/index.html` (v5.0.1) + `public/docs/index.php` (hack que reescribe `REQUEST_URI`) existen en disco y son servidos directamente por `try_files` de Nginx (`docker/nginx/default.conf:8,70`) y `file_server` de Caddy — integradores externos pueden recibir un spec con 7 meses de antigüedad.

### 6.3 Rutas Rotas en Tiempo de Ejecución (14 Fallos Verificados)

**`API-01` 🔴 — 11 rutas con *implicit route-model binding* roto (devuelven HTTP 200 con un modelo vacío):** el inflector inglés de Laravel produce parámetros que no coinciden con el nombre de la variable tipada del controlador, y Laravel inyecta `new Model()` (`id = null`, `exists = false`) sin lanzar 404:

| Ruta (`file:line`) | Parámetro generado | Firma del controlador | Efecto |
|---|---|---|---|
| `GET/PUT/PATCH/DELETE /api/deducciones-legales/{deducciones_legale}` (`routes/api/nomina.php:94`) | `deducciones_legale` | `DeduccionLegal $deduccionLegal` | `update`/`destroy` son **no-ops que responden 200**. (3 rutas) |
| `.../api/mensajes-hacienda/{mensajes_hacienda}` (`routes/api/fe.php:133`) | `mensajes_hacienda` | `MensajeHacienda $mensajeHacienda` | Ídem. (3 rutas) |
| `.../api/codigos-actividad-economica/{codigos_actividad_economica}` (`routes/api/catalogos.php:78`) | `codigos_actividad_economica` | `CodigoActividadEconomica $codigoActividadEconomica` | Ídem. (3 rutas) |
| `GET /api/v1/hacienda/{id}` (`routes/api/fe.php:127`) | `id` | `HaciendaComprobante $haciendaComprobante` | Devuelve `{ id: null, clave: null }` con 200. |
| `DELETE /api/usuarios/{usuario}/roles/{rol}` (`routes/api/core.php:93`) | `usuario`, `rol` | `RolUsuario $rolUsuario` | **Responde 200 sin revocar el rol** — falsa sensación de revocación de privilegios. |

**`API-02` 🔴 — 2 rutas 100% inalcanzables por orden de registro:** `GET /api/entidad-etiquetas/por-entidad` (`catalogos.php:120`) queda sombreada por `/{entidadEtiqueta}` (`L108`); `PUT /api/configuraciones/actualizar-multiples` (`configuracion.php:50`) queda sombreada por `/{configuracion}` (`L40`).

**`API-03` 🟠 — Ruta semánticamente mal enlazada:** `GET /api/cuentas-por-cobrar/por-vencer/list` (`ventas.php:77`) apunta a `vencidas()`, que filtra `estado = 'Vencida'` — devuelve exactamente lo contrario de "por vencer".

**`API-04` 🟡 — Verbos inseguros:** `Route::match(['get','post'], '/tenant/security/mfa-setup')` (`tenant.php:70`) permite generar secretos MFA vía `GET`.

### 6.4 Versionado, Duplicación y Consistencia de Respuestas

* **4 esquemas de versionado coexistentes:** `/api/*` (599 rutas), `/api/v1/*` (13), `/api/v5/*` (30, sin v2–v4) y `/api/auth/v5/*` (2 rutas accidentales: `routes/api.php:56-58` re-incluye `auth.php`, que define rutas `/v5/*` en `L53-54`).
* **21 grupos de alias duplicados:** `AuthController@me` en 4 URLs; `TenantSubscriptionController@getProfile` en 4; `upgradeSubscription` en 3; todas las rutas de auth/OAuth duplicadas bajo `/api/*` y `/api/auth/*`; transporte duplicado entre `/api/v1/transport/*` (público) y `/api/horarios-ruta/*` + `/api/tiquetes/*` (autenticado) — **la misma operación tiene dos niveles de seguridad distintos según la URL**.
* **22 parámetros `apiResource` mal singularizados:** `{horarios_rutum}`, `{buses_unidade}`, `{deducciones_legale}`, `{asientos_contable}`, `{cuentas_bancaria}`, `{zonas_geografica}`, `{tipos_cliente}`…
* **Sintaxis de permisos mezclada:** kebab-case (`ver-facturacion_electronica`), notación con punto legacy (`facturacion_electronica.crear` en `fe.php:32,51`, `transporte.php:32,48,64`, `contabilidad.php:33,55`, `nomina.php:54,68,83`) y frases en inglés con espacios (`can:view audit logs` en `compliance.php:42-88`).
* **Envelope de respuesta:** solo **17/109** controladores usan el trait `ApiResponse`; **94/109** construyen `response()->json()` manual (`TenantSubscriptionController` solo devuelve 5 formatos distintos). `HaciendaController` es el único que extiende `Api\V1\ApiController` (helper duplicado con firmas incompatibles).
* **5 formatos de paginación incompatibles:** `ResourceCollection {data, links, meta}` (70 controladores), `LengthAwarePaginator` crudo (4), `ApiResponse::paginatedResponse {success, data, meta}` (2), clave manual `pagination` (2), y `{data, pagination: {total_pages}}` del contrato TS (**0**).
* **Manejo de excepciones:** `bootstrap/app.php:139-160` solo renderiza `DomainException` con `{success, message, code, trace_id}`; las demás excepciones de Laravel usan el formato por defecto. **36/109** controladores atrapan `\Exception`/`\Throwable` genéricos, convirtiendo 404/403/422 en 500 y perdiendo `trace_id`. 3/15 excepciones de dominio son código muerto.
* **DTOs:** solo **15/76** archivos se referencian en `app/` (8/109 controladores importan algún DTO); **61 son código muerto**, incluidos los 3 DTOs de IA y los 3 Transformers.

---

## Capítulo 7 — Auditoría de Lógica de Dominio ERP y Cumplimiento Regulatorio Costa Rica

> **Resumen del pilar:** 21 hallazgos P0 (rechazo regulatorio / corrupción financiera / fraude), 24 P1 (concurrencia / aislamiento / integridad), 15 P2 (precisión y resiliencia). *Nota:* `HaciendaApiService.php` no existe; la capa real es `app/Services/Hacienda/HaciendaApiClient.php`, `ComprobanteElectronicoService.php` y los jobs de `app/Jobs/Hacienda/`.

### 7.1 Facturación Electrónica Hacienda v4.4 y Firma XAdES-EPES

#### `DOM-01` 🔴 — `ClaveNumericaGenerator`: Formato de Clave de 50 Dígitos Incorrecto
* **Ubicación:** `app/Services/Hacienda/ClaveNumericaGenerator.php:29,34-35,69-76,102-105` *(verificado)*.
* **Análisis:** Define `PAIS_COSTA_RICA = '5'` (`LONGITUD_PAIS = 1`) y formatea la fecha con `'dmY'` (8 dígitos). La especificación de Hacienda exige **código de país de 3 dígitos `506`** seguido de **fecha `ddmmaa` de 6 dígitos**. Como 1+8 = 3+6, la longitud total sigue siendo 50 y la validación interna de longitud pasa — pero la estructura posicional es inválida. El propio docblock de ejemplo (`L22`) confunde `506` con `5` + `06`.
* **Impacto:** Las claves generadas no cumplen la estructura posicional oficial; en cualquier día distinto de `06` los primeros 3 dígitos no son `506`.
* **Remediación:**
```php
const PAIS_COSTA_RICA = '506';
const LONGITUD_PAIS = 3;
const LONGITUD_FECHA = 6;

protected function formatearFecha(Carbon $fecha): string
{
    return $fecha->format('dmy'); // ddmmaa
}
// Ajustar validar()/extraerInformacion(): substr($clave, 0, 3) === '506'; fecha = substr($clave, 3, 6)
```
> **Comentario avanzado:** la suite `ClaveNumericaGeneratorTest` probablemente valida contra la misma constante errónea (test tautológico respecto a la implementación). Debe agregarse un test con una clave real emitida por Hacienda en el ambiente de pruebas como *golden fixture*.

#### `DOM-02` 🔴 — `XadesEpesSigner`: Criptografía XAdES Inconsistente y Política v4.4 Inválida
* **Ubicación:** `app/Services/Hacienda/Xml/XadesEpesSigner.php`.
  1. **Doble `Carbon::now()` (`L169-182, 273-276, 287, 316, 375, 413`):** el placeholder de `L274` sí se reemplaza en `updateSignedPropertiesDigest()`, pero ese método construye un `SignedProperties` efímero (con `SigningTime` = `now()`), lo hashea y lo descarta; luego `createXadesObject()` vuelve a llamar a `createSignedProperties()` con un **segundo** `now()`. Si el reloj cruza un segundo entre ambas llamadas, el digest firmado no corresponde al nodo embebido → **firma inválida intermitente** (el peor tipo de bug: no reproducible en pruebas rápidas).
  2. **Política placeholder (`L62-66`, `config/hacienda.php:50-59`):** `DEFAULT_POLICY_URL` apunta a `DGT-R-000-2024.pdf`, y `DEFAULT_POLICY_HASH` (88 caracteres base64) decodifica a una cadena hexadecimal ASCII de 64 caracteres, no a los 32 bytes crudos de un SHA-256 (que en base64 ocupan 44 caracteres).
  3. **`X509SerialNumber` corrupto (`L459-464`):** `openssl_x509_parse()['serialNumber']` ya es decimal; `ctype_xdigit()` lo acepta como hex y `hexdec()` lo reinterpreta y desborda a `float` científico en seriales > 53 bits.
  4. **Doble escape en `escapeRdn()` (`L629-640`):** `str_replace` secuencial escapa las barras invertidas que acaba de insertar.
  5. **C14N en documentos temporales desconectados (`L319-322, 565-573`):** canonicalizar `SignedInfo`/`SignedProperties` fuera del árbol final arriesga divergencias de contexto de namespaces; `KeyInfo` sin `Id` ni `Reference`.
  6. **`loadXML()` sin `LIBXML_NONET` (`L131`)** y llave privada retenida en memoria sin borrado.
* **Remediación:** capturar un único `$this->signingTime` inmutable por `sign()` y reutilizar el mismo `DOMElement`; construir `<ds:Signature>` dentro de `$this->doc` antes de canonicalizar; usar la URI oficial de la política vigente y `base64_encode(hash('sha256', $pdfBytes, true))`; derivar el serial con `gmp_strval(gmp_init($cert['serialNumberHex'], 16), 10)`; usar `strtr()` para escapes; pasar `LIBXML_NONET`; limpiar la llave en `finally`.

#### `DOM-03` 🔴 — `FirmaDigitalService` y `XmlComprobanteBuilder`
* **`FirmaDigitalService.php`:** `convertirP12Legacy()` (`L360-425`) vuelve a invocar el mismo `openssl_pkcs12_read()` que falló (no activa el proveedor legacy de OpenSSL 3, necesario para los `.p12` RC2-40 de Hacienda) y lee `$certs['key']` cuando PHP devuelve `$certs['pkey']`; `verificarFirma()` (`L479-528`) **nunca llama a `validateReference()`** (solo valida `SignedInfo`, permitiendo cuerpos XML alterados) y usa `idKeys = ['ID']` mientras el firmante usa `Id`; `FeCertificadoDigital::find($id)` (`L175`) en workers de cola corre sin tenant resuelto.
* **`XmlComprobanteBuilder.php`:** orden de elementos fuera del XSD v4.4 (`ProveedorSistemas` debe ir inmediatamente después de `Clave`, `L83-88`); `DEFAULT_PROVEEDOR_SISTEMAS = 'SISTEMA ERP'` (`L52`) en lugar de la identificación del proveedor; etiquetas con mayúsculas incorrectas (`<tarifaexonerada>` `L738,790`, `<Registrofiscal8707>` `L248`) y `<Monto>` en lugar de `<TotalMontoImpuesto>` (`L1062`); no soporta tipos `08`, `09` ni **`10` (Recibo Electrónico de Pago)** (`L141-161`); omite silenciosamente secciones si las relaciones no están precargadas (`relationLoaded()` en `L974,1018,1075,1199`); aritmética `float` y `createElement($tag, $val)` sin escapar `&`.
* **Remediación:** validar cada XML con `$doc->schemaValidate()` contra los XSD oficiales v4.4 **antes de firmar** (un solo cambio que habría detectado `DOM-01`, `DOM-03` y la mayoría de errores de estructura); `loadMissing([...])` al inicio de `build()`; `bcmath` escala 5; `createTextNode()`.

#### `DOM-04` 🔴 — Tokens OAuth, Jobs de Envío/Consulta y Consecutivos
* **`OAuthTokenManager` + `FeOAuthToken`:** sin `empresa_id` (ver `DB-08`); `getProximoExpirarAttribute()` (`FeOAuthToken.php:104-105`) considera "por expirar" cualquier token con ≤ 5 min de vida — y los tokens de Hacienda duran 300 s, por lo que **cada token nuevo nace "por expirar"** y se fuerza un login OAuth en cada llamada; sin `Cache::lock` en el refresh; `HaciendaApiClient.php:241` hace `sleep()` síncrono.
* **Columnas inexistentes:** `EnviarComprobanteJob.php:157,227` lee `empresa->numero_identificacion` y `SyncHaciendaJob.php:93` lee `empresa->cedula_juridica`, cuando el campo real es `num_identificacion_dgt` (`Empresa.php:24`); `SyncHaciendaJob` usa claves de config inexistentes y marca HTTP 202 como `'aceptado'`.
* **`ConsultarEstadoComprobanteJob.php:91,120,137` *(verificado)*:** lee `$data['estado']` y `$data['xml_respuesta']`, pero la API de recepción de Hacienda responde `ind-estado` y `respuesta-xml` (base64). El estado siempre resulta `'desconocido'` → `'procesando'` → `self::dispatch(...)->delay(60)` crea un job nuevo con `attempts = 1`: **sondeo infinito que evade `$tries = 10`**. Además despacha `ProcesarRespuestaHaciendaJob` antes de persistir el estado (`L125` vs `L128`).
* **`ProcesarRespuestaHaciendaJob.php:154`:** `simplexml_load_string()` sin `LIBXML_NONET` ni `base64_decode()`; rutas absolutas pasadas a `Storage::put()` (`L201-206`); stubs comentados (`L217-260`, Regla 4).
* **Consecutivos:** `ConsecutivoFeService::obtenerSiguiente()` **sí** usa transacción + `lockForUpdate()` (fortaleza), pero no topa en `9999999999` y `resetear()` permite retroceder sobre números ya emitidos. **Crítico:** `VentaService::crear()` (`L90`) y `ComprobanteElectronicoService::anular()` (`L211`) **no lo usan** — llaman a `generarConsecutivo()` (`L354-367`), que hace `ORDER BY id DESC` sin bloqueo y `intval($ultimo) + 1` sobre un consecutivo de 20 dígitos. `anular()` coloca el consecutivo (20) en lugar de la clave (50) en `InformacionReferencia.Numero` y no impide notas de crédito duplicadas.

### 7.2 Contabilidad, Tributación, Conciliación Bancaria y CxC/CxP

| ID | Servicio (`file:line`) | Defecto Verificado | Impacto de Negocio | Remediación |
|---|---|---|---|---|
| **`DOM-05`** 🔴 | `PagoService.php:166-196` *(verificado)*, `PagoCuentaCobrarService.php:44-74`, `PagoCuentaPagarService.php:44-74` | **`monto_pendiente` nunca se actualiza** al registrar o eliminar pagos (0 referencias en ambos servicios); `PagoService` no valida sobrepago ni monto positivo; sin `lockForUpdate()`; al eliminar un pago hasta `monto_pagado = 0` el estado queda atascado en `'Pagada…'`; doble eliminación resta dos veces; evento despachado dentro de la transacción. | Los reportes de vencidas/resumen suman `monto_pendiente` y **reportan como impagas facturas 100% cobradas**; pagos concurrentes sobrepagan. | `lockForUpdate()` sobre la cuenta, `bcmath`, recalcular `monto_pagado`/`monto_pendiente`/`estado` atómicamente, `DB::afterCommit()` para eventos. |
| **`DOM-06`** 🔴 | `AsientoContableService.php:24-52,119-148,153-156,181-199` | `crear()`/`actualizar()` no exigen `debe == haber` ni ≥2 líneas, y aceptan `'estado' => 'Mayorizado'` desde el payload; asientos mayorizados **se pueden editar y eliminar** (sin chequeo de período cerrado); tolerancia `float < 0.01`; numeración `ASI-YYYY-NNNNNN` sin bloqueo y por `now()->year` en lugar del año de `fecha_asiento`. | Viola la inmutabilidad del libro mayor exigida por NIIF y el Código de Comercio; asientos desbalanceados posteables; numeración duplicada. | `bccomp($debe, $haber, 2) === 0`; bloquear edición de `Mayorizado`/período cerrado; implementar `reversar()` (contra-asiento); tabla `secuencias_contables` con `lockForUpdate()`. |
| **`DOM-07`** 🔴 | `TaxReportingService.php:35,42-48,83-87,125-127,131-185,204-224,427-428,477-486` | D-104 incluye por defecto **Órdenes de Compra como crédito fiscal IVA** (incluso no recibidas) — bajo la Ley 9635 solo los comprobantes electrónicos aceptados respaldan crédito fiscal; mezcla USD/EUR con CRC **sin multiplicar por `tipo_cambio`**; débito basado en `Venta` en lugar de comprobantes aceptados; fija a `0.00` débitos netos negativos; confunde exento/exonerado/no sujeto/exportación (rompe prorrata); `guardarBorrador()` revierte declaraciones `'presentada'`; CSV D-151 vulnerable a **inyección de fórmulas**. | Declaraciones tributarias materialmente erróneas y exposición a sanciones; una factura de US$5,000 se declara como ₡5,000. | Basar D-104 en `ComprobanteElectronicoFe` aceptados y `ComprobanteRecibidoElectronico` (respetando `condicion_impuesto`); convertir con `bcmul` al tipo de cambio de la transacción; no permitir sobrescribir declaraciones presentadas; neutralizar prefijos `= + - @` en CSV. *(Fortaleza: filtra correctamente por `empresa_id` pese a `withoutGlobalScopes()`.)* |
| **`DOM-08`** 🔴 | `ConciliacionBancariaService.php:74-124,168-209,253-258,311-328,520-547` | Importa el extracto CSV **en la misma tabla de movimientos de libros** (`movimientos_bancarios`) y luego concilia contra ella → **el banco se concilia contra sí mismo**; `normalizarMonto("1250,50")` → `125050.0` (**inflación 100×**); `Carbon::parse()` invierte `dd/mm/yyyy` a formato EE. UU.; el primer pase ignora dirección débito/crédito; sin bloqueos; deduplicación rota por truncamiento a 50 chars; compara saldo bancario histórico contra `saldo_actual` vivo; `conciliarManual()` sin validar tenant del asiento. | Conciliaciones falsamente perfectas y montos inflados. | Tabla separada `extractos_bancarios_lineas` con hash único; `lockForUpdate()`; parser de montos/fechas para formatos de BAC/BCR/BN; saldo de libros histórico a `periodo_fin`. |

### 7.3 Inventario, Costeo Promedio Ponderado, Compras B2B y Ventas

| ID | Servicio | Defecto Verificado | Remediación |
|---|---|---|---|
| **`DOM-09`** 🔴 | `EntradaInventarioService.php:104-189`, `SalidaInventarioService.php:101-186` | Verifica `estado === 'Procesada'` **fuera** de la transacción y sin bloquear el encabezado → dos `procesar()` concurrentes aplican stock doble; se pueden procesar documentos `'Cancelada'` y editar/eliminar documentos ya procesados; `Producto::withoutGlobalScopes()->update()` sin `empresa_id` (`L180-182`); costo promedio redondeado a 2 decimales; detalles no ordenados por `producto_id` antes de bloquear (riesgo de deadlock); estados con mayúsculas inconsistentes. | Re-leer y `lockForUpdate()` del encabezado dentro de la transacción; máquina de estados estricta; ordenar por `producto_id`; costo a 4 decimales; filtrar `empresa_id`. |
| **`DOM-10`** 🔴 | `OrdenCompraService.php:101-131,162-167,264-289,555-595,659-683,699-702,741-743,812-870` | `recibir()` sin bloquear la OC ni `InventarioProducto` → doble recepción, doble CxP y doble asiento; **`producto_id` duplicado en `items` evade el tope de cantidad ordenada (recibe 200%)**; actualización cross-tenant de `Producto`; asiento capitaliza IVA en inventario si falta cuenta de IVA (diverge del Kardex) y usa estado `'Confirmado'` vs `'Mayorizado'`; Kardex arranca desde el precio actual en vez de `0`; promedio no ponderado entre almacenes; aritmética 100% `float`. | Bloqueos ordenados, agregar `items` por `producto_id`, cuenta IVA obligatoria, `bcmath`. |
| **`DOM-11`** 🔴 | `VentaService.php:61-63,86-130,224-233,253-265,383-456` | Lee `cliente->identificacion` *(verificado `L107`; real: `numero_identificacion`)* → receptor `NULL` y se omite `<Receptor>` en la FE; nunca crea `FeLineaDetalle` ni despacha el envío; cédula ficticia `'310112345678'` (`L93`); `generarReportePdf()` filtra por `estado`/`total_venta` inexistentes (reales: `estado_venta`/`monto_total_venta`); valida stock sin bloqueo y luego decrementa sin re-verificar (**stock negativo bajo concurrencia**); no genera `SalidaInventario` (Kardex ciego a ventas), ni CxC para crédito, ni asiento contable; `anular()` solo marca `'anulada'` sin revertir stock, CxC, contabilidad ni emitir Nota de Crédito. | Orquestación atómica Venta → Salida → CxC → Asiento → FE (`ConsecutivoFeService`) con `afterCommit`; `anular()` idempotente con reverso completo y NC tipo 03. |

### 7.4 Planilla/CCSS, Transporte y APIs Públicas de Costa Rica

* **`DOM-12` 🔴 — Planilla sin motor de cálculo regulatorio:** `PlanillaCcssService` es CRUD puro (no calcula cargas obrero/patronales de la CCSS ni agrega desde `NominaEmpleado`) y permite editar planillas enviadas/pagadas; `NominaEmpleadoService` recibe `deducciones_ccss` e `impuesto_renta` manualmente (por defecto `0`), sin tramos progresivos del impuesto al salario, horas extra, aguinaldo (Ley 2412), vacaciones ni cesantía; **`PeriodoNominaService::procesar()` (`L167-195`) promete generar pagos pero solo cambia el estado** (Regla 4); `NominaEmpleado` carece de `BelongsToTenant` (Regla 1); `DeduccionLegal` castea porcentajes a 2 decimales.
  > **Nota regulatoria:** los porcentajes de cargas sociales y los tramos del impuesto al salario cambian por decreto/resolución anual. Deben modelarse como **tablas paramétricas versionadas por vigencia** (`parametros_planilla(vigente_desde, concepto, porcentaje)`), nunca como constantes en código. Las cifras citadas por el subagente (10.67% obrero / 26.67% patronal) deben validarse contra la normativa vigente de la CCSS antes de implementarse.
* **`DOM-13` 🔴 — Transporte:** además de `SEC-04`, `SEC-14` y `DB-05`: las consultas de ocupación filtran `estado != 'Cancelado'` pero **olvidan `'Cambiado'`** (asientos cambiados quedan como ocupados para siempre); `changeTrip()` no ajusta `asientos_disponibles` ni valida que el asiento exista en el bus destino; `TiqueteDetalleService::crear()` sin bloqueo e ignora `AsientoBloqueoTemporal` (vende asientos retenidos por otro usuario); `cancelar()` sin idempotencia infla `asientos_disponibles` por encima de la capacidad.
* **`DOM-14` 🟠 — APIs públicas CR:** fortalezas reales (timeouts de 8 s, 2 reintentos, `LIBXML_NONET` en BCCR, URLs base estáticas a salvo de SSRF). Defectos: token y correo del BCCR enviados por query string GET (`BccrIndicadoresService.php:106-114`); `AresepTransportService::parseFloat()` elimina comas incondicionalmente (`"450,00"` → `45000.0`) y `auditarTarifaRuta()` compara contra la primera de hasta 50 coincidencias parciales; `forzarRefresco` borra caché antes del fetch (pierde el fallback durante caídas); `consultarExoneracion()` asume vigente si falta fecha de vencimiento (**fail-open**); check-then-insert de tipo de cambio sin restricción única.

### 7.5 Módulo de Inteligencia Artificial

* **`DOM-15` 🔴 — SSRF + lectura de archivos locales:** `GeminiService.php:360-404`, `OpenAIService.php:321-360` y `OCRService.php:295-300` descargan cualquier URL `http(s)://` (metadatos cloud, red interna) **y leen cualquier ruta local** con `file_exists()` + `file_get_contents()` — una cadena controlada podría exfiltrar `.env` o certificados `.p12` hacia el proveedor LLM. La API key de Gemini viaja en query string (`?key=`).
* **Crashes SQL:** `PredictionService.php:585` selecciona `dv.subtotal` (real: `subtotal_linea`) → `predictProductDemand()` falla siempre; `OCRService.php:184` consulta `Proveedor::where('num_identificacion', ...)` (real: `numero_identificacion`).
* **Contrato `AIServiceInterface` roto:** `OpenAIService::chat()` devuelve `'message'` y `GeminiService::chat()` devuelve `'content'`; 7 consumidores leen `'content'` (vacío con OpenAI); `ChatbotService` envía `system_prompt` que OpenAI ignora (lee `system`) — con OpenAI activo se pierde todo el prompt de sistema del ERP.
* **Privacidad (Ley 8968 / GDPR):** `config/gemini.php:43` usa el **nivel gratuito de Gemini en producción**, cuyos términos permiten revisión humana y uso de datos para mejorar modelos; OCR, contenido, chatbot y anomalías envían facturas, nombres, cédulas, correos y saldos **sin redacción ni consentimiento por tenant**.
* **Inyección de prompts y fuga entre tenants:** historial con roles controlables por el cliente (`ChatbotController.php:106`); si `$empresaId` es `null`, `ChatbotService` ejecuta `DB::table()` **sobre todos los tenants** (`L229, 276, 367, 402, 435`); `clearCache()` usa comodines con `Cache::forget()` (no-op).
* **Sin cuotas ni circuit breaker:** límites de `config/openai.php:98-102` nunca se aplican; timeouts síncronos de 60 s con reintentos `sleep()` de hasta 180 s por request.
* **Regla 4:** `ContentGeneratorService.php:294` instruye al LLM `"Incluir datos bancarios para pago (placeholder)"` en cartas formales de cobro; `L170` emite `nl2br($content)` sin escapar (XSS).

### 7.6 `DOM-16` 🔴 — Conflicto Legal: Derecho al Olvido (GDPR) vs. Retención Tributaria Obligatoria (CNPT)

* **Ubicación:** `app/Http/Controllers/GdprController.php:37-65,218-232,273-323`, `app/Models/GdprDeletionRequest.php:191`, `app/Models/DataRetentionPolicy.php`.
* **Análisis:**
  1. `GdprController` acepta `scope: ['personal_data', 'invoices']` y `request_type: 'all'`, y aprueba el borrado a los 30 días **sin ninguna retención legal (legal hold)** sobre tablas fiscales. El GDPR Art. 17(3)(b) y la Ley 8968 exceptúan expresamente los datos cuya conservación exige una obligación legal: los comprobantes y registros contables **deben conservarse** durante el plazo tributario.
  2. `DataRetentionPolicy` no impone piso estatutario: un administrador puede configurar `retention_days = 30` + `hard_delete` sobre `comprobantes_electronicos_fe`, `ventas` o `asientos_contables`.
  3. **No existe ningún Job/Command que ejecute las solicitudes aprobadas** — quedan en `'approved'` indefinidamente, incumpliendo el plazo GDPR — y `executeArchive()` es un stub que reporta éxito.
  4. Seguridad: ver `SEC-07` (SQLi, sin tenant); `approveRequest()`/`rejectRequest()`/`getStats()` solo verifican `hasRole('admin')` sin `empresa_id` → un admin de Tenant A gestiona solicitudes de Tenant B; OTP de 6 dígitos comparado con `!==` y sin límite de intentos.
* **Remediación — Registro de Retención Legal en código:**
```php
// app/Support/Compliance/StatutoryRetentionRegistry.php
final class StatutoryRetentionRegistry
{
    /** Tablas con retención tributaria obligatoria (días). 1826 ≈ 5 años. */
    public const MINIMUM_RETENTION_DAYS = [
        'comprobantes_electronicos_fe'        => 1826,
        'comprobantes_recibidos_electronicos' => 1826,
        'ventas'                              => 1826,
        'asientos_contables'                  => 1826,
        'detalle_asientos'                    => 1826,
        'declaraciones_tributarias'           => 1826,
        'planillas_ccss'                      => 1826,
        'auditoria_actividades'               => 1826,
    ];

    public static function assertPolicyIsLawful(string $table, int $days, string $action): void
    {
        $min = self::MINIMUM_RETENTION_DAYS[$table] ?? null;
        if ($min !== null && ($days < $min || $action === 'hard_delete')) {
            throw new \DomainException(
                "La tabla {$table} está sujeta a retención tributaria mínima de {$min} días; "
                . 'solo se permite anonimización tras el vencimiento.'
            );
        }
    }
}
```
  Al recibir una solicitud de borrado con `invoices`/`all`, dividirla en: **(a)** borrado/anonimización irreversible inmediata de PII no estatutaria (marketing, sesiones, historial de chat IA) y **(b)** notificación formal de retención legal sobre documentos fiscales hasta `fecha_emision + plazo legal`, con purga programada posterior.
