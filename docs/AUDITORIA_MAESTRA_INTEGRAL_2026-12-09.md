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

### 5.9 `DB-02` 🟠 — Reversibilidad de Migraciones, Incompatibilidad PostgreSQL y Paridad de Entornos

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

---

## Capítulo 8 — Auditoría de Performance, Concurrencia, Colas, Caché, Observabilidad y FrankenPHP/Octane

### 8.1 Diagrama de Modos de Falla en Concurrencia, Colas, Caché y Runtime

```mermaid
flowchart TD
    subgraph Runtime["Runtime & FrankenPHP (PERF-01)"]
        FP["Dockerfile.frankenphp:65\nFRANKENPHP_CONFIG=worker ./public/index.php"] -->|"Sin laravel/octane ni loop"| Crash["Crash-Loop / Respawn Continuo"]
        FP -.->|"Si se agrega loop manual sin Octane"| Leaks["9 Vectores de Fuga Cross-Tenant\ncurrentTenant · Sanctum · Log::shareContext · Sentry Hub"]
    end

    subgraph CacheRate["Cache & Rate Limiting (PERF-04 / PERF-05)"]
        Req["Request HTTP"] --> Throt["ThrottleRequestsWithRetryAfter\n(Antes de auth -> guest 30/min + regex '/' roto)"]
        Throt -->|"Cache::get + increment no atomico"| PermBan["TTL = -1 Lockout Permanente en Redis"]
        ApiKey["auth.apikey / X-Empresa-Id"] --> HCQ["HasCacheableQueries::getTenantId() -> 0"]
        HCQ --> Poison["Envenenamiento Cross-Tenant: tenant_0:*"]
        WebEnv["Web: CACHE_DRIVER=redis (ignorado -> DB)"] --- Split["Split-Brain Cache\nWeb=MySQL vs Workers=Redis"]
    end

    subgraph QueuesRedis["Colas & Redis Compartido (PERF-02 / PERF-03 / PERF-06)"]
        Spatie["queues_are_tenant_aware_by_default = true\n(0/10 Jobs implementan NotTenantAware)"] -->|"Jobs CLI/Cron sin tenant"| Drop["Delete + Exception Inmediata"]
        Retry["retry_after = 90s < timeout = 120..600s\nafter_commit = false"] -->|"Job largo > 90s"| Dup["Doble Ejecucion Concurrente\n(Import/Reportes/FE duplicados)"]
        Redis[("Redis Unico 256MB\nallkeys-lru · Sin Auth")] -->|"40k keys CABYS + Raw-Path Metrics"| Evict["Eviccion LRU de Jobs Activos y Locks (DB 0)"]
    end
```

### 8.2 `PERF-01` 🔴 — FrankenPHP Worker Mode Sin `laravel/octane` y 9 Vectores de Fuga de Estado

* **Evidencia:** `Dockerfile.frankenphp:65` define `ENV FRANKENPHP_CONFIG="worker ./public/index.php"`, pero `composer.json:39-53` **no instala `laravel/octane`** (`config/octane.php` no existe) y `public/index.php:1-20` es el front controller one-shot estándar sin bucle `frankenphp_handle_request()`.
* **Modo de falla:** Al arrancar el contenedor FrankenPHP en modo worker, `public/index.php` ejecuta una sola petición de arranque y termina sin invocar `frankenphp_handle_request()`, provocando un ciclo continuo de fallo/reinicio de workers. Además, `docker/caddy/Caddyfile.production:64` apunta a `php_fastcgi 127.0.0.1:9000` (PHP-FPM) mientras `Caddyfile.tunnel:55` proxya a `127.0.0.1:8000` y ambos proxyan `/app/*` y `/ws/*` hacia `127.0.0.1:8081` para **Reverb/Horizon** (paquetes no instalados).
* **Auditoría de bindings y propiedades estáticas:** Se confirmó que `app/Providers/*` no registra `singleton()`/`scoped()` propios y que no existen propiedades `static $` mutables peligrosas en servicios de `app/` (las 23 propiedades `static` detectadas en `app/Models/` son arrays constantes `$rules` y `$entidadMap`). **No obstante, existen 9 vectores críticos que impiden activar el modo worker seguro sin `laravel/octane`:**
  1. **`app('currentTenant')` en Spatie (`MultitenancyServiceProvider.php:38-45`):** Solo se limpia automáticamente si `isset($_SERVER['LARAVEL_OCTANE'])`; sin Octane ni `ForgetCurrentTenantAction`, el tenant del Request A contamina el Request B.
  2. **Estado en `AuthManager` / Sanctum (`BelongsToTenant.php:42-44`, `HasEmpresaContext.php:28-31`):** Requiere `FlushAuthenticationState` entre peticiones.
  3. **`Log::shareContext()` / `withContext()` sin flush (`TracingMiddleware.php:69-74`, `LogRequest.php:45-49`, `AuthenticateApiKey.php:58-62`):** Nunca llaman `Log::flushSharedContext()`; `trace_id`, `empresa_id` y `user_id` se fugan al siguiente request.
  4. **Hub global de Sentry (`SentryService.php:89-95,129-131,150-158`):** Muta `SentrySdk::getCurrentHub()->configureScope()` globalmente, fugando PII y breadcrumbs entre tenants. *(Bug adicional en `L69`: pasa `string $level` a `$hub->captureMessage($message, $level)` cuando Sentry SDK v4 exige `?\Sentry\Severity`, lanzando `TypeError`; además `config/sentry.php` omite `'enabled'`, por lo que `config('sentry.enabled', true)` siempre evalúa `true`.)*
  5. **Monolog `UidProcessor` (`config/logging.php:161,181`):** Genera un único `uid` al arrancar el proceso; en worker mode todos los requests/jobs comparten el mismo `extra.uid`.
  6. **Propiedad mutable `$empresaId` en servicios IA (`AnomalyDetectionService.php:28`, `ChatbotService.php:29`):** Peligrosa si se promueve a singleton o se reutiliza en memoria.
  7. **`AuditObserver` (`app/Observers/AuditObserver.php:149-150,165-166,182-183,260-265`):** Llama `Auth::user()` (guard `web`, siempre `null` en API Sanctum → graba `system@senselab-core.local`), llama `request()` global dentro del observer, lee `$model->tenant_id` en lugar de `empresa_id`, genera `request_id` con `md5(time())`, y ejecuta `DataRetentionPolicy::firstWhere(...)` **sin caché en cada escritura** de los 11 modelos observados.
  8. **Mutación global de conexión DB (`UseReadReplica.php:58-66,127-140`):** Invoca `DB::setDefaultConnection('mysql_read')` globalmente.
  9. **`AuthenticateApiKey.php:52`:** Ejecuta `$apiKey->empresa->makeCurrent()` sin `finally { Empresa::forgetCurrent(); }`.
* **Remediación:** Instalar `laravel/octane` (`php artisan octane:frankenphp`) configurando listeners `RequestTerminated` (`ForgetCurrentTenantAction`, `Log::flushSharedContext()`, Sentry scope pop) **o** eliminar `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` de `Dockerfile.frankenphp` para operar en modo FrankenPHP clásico seguro hasta completar la migración a Octane.

### 8.3 `PERF-02` & `PERF-03` 🔴 — Colas Rotas por Spatie Multitenancy, Doble Ejecución (`retry_after < timeout`) y Auditoría de los 10 Jobs

* **`PERF-02` (Fallo masivo de jobs bajo Spatie):** `config/multitenancy.php:68` *(verificado)* establece `'queues_are_tenant_aware_by_default' => true`, haciendo que **todos los jobs** requieran un `currentTenant` activo al encolarse y ejecutarse. **0 de 10 jobs en `app/Jobs/` implementan `NotTenantAware` o `TenantAware`**. Todo job disparado desde el scheduler (`routes/console.php`), CLI o peticiones Sanctum sin header `X-Empresa-Id`/subdominio (ya que `HeaderSubdomainTenantFinder` ignora Sanctum) es eliminado inmediatamente por Spatie con `CurrentTenantCouldNotBeDeterminedInTenantAwareJob`.
* **`PERF-03` (Doble ejecución concurrente y transacciones no confirmadas):** `config/queue.php:43,71` *(verificado)* fija `retry_after = 90` tanto en `database` como en `redis`, mientras `docker-compose.yml:167` usa `--timeout=120` y 6 de 10 jobs declaran `$timeout` entre `120` y `600` segundos. Cualquier job que supere 90 s es **entregado a un segundo worker en paralelo**, duplicando importaciones CSV, reportes por correo y envíos fiscales. Adicionalmente `'after_commit' => false` (`L44, L73`) permite que jobs despachados dentro de `DB::transaction()` (p. ej. `PagoService.php:85` → `DeliverWebhookJob`) corran antes del `COMMIT` o incluso si ocurre `ROLLBACK`.

#### Matriz Exhaustiva de los 10 Jobs en `app/Jobs/`

| Job | Cola Real | `$tries` | `$backoff` | `$timeout` | `failed()` | Contexto Tenant | Hallazgos Críticos Verificados |
|---|---|---|---|---:|---|---|---|
| `CleanCacheJob` | `maintenance` | 2 | ❌ Ninguno | **300s** (>90) | ✅ (`L199`) | 🔴 Sin `NotTenantAware` | `L73`: `Cache::flush()` mensual borra todos los tenants/rate limits. `L92`: `Cache::tags()` falla en `database`. `L116-136`: escanea Redis `default` (DB 0, incorrecto; caché es DB 1) buscando prefijo erróneo y borra claves con `ttl === -2` (ya inexistentes). `L179-185`: `DELETE` masivo sin chunks >90d en `auditoria_actividad`/`log_acceso_sistema` (**viola retención CNPT 5 años** y bloquea tablas). |
| `DeliverWebhookJob` | `webhooks` | 1 (re-dispatch manual) | `30*4^(n-1)` | 60s | ❌ Falta | 🟠 `$empresaId` explícito pero sin `NotTenantAware` | `L98`: `timeout_segundos` del webhook puede superar `$timeout=60` → SIGKILL deja `WebhookLog` en `PENDIENTE`. `L129`: solo atrapa `ConnectionException`. `L224-254`: SSRF IPv4-only + sigue 307 redirects (`SEC-06`). |
| `DispatchScheduledReportsJob` | `reports` | 3 | `[60,120,300]` | **600s** (>90) | ✅ (`L107`) | 🔴 Sin `NotTenantAware`; no llama `makeCurrent()` | Procesa todos los tenants en 1 job monolítico (>90s → correos duplicados). `L71-78`: `Mail::send()` síncrono en bucle; fallo en destinatario #3 filtra archivo temporal y omite actualizar `proxima_ejecucion`. Debe hacer fan-out 1 job por reporte. |
| `GeneratePdfReportJob` | `reports` | 3 | `[60,120,300]` | **300s** (>90) | ✅ (`L189`) | 🟠 Sin `NotTenantAware` | `L111-184`: `->get()` sin límite enviado a DomPDF → OOM. `L67`: escribe en `Storage::disk('local')` (roto en multi-pod). No idempotente. |
| `ProcessImportJob` | `imports` | 3 | `[120,300,600]` | **600s** (>90) | ✅ (`L259`) | 🟠 Sin `NotTenantAware` | `L58,109`: carga CSV completo en RAM + `explode("\n")` (rompe saltos en comillas). `L115-143`: 1 transacción gigante (>90s → doble import). `L121`: `array_combine()` sin guardia de columnas (`ValueError`). `L124`: `Producto::create()` dispara `ProductoObserver` N veces (N flushes de caché). Usa `disk('local')`. |
| `SendEmailJob` | `emails` | 5 | `[30..600]` | 60s | ✅ (`L85`) | 🟠 Sin `NotTenantAware` | No idempotente (timeout tras SMTP DATA envía hasta 5 correos duplicados). Adjuntos asumen disco local compartido. |
| `SyncHaciendaJob` | `hacienda` | 5 | `[60..1200]` | **120s** (>90) | ✅ (`L183`) | 🔴 `OAuthTokenManager` global | `L85,132`: `Http::post/get` sin timeout. `L93`: `$empresa->cedula_juridica` inexistente (`num_identificacion_dgt`). `L176`: `OAuthTokenManager` ignora `$empresa`. Crea `MensajeHacienda` duplicados en reintentos. |
| `Hacienda/EnviarComprobanteJob` | 🔴 **`default`** (falta `onQueue('hacienda')`) | 3 | 60s | **120s** (>90) | 🟠 Hint `Exception` (no `\Throwable`) | 🔴 Sin tenant explícito | `L89-102`: TOCTOU sin `lockForUpdate()`/`Cache::lock()` → doble envío. `L126`: `catch (Exception)` ignora `\Error` (queda pegado en `'enviando'`). `L157,227`: lee `numero_identificacion` inexistente (`num_identificacion_dgt`). |
| `Hacienda/ConsultarEstadoComprobanteJob` | 🔴 **`default`** | 10 | 30s | 60s | 🟠 Hint `Exception` | 🔴 Sin tenant explícito | `L91,120`: lee `estado`/`xml_respuesta` en vez de `ind-estado`/`respuesta-xml`. `L137`: `self::dispatch()->delay(60)` → **bucle infinito** que evade `$tries=10`. `L125` vs `L128`: despacha `ProcesarRespuesta` **antes** de `$comprobante->update()`. |
| `Hacienda/ProcesarRespuestaHaciendaJob` | 🔴 **`default`** | 3 | ❌ Ninguno | 60s | 🟠 Hint `Exception` | 🔴 Sin tenant explícito | `L154`: `simplexml_load_string()` sin `LIBXML_NONET` ni `base64_decode()`. `L201-206`: pasa ruta absoluta a `Storage::put()`. `L217-260`: stubs comentados (`Regla 4`). |

### 8.4 `PERF-04` 🔴 — Envenenamiento de Caché Cross-Tenant, Split-Brain y `Cache::flush()` Destructivos

* **Envenenamiento Cross-Tenant (`app/Traits/HasCacheableQueries.php:38-47`, verificado):** usado por **50 controladores**, `getTenantId()` solo consulta `auth('sanctum')->check()` y retorna `0` en cualquier ruta autenticada con `AuthenticateApiKey` (`auth.apikey`) o resuelta por subdominio/`X-Empresa-Id` → **todos los tenants comparten el namespace `tenant_0:*`**, sirviendo respuestas de Tenant A a Tenant B. Además `getCacheKey()` (`L55-67`) no incluye rol/sucursal ni sanitiza `$request->all()` (permitiendo *cache-key bombing* `?_=1..100000` que infla los sets de tags en Redis).
* **Split-Brain `CACHE_DRIVER` vs `CACHE_STORE`:** `docker-compose.yml:50` y `docker-compose.staging.yml:24` definen la variable obsoleta `CACHE_DRIVER=redis` (Laravel 12 lee `CACHE_STORE`, `config/cache.php:18`), mientras `queue` (`L163`) y `scheduler` (`L197`) sí definen `CACHE_STORE=redis`. Resultado: el contenedor web cae en caché `database` (MySQL) donde `HasCacheableQueries::flushCache()` (`L140-145`) es un **no-op silencioso** (datos obsoletos 1 hora), mientras los workers invalidan Redis.
* **3 llamadas destructivas a `Cache::flush()` (`REDIS FLUSHDB`):**
  1. `app/Services/PermissionService.php:120-136` — cuando `cache.default !== 'database'` (¡Redis en producción!), ejecuta `Cache::flush()`, borrando cachés, retos MFA, bloqueos de rate-limit y locks de **todos los tenants**.
  2. `app/Observers/ProductoObserver.php:96` — en stores sin tags, cada alta/edición/borrado de un producto ejecuta `Cache::flush()` global; incluso en Redis usa `auth('sanctum')` en vez de `$producto->empresa_id`, limpiando `tenant_0:productos` en jobs de importación.
  3. `app/Jobs/CleanCacheJob.php:73` — ejecuta `Cache::flush()` mensual.
* **Invalidaciones rotas y escritura muerta:** `ReportingService.php:333-344` llama `Cache::forget("reporte:{$empresaId}:{$tipo}")` pero `cacheKey()` (`L189-195`) agrega 4 segmentos más (`fechaInicio:fechaFin:sucursalId:moneda`) → **nunca invalida ningún reporte**; `DashboardService.php:40-43` solo limpia `:all` ignorando sucursales; `PermisoObserver.php:70-77` limpia caché de `Rol` pero jamás el de los `Usuario` (permisos obsoletos 1h); `CacheWarmupCommand.php:219-238` corre diario a las 05:00 escribiendo **40,000+ claves `catalog:*`** en Redis que **0 líneas de `app/` leen jamás** (bomba de memoria de solo escritura).
* **`ETagMiddleware.php:63-76,122-142`:** ejecuta controlador/BD completo antes de hashear (solo ahorra ancho de banda), su respuesta `304` elimina todas las cabeceras de `SecurityHeaders` y `SunsetMonitorMiddleware` (registrados después en `bootstrap/app.php:126-133`), y omite `Vary: Authorization, X-Empresa-Id, Origin`.

### 8.5 `PERF-05` & `PERF-06` 🔴 — Fallo Global de Rate Limiting y Evicción de Colas en Redis

* **`PERF-05` (`bootstrap/app.php:110,137` + `ThrottleRequestsWithRetryAfter.php:28-37,73-94` + `RateLimitingService.php:85-141`):**
  1. Al ejecutarse como middleware global **antes** de `auth:sanctum`, `$request->user()` es siempre `null`: **todos los usuarios autenticados caen en el bucket `guest` de 30 req/min por IP compartida** y tras 10 violaciones sufren un **bloqueo de IP de 1 hora** (`config/rate-limiting.php:110-115`), dejando fuera a oficinas enteras detrás de NAT corporativo.
  2. `$routeMap` define claves con barra inicial `'/api/*/auth/login'`, pero `$request->path()` no lleva barra inicial → `pathMatches()` siempre retorna `false` y los limitadores de `login`, `pagos`, `hacienda`, `reportes` e `importar` jamás se activan.
  3. Ejecuta 6–7 round-trips a Redis por petición y sufre condición de carrera en `Cache::get()` → `Cache::increment()` (`L98-107`): si la clave expira entre ambas llamadas, Redis `INCR` la recrea con **`TTL = -1` (bloqueo permanente hasta flush)**! Misma carrera + `usleep(100000)` bloqueando workers hasta 60 s en `app/Services/Hacienda/RateLimiter.php:59-67,163-167`.
* **`PERF-06` (Redis único 256MB `allkeys-lru` + MySQL `trx_commit=2`):** `docker/redis/redis.conf:4-6,33-34` *(verificado)* expone Redis sin contraseña (`protected-mode no`, `bind 0.0.0.0`) con `maxmemory 256mb` y **`maxmemory-policy allkeys-lru`** compartiendo cachés (DB 1) con colas/sesiones/locks (DB 0). La presión de memoria de `CacheWarmupCommand` + `RequestMetricsMiddleware` expulsa silenciosamente jobs de Hacienda y locks distribuidos. En paralelo, `docker/mysql/my.cnf:16` usa `innodb_flush_log_at_trx_commit = 2` (riesgo de pérdida de hasta 1 s de transacciones financieras confirmadas en fallo de OS; debe ser `1`).

### 8.6 `PERF-07` a `PERF-12` — Read Replicas, N+1, Queries Sin Límite, Flotantes, Colisión de Exports y Observabilidad

* **`PERF-07` 🟡 — Read Replicas muertos y sin `sticky`:** `app/Traits/UseReadReplica.php` tiene **0 usos en `app/`**. Si se usara, `DB::setDefaultConnection('mysql_read')` anularía `'sticky' => true` (`config/database.php:94`), causando lecturas obsoletas tras escritura y fallos cuando `AuditObserver` intenta escribir en la réplica; además `mysql.read` lee `DB_READ_HOSTS` y `mysql_read` lee `DB_READ_HOST` (ninguna existe en `.env.example`).
* **`PERF-08` 🟠 — 10 API Resources con Trampas N+1 Verificadas (de 81 Resources):**
  1. `NotificacionResource.php:41-44,76,80-91` (`$this->entidad` polimórfico sin `whenLoaded`, instancia resources anidados).
  2. `HorarioRutaResource.php:46,55-56` (`$this->bus` fuera de `whenLoaded` + `$this->bus->modelo`).
  3. `TipoCuentaResource.php:30-31` (`?include_cuentas=1` dispara lazy-loading).
  4. `TiqueteDetalleResource.php:39-47` (`horarioRuta->ruta` y `horarioRuta->bus` anidados sin guardia).
  5. `SalidaInventarioResource.php:22-25,63-68` y 6. `EntradaInventarioResource.php:22-25,54-59` (`almacen->sucursal` y `detalles[*]->producto` → N×M queries).
  7. `DetalleSalidaInventarioResource.php:32-33` y 8. `DetalleEntradaInventarioResource.php:32-33` (`producto->unidadMedida` y `categoriaProducto`).
  9. `PagoNominaResource.php:38` (`empleado->cargo`).
  10. `DetallePresupuestoResource.php:32` (`cuentaContable->tipoCuenta`).
  *(Adicional: `HeaderSubdomainTenantFinder.php:82-93` consulta `empresas` sin caché en cada request con header/subdominio.)*
* **`PERF-09` 🟠 — Queries Sin Límite, OOM y 487 Casts `(float)`:** `TaxReportingService::resumenAnualTributario()` (`L508-526`) ejecuta **39 escaneos sin paginación** cargando todo el año fiscal dos veces en RAM PHP; `AnomalyDetectionService::runFullAnalysis()` hace 4 escaneos completos de `ventas` + `detalle_ventas` + `movimientos_caja_chica`; `ComplianceDashboardService` dispara 18+ `COUNT(*)`/`GROUP BY` sin caché por request; `ReportingService::estadoResultados()` duplica JOINs de 4 tablas con `LIKE 'Ingreso%'`. Se detectaron **487 casts `(float)`/`floatval()`** pese a exigir `ext-bcmath` en `bootstrap/app.php:3-11` (peores: `TaxReportingService` 54, `OrdenCompraService` 43, `XmlComprobanteBuilder` 17, `ConciliacionBancariaService` 14, `PagoService` 7, `VentaService` 6, `AsientoContableService` 6, `NominaEmpleadoService` 6, `MovimientoBancarioService` 4 — este último además actualiza `cuentas_bancarias.saldo_actual` **sin `lockForUpdate()`**, provocando *lost updates* concurrentes).
* **`PERF-10` 🔴 — Colisión Multi-Tenant en Exportación de Reportes:** `ReportExportService.php:99-103` + `ReporteController.php:53-56` generan el archivo `"reporte_{$tipo}_{$timestamp}.{$extension}"` **sin `empresa_id` ni UUID**, combinado con `->deleteFileAfterSend(true)`: dos empresas exportando el Balance General en el mismo segundo se sobrescriben/eliminan entre sí y **Tenant A puede descargar el estado financiero de Tenant B**.
* **`PERF-11` 🟠 — Observabilidad Rota y Stack Fantasma:**
  * `RequestMetricsMiddleware.php:37,64-87,136`: usa `$request->path()` crudo (cardinalidad ilimitada + 2 round-trips Redis/request) mientras `getMetricsSnapshot()` lee `metric_keys` que **nunca se escribe** (100% sobrecarga, 0% utilidad).
  * `MetricsController.php:153-165,252` + `routes/api/observabilidad.php:47-49`: `DB::getQueryLog()` es siempre `0`; `getCacheHitRate()` consulta Redis DB 0 (colas) en vez de DB 1; y la ruta `/api/metrics` tiene **`throttle:reports` (5 req/min para guests)**, provocando `429` ante scraping de Prometheus cada 15 s!
  * `HealthCheckController.php:85,98-101,146,179-185`: **`L146` crashea con HTTP 500** (`auth()->user()->can()` usa guard `web` = `null` en sesiones Sanctum); `readiness()` no ejecuta `SELECT 1` y devuelve `200 ready` aunque Redis esté caído; `details()` filtra `database.host` y `redis_host`.
  * `LogRequest.php:38-85`: corre pre-auth (`user_id = null`), escribe 2 JSON síncronos a disco por request, loguea `$request->getQueryString()` sin redactar y sobreescribe el `X-Trace-Id` de `TracingMiddleware`.
  * **Stack fantasma:** `laravel/horizon`, `laravel/octane`, `laravel/reverb` y `open-telemetry/sdk` **no están instalados** en `composer.json`, pese a `config/horizon.php`, `config/tracing.php` (claves nunca leídas) y `README.md:2413`.
* **`PERF-12` 🟠 — Comandos, Scheduler y Listeners:** `DispatchWebhookListener` es síncrono (consulta `webhooks` dentro del request/TX); 6 de 8 tareas en `routes/console.php:18-87` carecen de `->onOneServer()`; **`TenantMigrateAllCommand.php:160-213 --parallel`** ejecuta `artisan migrate` en paralelo **contra la misma BD compartida** porque `SwitchTenantDatabaseTask` está comentado en `config/multitenancy.php:51` (con `--fresh` corrompe la BD); `PermissionCacheCommand` / `PermissionService::warmupPermissionCache()` hacen eager-load pero luego `getAllPermissions()` vuelve a disparar N queries `whereHas`; y comandos dev (`FixModelTimestamps`, `InstallSecurityFeatures`) siguen registrados en producción.

---

## Capítulo 9 — Auditoría de Testing, Quality Gates, Análisis Estático y Paridad SQLite vs. MySQL/PostgreSQL

### 9.1 `QA-01` 🔴 — Desmontaje Forense de "PHPStan Level 8 — 0 Errores"

Al ejecutar `./vendor/bin/phpstan analyse --memory-limit=2G` en vivo el 2026-12-09 el resultado fue efectivamente `[OK] No errors` en 24 segundos. Sin embargo, la inspección directa de `phpstan.neon:19-128` y `phpstan-no-baseline.neon:18-113` *(verificados)* demuestra que **el análisis estático está neutralizado por 42 reglas `ignoreErrors` comodín** (39 en `no-baseline`) con `reportUnmatchedIgnoredErrors: false` y un `phpstan-baseline.neon` artificialmente vacío:

| Línea (`phpstan.neon`) | Regla `ignoreErrors` Verificada | Nivel PHPStan Anulado | Bugs Reales Ocultados en Producción |
|---|---|---|---|
| `L108` | `'#Call to an undefined method .*::.*\(\)#'` | **Nivel 0** | `StoreFeCertificadoDigitalRequest.php:15` (`hasPermissionTo()` inexistente), llamadas rotas sobre modelos/servicios. |
| `L114` | `'#Access to an undefined property .*::\$[a-zA-Z_]+#'` | **Nivel 1** | `$venta->cliente->identificacion`, `$empresa->numero_identificacion`, `$empresa->cedula_juridica`, `$venta->total_venta`, `$producto->categoria`, `$producto->codigo_cabys`, `$user->name`, `$model->tenant_id`. |
| `L111` | `'#Parameter .* expects .*, .* given#'` | **Nivel 5** | `SentryService.php:69` (`string` enviado en lugar de `?\Sentry\Severity` → `TypeError` en producción). |
| `L68, L71, L82` | `'#(Call to\|Access to) .* on .*\|null#'` | **Nivel 8** | `HealthCheckController.php:146` (`auth()->user()->can()` → `Call to a member function on null` HTTP 500). |
| `L89-90` | `'#Cannot (access property\|call method) .* on (int\|string\|bool\|float\|array\|null\|mixed)#'` | **Nivel 5–8** | Acceso a claves/métodos sobre resultados `null` o tipos erróneos en servicios IA y Hacienda. |
| `L102` | `'#is always (true\|false)#'` | **Nivel 4** | Ramas muertas, condiciones rotas y validaciones redundantes. |

> **Consecuencia directa:** `.github/workflows/phpstan.yml:204-219` reporta **"Type Coverage: 100%"** pese a que bugs elementales de Nivel 0 y Nivel 1 existen en rutas críticas de facturación y seguridad. **Remediación:** eliminar inmediatamente estas 6 familias comodín, activar `reportUnmatchedIgnoredErrors: true` y generar un `phpstan-baseline.neon` honesto para quemar los errores reales por módulo.

### 9.2 `QA-02` 🟠 — SonarQube, Codecov, Infection, PHPMD y Conflicto de Formateadores

* **`sonar-project.properties:3,7,14,20`:** versión obsoleta `2.8.0` (vs `v5.6.1`); `L20` establece `sonar.test.exclusions=tests/**` anulando `sonar.tests=tests`; `.github/workflows/code-analysis.yml:39` ejecuta `sed -i 's@'$GITHUB_WORKSPACE'@/github/workspace/@g' coverage.xml` antes de `sonarqube-scan-action@v6` (v4+ corre directo en el host, no en `/github/workspace/` → **rompe la importación de cobertura en SonarQube**).
* **`codecov.yml` + `tests.yml:59-80`:** `fail_ci_if_error: false`; el umbral 70% se calcula solo sobre SQLite.
* **`infection.json5:4-11` + `mutation-testing.yml:69,82-84`:** excluye `Services/AI`, ignora controladores/modelos/policies/jobs/multitenancy, corre únicamente `--testsuite=Unit` (omitiendo 108 suites Feature) y en PRs fija `--min-msi=0`.
* **Herramientas en conflicto o abandonadas:** `tests.yml:121` y `ci-cd.yml:134` corren `php-cs-fixer` (`@PSR12`, `not_operator_with_successor_space: true`) mientras `code-analysis.yml:105` corre `vendor/bin/pint --test` (preset Laravel sin `pint.json`); `code-analysis.yml:85` ejecuta `phpcpd` (paquete archivado/abandonado) con `--min-lines=3`.

### 9.3 `QA-03` & `QA-04` 🟠 — Mapa de Cobertura Real (190 Archivos / 1,958 Casos) y Aserciones Tautológicas

El proyecto cuenta con un volumen notable de pruebas (`73` Unit · `108` Feature · `8` Contract · `1` base = `40,222` LOC; `.phpunit.result.cache` registra `1,958` casos en `53.94 s`, aunque **1,779 con código de estado `8`** por deprecaciones de PHPUnit 11 como docblocks `@test` frente a `#[Test]`). Sin embargo, existen **puntos ciegos graves y pruebas permisivas**:

| Área Crítica | Cobertura Verificada | Riesgo Oculto |
|---|---|---|
| **Módulo IA (7 controllers, 9 services)** | **0 unit tests** de servicios IA; **0 feature tests** para `Prediction`, `Anomaly`, `Content`, `Credit`, `Cabys` ni flujos reales de `OCR::scan`/`Chatbot::chat` | Ocultó `DB::table('facturas')`, `dv.subtotal`, `num_identificacion`, SSRF/LFI y fuga cross-tenant. |
| **Transporte Self-Service y Reservas** | **0 unit tests y 0 feature tests** (`TransportSeatHoldingService`, `TransportSelfServiceTicketService`, `ReservaService` y sus controladores) | Ocultó emisión gratuita de boletos, liberación sin auth y bloqueo permanente `unique_horario_asiento`. |
| **Facturación SaaS / Stripe Webhook** | **0 tests** en `POST /api/v5/billing/stripe-webhook` y `savePaymentMethod` | Ocultó webhooks sin firma en staging y bypass gratuito a Enterprise. |
| **Aislamiento Multi-Tenant (`MultiTenantIsolationTest.php`)** | Docblock afirma 5 modelos, **solo prueba 2** (`Producto` y `Sucursal`) de los **57** con `BelongsToTenant`; `L131-137` acepta `[201, 200, 422, 403]`; `L250-260` asigna `empresaA` y afirma `assertGreaterThanOrEqual(0, $count)` (**tautología**) | Ocultó `SEC-02`, `SEC-07`, `SEC-09`, `SEC-10`, `DB-08`. |
| **Módulo Financiero (`FinancialModuleTest.php`)** | `L99` (`test_asiento_debe_balancear_debe_haber`) afirma `assertContains($status, [200, 201, 422])` (**pasa aunque se acepten asientos desbalanceados**); `L133..206` aceptan `403`/`404` | Ocultó `DOM-05` y `DOM-06`. |
| **Métricas (`MetricsControllerTest.php`)** | `L59` acepta `500`/`503`; `L69` (`test_metrics_requiere_autenticacion`) acepta **`200`** sin autenticar | Validó falsamente la protección del endpoint. |
| **42 Servicios sin Unit Tests** | Incluye `VentaService`, `AsientoContableService`, `TaxReportingService`, `ConciliacionBancariaService`, `PlanillaCcssService`, `ComprobanteElectronicoService`, `PermissionService`, `MfaChallengeService`, `TenantApiKeyService`, `AresepTransportService`, `BccrIndicadoresService`, `CostaRicaPublicApiService` | Toda la lógica crítica depende de tests HTTP superficiales en SQLite. |
| **Contract (Pact) & Load (k6)** | `PactTestCase.php:29-31` salta los 6 consumer tests sin `ext-ffi`; `SenselabCoreApiVerificationTest.php:43` invoca `/pact/provider-states` (**ruta inexistente**); `k6-config.js:12` usa contraseña equivocada y no corre en CI | Pruebas de contrato y carga inoperativas. |
| **`TestCase.php` y Factories** | `TestCase.php:213-590` mantiene su propia lista manual de permisos desincronizada de `PermisosSeeder` (378) + `rand(1000,9999)` flaky; ~7 factories (`CajaChica`, `Presupuesto`, `Configuracion`, `EntradaInventario`, `Cargo`, `Almacen`, `Producto`) desalineadas y `UserFactory` roto | Mantenimiento frágil y falsos positivos/negativos. |

### 9.4 `QA-05` 🟠 — Brecha de Paridad SQLite `:memory:` vs. MySQL 8 / PostgreSQL

* **Ilusión en CI:** `phpunit.xml:37` fuerza `<env name="DB_CONNECTION" value="testing"/>` (SQLite `:memory:`). Aunque `.github/workflows/ci-cd.yml:22-35` levanta un contenedor `mysql:8.0` y corre `migrate --force`, el paso `Run Tests` (`L74-83`) no pasa `DB_CONNECTION=mysql` con override — **0 de los 9 workflows de CI ejecutan un solo test contra MySQL o PostgreSQL**.
* **4 clases de bugs en producción que SQLite es estructuralmente incapaz de detectar:**
  1. **Bloqueos pesimistas (`lockForUpdate()`) son no-op en SQLite:** los 11 sitios críticos (`ConsecutivoFeService`, `VentaService`, `Entrada/SalidaInventarioService`, `TransportSeatHoldingService`, `TransportSelfServiceTicketService`, `MfaService`) jamás han sido probados bajo contención real.
  2. **37 FKs e índices de `empresa_id` ausentes en tests:** `2025_11_24_120000:39,92` retorna temprano en `sqlite` (y además usa `DATABASE()` y backticks, crasheando en PostgreSQL).
  3. **Bug vivo de `ONLY_FULL_GROUP_BY`:** `AuditoriaActividadController.php:217-231` muta `$query` en sitio a través de 4 agregaciones sin `(clone $query)`, corrompiendo el SQL y fallando bajo MySQL 8 `strict => true`.
  4. **Tipos estrictos y colaciones:** SQLite ignora desbordamientos `decimal(10,2)`/`decimal(4,2)`, truncamientos `VARCHAR`, límites `UNSIGNED`, `whereJsonContains()` (`WebhookService.php:43`) y las diferencias de sensibilidad a mayúsculas entre `LIKE`/`UNIQUE` de SQLite y `utf8mb4_unicode_ci` de MySQL.

---

## Capítulo 10 — Auditoría de Infraestructura, Docker, Caddy, Kubernetes, CI/CD y Cadena de Suministro (56 CVEs)

### 10.1 `OPS-01` 🔴 — Docker & `.dockerignore`: Fuga de Llaves Privadas AWS/Hacienda al Build y Runtime como `root`

* **Fuga crítica de secretos en imágenes Docker (`.dockerignore:1-61`):** Solo excluye `.env`, `.env.local` y `.env.*.local`. **NO excluye `aws-pem/`, `*.pem`, `.env.testing`, `.env.docker`, `storage/app/certificates/`, `production_credentials_to_change.txt`, `*.sql`, `*.pdf` ni `scripts/purge_secrets.sh`.** El workspace contiene en disco la llave privada **`aws-pem/Senselab-key-holder.pem`** (`0600`, 1,678 bytes). Tanto `Dockerfile:35,113` como `Dockerfile.frankenphp:46` ejecutan `COPY . .`, horneando llaves SSH y certificados digitales `.p12` directamente dentro de las capas de la imagen!
* **`Dockerfile.frankenphp:11-70` (CRÍTICO):**
  1. **Se ejecuta como `root`** (sin directiva `USER`).
  2. **Imágenes base sin digest/versión fija:** `dunglas/frankenphp:1-php8.4-alpine` (`L11`), `composer/composer:2-bin` (`L32`).
  3. **Worker mode sin Octane (`L65`):** ver `PERF-01`.
* **`Dockerfile:5,41,49-63,113-127` (ALTO):** Usa tags flotantes (`php:8.4-alpine`, `php:8.4-fpm-alpine`), mantiene `git`, `mysql-client`, `linux-headers` y paquetes `*-dev` en la imagen final, otorga `chown -R laravel:laravel /var/www/html` (`L123`, permitiendo al proceso PHP-FPM modificar su propio código fuente y `vendor/`), y conserva `LABEL version="1.0.0"` obsoleto.
* **Remediación inmediata para `.dockerignore`:**
```gitignore
# Seguridad — NUNCA incluir llaves, certificados ni entornos en el contexto Docker
aws-pem/
*.pem
*.key
*.p12
*.pfx
.env
.env.*
!.env.example
production_credentials_to_change.txt
storage/app/certificates/
storage/logs/*
*.sql
*.pdf
scripts/purge_secrets.sh
.git/
tests/
docs/
```

### 10.2 `OPS-02` 🔴 — CI/CD Pipelines (`.github/workflows/*` — 9 Workflows Auditados)

| Workflow | Líneas | Sev. | Defecto Verificado |
|---|---|---|---|
| **Todos (9/9)** | global | 🟠 | **0 bloques `permissions:`** (token `GITHUB_TOKEN` con permisos por defecto excesivos) y **0 acciones fijadas a commit SHA de 40 caracteres** (todas usan tags mutables `@v2`–`@v6`). |
| `tests.yml` | `:145` | 🔴 | `uses: aquasecurity/trivy-action@master` — **rama flotante `@master`** en un escáner de seguridad! |
| `deploy-production.yml` | `:36-37,72-77` | 🔴 | Crea `.env` desde `.env.example` + nuevo `APP_KEY` y luego ejecuta **`rsync -avz --delete` sin excluir `.env` ni `storage/app/certificates`** → sobrescribe el `.env` productivo, invalida sesiones/datos cifrados (`APP_KEY`) y **borra los certificados Hacienda `.p12`** en cada deploy! |
| `deploy-staging.yml` | `:36-37,61-66` | 🔴 | Exactamente el mismo bug destructivo de `rsync --delete` sobre staging. |
| `deploy-production.yml` | `:42-45,56,61,105-123` | 🟠 | Construye imagen Docker en el runner y la descarta (reconstruye en prod); `$MYSQL_ROOT_PASSWORD` se expande en el host remoto en vez del contenedor (`L61`); smoke tests apuntan al dominio incorrecto `api.senselab-core.com` (`L105-106`); rollback falso (`L108-123`) no restaura código ni respaldo; `ssh-keyscan` vulnerable a TOFU MITM (`L56`). |
| `ci-cd.yml` | `:14,22-35,74-83,168-188` | 🟠 | **Segundo workflow de deploy a producción competidor** en cada push a `main` (sin backup, sin modo mantenimiento, sin smoke tests ni rollback; corre `docker-compose pull` sobre servicios `build:`); usa `NODE_VERSION: '18'` (EOL; `package.json:10` exige `>=20`); levanta MySQL 8.0 pero ejecuta tests en SQLite (`QA-05`). |
| `code-analysis.yml` | `:39,42,85,105` | 🟠 | `sed` rompe rutas de `coverage.xml` para `sonarqube-scan-action@v6`; `pint --test` choca con `php-cs-fixer`; ejecuta `phpcpd` abandonado. |
| `phpstan.yml` / `contract-tests.yml` | `:75-80` / `:56` | 🟠 | `phpstan-no-baseline.neon` mantiene 39 supresiones comodín; `contract-tests.yml` jamás corre `Contract-Provider`. |
| **Controles faltantes** | `.github/` | 🟠 | Sin `.github/dependabot.yml`, sin gate `pnpm audit`, sin secret-scanning (`gitleaks`/`trufflehog`), sin escaneo Trivy de imágenes antes de Docker Hub push (`ci-cd.yml:157-165`), y directorios duplicados `.github/ISSUE_TEMPLATE` vs `.github/issue_template`. |

### 10.3 `OPS-03` 🔴 — Manifiestos de Kubernetes (`kubernetes/`) Rotos de Fábrica

1. **`CrashLoopBackOff` garantizado (`kubernetes/base/jobs.yaml:67,83-92`):** La sonda `livenessProbe` (`L88`) ejecuta `php artisan queue:health`, **comando que NO existe en todo el código**. Además `L67` solo escucha `hacienda,reports,emails,imports,maintenance` (**omite las colas `webhooks` y `default`**), carece de `volumeMounts` para el PVC `senselab-core-storage-pvc` (no puede leer certificados `.p12` ni importaciones), y `terminationGracePeriodSeconds: 60` (`L92`) mata jobs cuyo `$timeout` es 120–600 s.
2. **Ruptura de DNS en ambos overlays (`kubernetes/overlays/{development,production}/kustomization.yaml:9` vs `base/configmap.yaml:16,24`):** Los overlays aplican `namePrefix: dev-` / `prod-` renombrando los Services a `prod-mysql-service`/`prod-redis-service`, pero `configmap.yaml` hardcodea `DB_HOST: "mysql-service"` y `REDIS_HOST: "redis-service"`, que Kustomize no reescribe → fallo inmediato de resolución DNS.
3. **Desalineación total de variables (`base/configmap.yaml:21,32-34` & `base/secret.yaml:9-25`):** Usa `CACHE_DRIVER` (ignorado por Laravel 12), `HACIENDA_ENV`, `HACIENDA_API_URL`, `HACIENDA_IDP_URL`, `HACIENDA_CLIENT_ID/SECRET` cuando `config/hacienda.php` exige `HACIENDA_ENVIRONMENT`, `HACIENDA_API_URL_PROD`, `HACIENDA_OAUTH_URL_PROD`, `HACIENDA_OAUTH_CLIENT_ID`, `HACIENDA_OAUTH_USERNAME/PASSWORD` y `HACIENDA_CERT_PASSWORD`. `secret.yaml` en texto plano está versionado en Git.
4. **Sidecar Nginx sin archivos estáticos (`base/deployment.yaml:25,62-70`):** Nginx (`nginx:1.25-alpine`, EOL) no comparte `/var/www/html/public` con `php-fpm` → todos los activos estáticos devuelven 404. Todas las imágenes usan `:latest`.
5. **Almacenamiento, alta disponibilidad y endurecimiento faltante:** `base/pvc.yaml:10,14` solicita `ReadWriteMany` sobre `storageClassName: standard` (incompatible con discos de bloque estándar EBS/PD); `base/statefulset.yaml` usa PVCs estáticos, 1 réplica, reutiliza `DB_PASSWORD` como `MYSQL_ROOT_PASSWORD`, Redis sin auth + `allkeys-lru`, sin CronJob de backups; `base/ingress.yaml:9` usa la anotación obsoleta `kubernetes.io/ingress.class` y no bloquea `/api/metrics*`/`/api/internal/*`; **0 `securityContext`**, **0 `PodDisruptionBudget`**, **0 `NetworkPolicy`** y **0 `ServiceAccount` restringida**.

### 10.4 `OPS-04` 🟠 — Docker Compose, Caddy, Scripts Operativos e Higiene de Git

* **`docker-compose.yml`:** Expone MySQL en **dos puertos en `0.0.0.0`** (`3306:3306` y `33061:3306`, `L72-73`) y Redis en `6379:6379` (`L98`) sin contraseña; defaults de producción inseguros (`APP_ENV=local`, `APP_DEBUG=true`, bind mount `./:/var/www/html`, `CACHE_DRIVER=redis`, `nginx:1.25-alpine`, `phpmyadmin:latest`, `mailhog:latest`, 0 límites de CPU/RAM, 0 healthchecks en `queue`/`scheduler`); `docker-compose.staging.yml` omite completamente los servicios `queue` y `scheduler`.
* **`docker/caddy/Caddyfile.production:26-28,93-115`:** El vhost `:443` de dominios personalizados omite `@internal_only` (bypass de `/api/metrics*` y `/api/internal/*`, ver `SEC-12`), proxya sitios de tenants en producción a **`127.0.0.1:5173`** (¡servidor dev de Vite! `L109`), y `on_demand_tls.ask` (`L27`) apunta a `:8000` sin `CADDY_ASK_TOKEN` mientras el archivo opera con PHP-FPM en `:9000`.
* **`docker/nginx/default.conf:39-43,53-66` & `docker/php/php.ini:19,31,41,43`:** Nginx expone `/phpmyadmin/` en el vhost principal y su bloque estático `add_header Cache-Control` sobrescribe y **suprime** las cabeceras de seguridad heredadas de `nginx.conf:36-39`; `php.ini` tiene `session.cookie_secure = 0`, `opcache.fast_shutdown = 1` (eliminado) y `E_STRICT` (deprecado en PHP 8.4).
* **Scripts y `Makefile`:**
  * `scripts/deploy.sh:78,80,116,172`: **Ignora fallos de PHPUnit y despliega código roto** (`|| echo "Warning: Tests failed... continuing deploy"`), hardcodea `--secret="deploy-secret-key"`, hace smoke-check en puerto 80 (Compose usa 8000) disparando `rollback.sh` que se cuelga en prompts interactivos `read`, y omite `--single-transaction` y `tenant:migrate-all`.
  * `scripts/deploy_gemini_key.sh` & `scripts/deploy_oauth.sh`: Referencian `aws-pem/Senselab-key-holder.pem`, deshabilitan `StrictHostKeyChecking=no`, ejecutan `sudo php artisan config:cache` corrompiendo permisos y `deploy_oauth.sh:87` corre `composer install --ignore-platform-reqs` vía `scp` manual fuera de CI.
  * `Makefile:32-33,170-172`: `ci-quality` llama a `@make phpstan` y `@make cs-check`, **targets inexistentes**.
* **Inflación Masiva del Repositorio Git (`git ls-files`):**
  * `.gitignore:44` tiene **`# /vendor` comentado** → **`15,368` archivos dentro de `vendor/` (`242 MB`) están rastreados en Git** (`.git` = `149 MB`). Esto contamina cada PR, congela paquetes con CVEs en el historial y rompe builds reproducibles.
  * **7 archivos PDF gubernamentales (`8.3 MB`)** están rastreados en la raíz del proyecto, junto con `.env.testing`, `.env.docker`, `kubernetes/base/secret.yaml` y `scripts/fill_tables*.sql`.

### 10.5 `OPS-05` 🔴 — Cadena de Suministro: Catálogo Completo de los 56 CVEs Activos (Ejecución en Vivo)

> Ejecutado directamente contra `composer.lock` y `pnpm-lock.yaml` el **2026-12-09**.

#### A. Composer Audit — **33 Avisos de Seguridad Activos en 7 Paquetes PHP** (+ 1 Paquete Abandonado)

| Paquete (Versión Bloqueada) | # CVEs | Severidad / CVEs Críticos y Relevantes para `Senselab_Core_API` | Versión Parcheada |
|---|---:|---|---|
| **`laravel/framework` (`v12.70.2`)** | **19** | **[2 HIGH]** `CVE-2026-142610` (DoS agotamiento de recursos en validación `numeric` con exponentes extremos), `CVE-2026-142612` (DoS por cuerpo JSON manipulado).<br>**[15 MEDIUM]** `CVE-2026-142636` (**Sanctum puede resolver al usuario de ID más bajo en relaciones eager-loaded**), `CVE-2026-142634` (**bypass de mass-assignment en Eloquent**), `CVE-2026-142635` (IP spoofing en TrustProxies), `CVE-2026-142643` (bypass de regla `exists` con int/bool en MySQL), `CVE-2026-142637` (`Rule::exists/unique where()`), `CVE-2026-142641` (bypass validación de archivos), `CVE-2026-142644` (ReDoS en regla `decimal`), `CVE-2026-142624`, `CVE-2026-142623`, `CVE-2026-142642`, `CVE-2026-142638`, `CVE-2026-142625`, `CVE-2026-142645`, `CVE-2026-142647`, `CVE-2026-142611`.<br>**[2 LOW]** `CVE-2026-142626`, `CVE-2026-128083`. | **`>= 12.74.0`** |
| **`symfony/http-foundation` (`v7.4.22`)** | **5** | `CVE-2026-121619` (`private_ranges` Trusted Proxies bypass IPv4-mapped/6to4/NAT64), `CVE-2026-133748` (`NoPrivateNetworkHttpClient` bypass), `CVE-2026-135802` (URLs apuntando a Host atacante), `CVE-2026-135801` (bypass de reglas de path), `CVE-2026-118514` (`HEAD` bypass). | **`>= 7.4.23`** |
| **`symfony/routing` (`v7.4.22`)** | **3** | `CVE-2026-118516` (bypass de control de acceso por path), `CVE-2026-133746`, `CVE-2026-133754`. | **`>= 7.4.24`** |
| **`symfony/http-kernel` (`v7.4.22`)** | **2** | `CVE-2026-133743`, `CVE-2026-123339` (inyección de Host/Scheme vía forwarded headers en fragmentos inline). | **`>= 7.4.24`** |
| **`symfony/mailer` (`v7.4.22`)** | **2** | `CVE-2026-133751` (bypass MITM de `require_tls`), `CVE-2026-133755` (inyección post-STARTTLS). | **`>= 7.4.24`** |
| **`symfony/filesystem` (`v7.4.22`)** | **1** | `CVE-2026-135803` (escape de directorio base vía prefijo `://`). | **`>= 7.4.23`** |
| **`symfony/yaml` (`v7.4.22`)** | **1** | `CVE-2026-123792` (DoS exponencial/cuadrático en parser YAML). | **`>= 7.4.23`** |
| **`doctrine/annotations`** | — | **Paquete abandonado** (sin mantenimiento de seguridad). | Retirar/reemplazar |

* **Defecto adicional de empaquetado (`composer.json:39-53`):** Extensiones PHP **obligatorias en tiempo de ejecución** (`ext-bcmath`, `ext-openssl`, `ext-dom`, `ext-simplexml`, `ext-libxml`, `ext-pdo`, `ext-mbstring`, `ext-json`) **no están declaradas en `composer.json` `require`**. Si se despliega en un servidor sin `ext-bcmath` (como el propio entorno host local auditado), `composer install` triunfa en silencio y la aplicación falla en producción al arrancar (`bootstrap/app.php:4-11`).

#### B. pnpm Audit — **23 Vulnerabilidades Activas (22 HIGH, 1 MODERATE)**

* **Causa raíz única:** Todas las 23 vulnerabilidades residen en **`tar@7.5.22`** (p. ej. `GHSA-343g-5v7x-x325` OOM DoS, `GHSA-p96f-8xj2-g85p` file smuggling, corregidas en `>=8.0.0`), arrastrado por la dependencia dev **sin uso `surge@0.27.3`** (`package.json:55`) y anclado por el override obsoleto `"tar": "^7.5.21"` (`package.json:62`).
* **Remediación en 2 minutos:** Eliminar `surge` de `devDependencies`, actualizar o retirar el override `"tar"`, ejecutar `composer update laravel/framework symfony/* --with-all-dependencies && pnpm install`, y añadir `ext-bcmath`, `ext-openssl`, `ext-dom`, `ext-simplexml`, `ext-pdo`, `ext-mbstring` a `composer.json`.

---

## Capítulo 11 — Auditoría de Integridad Documental: Documentación Declarada vs. Realidad del Código

Una plataforma enterprise pierde credibilidad en auditorías externas (Due Diligence / VDR / clientes corporativos) cuando su documentación oficial contradice el código verificable. Se catalogaron **15 discrepancias mayores**:

| # | Área | Afirmación en Documentación (`file:line`) | Realidad Forense Verificada en Código |
|---|---|---|---|
| 1 | **Conteo de Controladores** | `ESTADO_ACTUAL_PROYECTO.md:42` declara `110`, pero `L68-71` suma `77 + 5 + 6 = 88` (autocontradicción). | `112` archivos PHP (`109` controladores concretos + `Controller`, `ApiController`, `ApiConstants`). |
| 2 | **Controladores IA** | `ESTADO_ACTUAL_PROYECTO.md:85` declara `4`. | Existen **7** (`4` en `Api/V1/AI/` + `3` en `API/AI/`, además con capitalización inconsistente `API/` vs `Api/`). |
| 3 | **Conteos de Capas** | `ESTADO:46-55` y `README:86-88` declaran `100` Services, `230` Requests, `79` Resources, `73` DTOs, `184` tests. | Reales: `103` archivos Services (`101` concretos), `232` Requests, `81` Resources, `76` DTOs (`61` muertos), `190` archivos PHP de test. |
| 4 | **Permisos RBAC** | `ESTADO:43` dice `378`, pero `ESTADO:87-91`, `README:117`, `SECURITY:450` y `scripts/install.sh:205` dicen **`68`**. | `PermisosSeeder.php:13` define **`378` permisos**, pero faltan 8 slugs ingleses usados en `compliance.php`/`HealthCheckController`. |
| 5 | **Validación Inline (Regla 2)** | `ESTADO:19,42` y `README:81` certifican **`0 $request->validate()`** / 100% Regla 2. | **15 `Validator::make()` inline** en los 4 controladores `Api/V1/AI/`, **24 controladores de negocio sin Service** y **26 híbridos**. |
| 6 | **Swagger / OpenAPI & TS** | `ESTADO:64` y `README:90` declaran `100%` OpenAPI / `457` endpoints sincronizados con TS. | **176/684 ops (25.7%) son rutas FANTASMA** exportadas a `senselab-api.types.d.ts`, `244/752` ops vivas sin documentar y `public/docs/api-docs.json` congelado en `v1.0.0`. |
| 7 | **Migraciones Reversibles Multi-DB** | `ESTADO:45` y `README:85` declaran `119` migraciones reversibles MySQL/PG/SQLite. | 2 migraciones tienen `down()` vacío + credenciales en texto plano; `2025_11_24_120000` rompe rollback en MySQL y crashea en PostgreSQL (`DATABASE()` + backticks); `2026_04_07` encoge `clave` a 29. |
| 8 | **Paquetes Fantasma** | `ESTADO:35`, `SECURITY:104`, `INDICE_AUDITORIAS:37`, `production_deployment_blueprint.md:23,35,91`, `README:259-264,2413` y `Dockerfile.frankenphp:4,65` reclaman **Laravel Horizon**, **Octane**, **Reverb**, **OpenTelemetry SDK**, **Pennant**, **Spatie Image** y **OpenAI SDK**. | **NINGUNO de esos 7 paquetes existe en `composer.json`**. El propio `config/horizon.php:10-15` admite `DEPENDENCIA NO INSTALADA`. |
| 9 | **Estado de CVEs** | `SECURITY.md:285,654` afirma `0 vulnerabilidades activas (32 resueltas)`. | **`56` CVEs activos hoy** (`33` Composer + `23` pnpm). |
| 10 | **`.env.example`** | Documentación de variables operativas. | `config/*.php` lee `311` variables `env()`; faltan **`186–190` variables** en `.env.example` (incl. `STRIPE_WEBHOOK_SECRET`, `CORS_*`, `APPLE_*`, `DB_READ_*`, `SENTRY_ENABLE_TRACING`). Contiene `<REDACTED_PASSWORD>` y referencia a certificado personal `010647095827.p12` (`L184`). |
| 11 | **Versión Laravel y MFA** | `ESTADO:74` dice Laravel `12.39.0`; `blueprint.md:18` dice `Laravel 11`; `README:341` dice versión activa `5.0.1`; `SECURITY:298` dice MFA *"preparado para implementar"*. | Real: Laravel `v12.70.2`, MFA TOTP ya implementado (`MfaService`/`MfaController`). `KNOWN_WARNINGS.md` congelado en `v5.4.2`. |
| 12 | **Conflicto de Licencias** | `composer.json:18` declara **`AGPL-3.0-or-later`**. | `package.json:44` declara **`MIT`** (incompatibilidad legal para clientes comerciales). |
| 13 | **3 Dominios Productivos** | `.env.example` y `Caddyfile` usan `api.scisenselab.com`. | `kubernetes/` usa `api.senselab.com` y `deploy-production.yml` usa `api.senselab-core.com`. |
| 14 | **Referencias a Archivos Muertos** | `ESTADO:148` (`docs/release_checklist.md`), `INDICE_AUDITORIAS:88` (`docs/ARQUITECTURA.md`), `SECURITY:133-134` (`EmpresaScope.php`, `EmpresaMiddleware.php`), `ESTADO:274-284` (`34` archivos `app/CQRS/`). | **Los 5 destinos no existen en disco** (`app/CQRS/` fue eliminado en v3.0.0). |
| 15 | **PHPStan Level 8** | Todos los índices destacan *"PHPStan Level 8 — 0 errores en 909/909 archivos"*. | `phpstan.neon` suprime Niveles 0–8 mediante 42 reglas comodín (`QA-01`). |

---

## Capítulo 12 — Plan Maestro de Remediación Ejecutable (Roadmap de 6 Semanas / 4 Fases)

### 12.1 Flujo de Ejecución y Proyección Realista de Calificación

```mermaid
flowchart LR
    Base["Estado Actual\n2026-12-09\n5.4 / 10\n(NO APTO PROD)"] --> F0["FASE 0 (Dias 1-3 · ~36h)\nEmergencia Seguridad, Secretos\ny Bloqueantes CI/Docker\nProyeccion: 7.2 / 10"]
    F0 --> F1["FASE 1 (Semanas 1-2 · ~85h)\nHacienda v4.4 Real, BD CRC 18,2,\nContabilidad/CxC/Inventario/Transporte\nProyeccion: 8.3 / 10"]
    F1 --> F2["FASE 2 (Semanas 3-4 · ~75h)\nColas Spatie, Redis Dual, Cache,\nRate Limit, OpenAPI 0-Ghost & Regla 2\nProyeccion: 9.0 / 10"]
    F2 --> F3["FASE 3 (Semanas 5-6 · ~65h)\nPHPStan Honesto, CI MySQL/PG,\nFrankenPHP/Octane, K8s & Planilla CR\nProyeccion: 9.5 / 10 (ENTERPRISE)"]
```

### 12.2 Backlog Detallado por Fase, Esfuerzo y *Definition of Done*

#### 🚨 FASE 0 — Contención de Emergencia y Bloqueantes de Seguridad (Días 1–3 · ~36 horas)

| Orden | Tarea Crítica | IDs Cerrados | Esfuerzo | *Definition of Done* (Criterio Verificable) |
|---|---|---|---:|---|
| 0.1 | Verificar firma RS256 JWKS + `iss`/`aud`/`exp` + MFA en `AppleAuthController` (`AppleOAuthService`); validar `redirect_origin` contra lista blanca + token opaco de intercambio en Google/Apple OAuth | `SEC-01`, `SEC-05` | 6 h | Test Feature que rechaza JWT sin firma/forjado con 401 y rechaza `redirect_origin=https://evil.example` con 422; MFA obligatorio en SSO. |
| 0.2 | Endurecer `BelongsToTenant.php` (overwrite `creating`, bloquear cambio `empresa_id` en `updating`, `qualifyColumn`, fail-closed HTTP) y remover `empresa_id` de los 25 FormRequests | `SEC-02`, `DB-07` | 5 h | Test de intento de inyección `empresa_id` en `POST`/`PUT` confirma aislamiento total y rechazo de transferencia cross-tenant. |
| 0.3 | Separar permisos de `Administrador` vs `Super Administrador` en `RolesSeeder`; bloquear escritura de tenant en `RolPolicy`/`PermisoPolicy`; validar tenant y no-escalada en `RolUsuarioService`/`UsuarioService`; limpiar caché de permisos al revocar roles | `SEC-03`, `SEC-13` | 5 h | Test demuestra que un usuario auto-registrado por Google SSO recibe 403 al intentar crear permisos, editar `Rol #1` o asignar `Super Administrador`. |
| 0.4 | Cerrar emisión gratuita/reembolso público en `TransportSelfServiceTicketService::verifyFailedBooking()`; exigir `token_bloqueo` y `auth('sanctum')->id()` en `TransportTripSeatController`; cerrar bypass simulado Enterprise y header `X-Senselab-Tenant-Id` en `TenantSubscriptionController` | `SEC-04`, `SEC-11`, `SEC-14` | 5 h | Tests Feature confirman 401/403 en `verify-failed-booking`, 503 sin Stripe en prod y aislamiento de `getProfile()`. |
| 0.5 | Aplicar `ValidateWebhookUrlRule` endurecida (IPv4+IPv6, puertos `[443]`) a `Store/UpdateTenantWebhookRequest` y crear `SafeWebhookHttpClient` con `withoutRedirecting()` + `CURLOPT_RESOLVE`; remover `file_get_contents`/`http` arbitrario de `GeminiService`/`OpenAIService` | `SEC-06`, `DOM-15` | 5 h | Test SSRF confirma bloqueo de `169.254.169.254`, `::ffff:127.0.0.1`, `127.0.0.1` vía redirect 307 y rutas locales `.env`. |
| 0.6 | Corregir `.dockerignore` (excluir `aws-pem/`, `*.pem`, `.env*`, `certificates/`); corregir `rsync --delete` en `deploy-production.yml`/`deploy-staging.yml`; rotar llaves AWS/admin/DB; limpiar contraseñas en `2026_06_15`/`2026_06_16`/`FoundersSeeder`; fijar `Caddyfile.production:443` (`@internal_only`, quitar `:5173`, strip `CF-Connecting-IP`); desactivar worker mode en `Dockerfile.frankenphp` y agregar `USER` no-root | `SEC-08`, `SEC-12`, `OPS-01`, `OPS-02`, `PERF-01` | 6 h | `docker build` verificado sin `.pem`/`.env` en capas (`docker history` + `trivy image`); `CADDY_ASK_TOKEN` obligatorio; `trivy-action` fijado a SHA. |
| 0.7 | Remediación de 56 CVEs: `composer update laravel/framework symfony/* --with-all-dependencies`, eliminar `surge` de `package.json`, declarar `ext-bcmath`/`ext-openssl`/`ext-dom`/`ext-simplexml` en `composer.json` | `OPS-05` | 4 h | `composer audit` = **0 advisories**; `pnpm audit` = **0 vulnerabilities**. |

#### 🔥 FASE 1 — Integridad Fiscal Hacienda v4.4, Base de Datos y Motor Financiero (Semanas 1–2 · ~85 horas)

| Orden | Tarea Crítica | IDs Cerrados | Esfuerzo | *Definition of Done* |
|---|---|---|---:|---|
| 1.1 | **Rescate Hacienda FE v4.4:** corregir `ClaveNumericaGenerator` (`506` + `dmy`), reescribir `XadesEpesSigner` (timestamp único, C14N in-tree, política v4.4 real + hash 32 bytes, `gmp_strval` serial, `strtr` RDN, `LIBXML_NONET`), arreglar `FirmaDigitalService` (`openssl pkcs12 -legacy`, `$certs['pkey']`, `validateReference()`), corregir orden/tags de `XmlComprobanteBuilder` + `$doc->schemaValidate()` contra XSD oficial v4.4, agregar `empresa_id`+`BelongsToTenant`+`'encrypted'` a `FeOAuthToken` (margen 45s + `Cache::lock`), corregir `EnviarComprobanteJob`/`ConsultarEstadoComprobanteJob` (`num_identificacion_dgt`, `ind-estado`/`respuesta-xml`, tope de sondeo, `onQueue('hacienda')`), enrutar todos los consecutivos a `ConsecutivoFeService::obtenerSiguiente()` y retirar `hacienda_comprobantes` | `DOM-01`, `DOM-02`, `DOM-03`, `DOM-04`, `DB-01`, `DB-08` | 28 h | XML generado y firmado pasa `$doc->schemaValidate()` oficial v4.4 y validación XAdES completa con `validateReference() === true`; golden test contra sandbox Hacienda. |
| 1.2 | **Migración de Integridad de Esquema:** ampliar `decimal(10,2)`/`(12,2)` → `decimal(18,2)` y `decimal(4,2)` → `decimal(5,2)`; convertir 35+ FKs fiscales de `CASCADE` → `RESTRICT`; reemplazar `unique_horario_asiento` en `tiquetes_detalle` por índice único parcial con columna generada; agregar FKs/índices en `pagos`/`pagos_nomina`; corregir `cuentas_contables` (FK única + `UNIQUE(empresa_id, codigo)`); corregir `config/database.php` (eliminar `'read' => []` + `'engine' => 'InnoDB'`) y `my.cnf` (`trx_commit = 1`); corregir `Configuracion`, 4 pivots `withTimestamps`, 8 modelos `HasActiveScope`, 11 modelos `HasCustomSoftDeletes`, `HasAuditFields` y `HasCustomSoftDeletes` bulk delete | `DB-03`, `DB-04`, `DB-05`, `DB-06`, `DB-09`, `DB-10` | 20 h | Migración pasa `migrate` + `migrate:rollback` en **MySQL 8 y PostgreSQL 16**; test inserta venta ₡250,000,000.00 y exoneración `100.00%` sin error; test revende asiento cancelado/cambiado. |
| 1.3 | **Integridad Contable, CxC/CxP, D-104/D-151 y Conciliación:** actualizar `monto_pendiente` + `lockForUpdate()` + anti-sobrepago + `bcmath` en `PagoService`/`PagoCuenta*Service`; inmutabilidad de `Mayorizado` + `reversar()` + secuencia bloqueada en `AsientoContableService`; sacar Órdenes de Compra de crédito IVA D-104 + conversión cambiaria `bcmul` + anti-CSV-injection en `TaxReportingService`; separar tabla `extractos_bancarios_lineas` + arreglar parser `1250,50` y fechas CR en `ConciliacionBancariaService` | `DOM-05`, `DOM-06`, `DOM-07`, `DOM-08` | 22 h | Suite financiera con aserciones estrictas (0 `[200,201,422]`) valida partida doble exacta en `bcmath`, `monto_pendiente == 0` al pagar, D-104 multicurrency y conciliación sin auto-match. |
| 1.4 | **Inventario, Compras y Ventas Atómicas:** `lockForUpdate()` sobre headers e inventario ordenado por `producto_id` en `Entrada/SalidaInventarioService`, `OrdenCompraService` (agregar duplicados) y `VentaService` (verificar stock bajo lock, fix `numero_identificacion`/`estado_venta`/`monto_total_venta`, generar `SalidaInventario`+`CxC`+`Asiento`+`FE` y `anular()` completo); agregar `lockForUpdate()` a `MovimientoBancarioService` | `DOM-09`, `DOM-10`, `DOM-11`, `SEC-10` | 15 h | Tests de concurrencia/idempotencia en MySQL verifican 0 stock negativo, 0 doble recepción y 0 corrupción de saldos bancarios. |

#### ⚙️ FASE 2 — Arquitectura API, Contratos OpenAPI/TS, Colas, Caché, RBAC y Compliance (Semanas 3–4 · ~75 horas)

| Orden | Tarea Crítica | IDs Cerrados | Esfuerzo | *Definition of Done* |
|---|---|---|---:|---|
| 2.1 | **Colas, Redis Dual y Caché Seguro:** implementar `NotTenantAware`/`TenantAware` en los 10 jobs; subir `retry_after = 660` y `after_commit = true`; separar `redis-cache` (`allkeys-lru`) y `redis-queue` (`noeviction`, AOF, `requirepass`); fijar `CACHE_STORE=redis` en Compose; corregir `HasCacheableQueries::getTenantId()` (Spatie `currentTenant` + bypass si 0); eliminar los 3 `Cache::flush()`; corregir `ReportExportService` (`empresa_id` + UUID + disco compartido); corregir `ThrottleRequestsWithRetryAfter` (post-auth, sin `'/'`, Lua atómico), `ETagMiddleware` (preservar `SecurityHeaders` + `Vary`) y `routes/console.php` (`onOneServer()`) | `PERF-02`, `PERF-03`, `PERF-04`, `PERF-05`, `PERF-06`, `PERF-10`, `PERF-12`, `SEC-17`, `SEC-19` | 20 h | Pruebas de integración en Redis verifican 0 fallos Spatie en jobs, 0 envenenamiento `tenant_0:*`, rate limit diferenciado por usuario y 0 pérdida de cabeceras en `304`. |
| 2.2 | **Rutas Rotas, OpenAPI 0-Ghost y Contratos TS:** arreglar los 11 implicit model bindings, las 2 rutas sombreadas y `por-vencer/list`; eliminar `public/docs/api-docs.json` (v1.0.0); alinear todos los `#[OA\*]` singulares con las rutas reales (0 ghost ops, 0 colisiones §4.7.9); agregar `security` faltante; actualizar `SenselabPaginatedResponse<T>` y regenerar `senselab-api.types.d.ts`; agregar **test PHPUnit CI de paridad Router ↔ OpenAPI** | `API-01`, `API-02`, `API-03`, `API-04` | 16 h | Test automatizado `OpenApiRouterParityTest` pasa con `ghost_ops === 0` y `collisions === 0`. |
| 2.3 | **Cierre Real de Regla 2, RBAC 100%, SQLi y Cifrado:** extraer Services + 15 FormRequests para `Api/V1/AI/*` (arreglar `ContentController` `facturas` → `Venta`/`CxC` + tenant filter, `dv.subtotal_linea`, `numero_identificacion`, contrato `AIServiceInterface`, PII/consentimiento IA y cuotas por tenant); extraer Services para Tier C1 prioritarios (`TenantSubscription`, `Gdpr`, `OAuthProvisioning`, `HaciendaWorkflow`, `CuentaBancaria`, `EntidadEtiqueta`); proteger las ~70 rutas autenticadas sin RBAC y dividir los 11 `apiResource` `OR`; whitelist `sort_by` en `BaseService` + `CabyController`; casts `'encrypted'` en `Webhook`/`CuentaBancaria`/`FeOAuthToken` + fix mutador `ConfiguracionApi`; centralizar renderizado JSON de excepciones en `bootstrap/app.php` | `SEC-09`, `SEC-13`, `SEC-15`, `SEC-16`, `DOM-15` | 25 h | 0 `Validator::make()` y 0 `DB::table()` en controladores; 0 rutas sensibles sin RBAC; 0 `sort_by` sin whitelist. |
| 2.4 | **GDPR + Legal Hold CNPT + Observabilidad Limpia:** agregar `empresa_id` + `BelongsToTenant` a `AuditLog`, `GdprDeletionRequest`, `DataRetentionPolicy`; implementar `StatutoryRetentionRegistry` (piso 5 años, prohibir `hard_delete` fiscal), whitelist estricto en `DataRetentionPolicy` y `ExecuteApprovedGdprRequestsJob`; corregir `AuditObserver` (`auth('sanctum')`, `empresa_id`, `Str::uuid()`, caché de políticas), `HealthCheckController:146`, `MetricsController` (quitar `throttle:reports`), `RequestMetricsMiddleware` (route templates) y `SentryService:69` | `SEC-07`, `SEC-18`, `SEC-20`, `DOM-16`, `PERF-11` | 14 h | Test confirma bloqueo de borrado fiscal <5 años, aislamiento total de `AuditLog`/`GDPR` y `GET /api/health/details` retornando 200 autenticado con Sanctum. |

#### 🚀 FASE 3 — QA Real (PHPStan/MySQL), Planilla CR, FrankenPHP/Octane, Kubernetes y Saneamiento Repo (Semanas 5–6 · ~65 horas)

| Orden | Tarea Crítica | IDs Cerrados | Esfuerzo | *Definition of Done* |
|---|---|---|---:|---|
| 3.1 | **PHPStan Honesto + CI MySQL 8 / PostgreSQL + Cobertura Real:** eliminar las 6 familias comodín de `phpstan.neon` y generar baseline real; activar matriz CI en **MySQL 8.0** (corrigiendo `AuditoriaActividadController.php:217-231` y `2025_11_24_120000` para PG); fijar todas las GitHub Actions a commit SHA + `permissions:` + `dependabot.yml` + `gitleaks` + `pnpm audit` + arreglar Sonar `coverage.xml`; unificar formateador (Pint o PHP-CS-Fixer); escribir tests para IA, Transporte, Stripe Webhook y ampliar `MultiTenantIsolationTest` a los **57 modelos `BelongsToTenant`** | `QA-01`, `QA-02`, `QA-03`, `QA-04`, `QA-05`, `OPS-02` | 24 h | CI verde ejecutando PHPUnit en MySQL 8.0, `phpstan.neon` sin comodines de Nivel 0–8, 57/57 modelos validados en `MultiTenantIsolationTest` y 0 aserciones permisivas. |
| 3.2 | **Motor Regulatorio de Planilla/CCSS & Endurecimiento Transporte/APIs CR:** implementar `CostaRicaPayrollCalculatorService` en `bcmath` con tablas paramétricas versionadas por vigencia (CCSS obrero/patronal, Renta Art. 33, Aguinaldo, Vacaciones) y cablear `PeriodoNominaService::procesar()`; incluir `'Cambiado'` en filtros de asientos ocupados y corregir `TiqueteDetalleService`; pasar BCCR a `POST`, corregir `AresepTransportService::parseFloat()`, fail-closed en exoneraciones y circuit breaker Redis | `DOM-12`, `DOM-13`, `DOM-14` | 20 h | Suite unitaria paramétrica verifica cálculos exactos de planilla al céntimo en `bcmath` y generación atómica de `PagoNomina`/`PlanillaCcss`/`AsientoContable`. |
| 3.3 | **Kubernetes Endurecido + FrankenPHP/Octane + N+1:** implementar `queue:health` (o probe nativa), añadir colas `webhooks,default` + PVC al worker K8s, corregir `namePrefix` DNS, alinear ConfigMap/Secret a ExternalSecrets, añadir `securityContext`/`PDB`/`NetworkPolicy`/Backup CronJob; instalar `laravel/octane` (con limpieza de `currentTenant`/Log/Sentry) o mantener FrankenPHP clásico; corregir los 10 API Resources con N+1 y retirar los 61 DTOs/3 Exceptions/paquetes fantasma | `OPS-03`, `PERF-01`, `PERF-07`, `PERF-08`, `PERF-09` | 15 h | `kubectl kustomize kubernetes/overlays/production` válido sin errores; test `preventLazyLoading()` verde en todos los Resources. |
| 3.4 | **Saneamiento Git, Scripts y Documentación Única:** des-rastrear `vendor/` (15,368 archivos) y los 7 PDFs en raíz; actualizar `.env.example` (+186 variables); resolver conflicto legal `AGPL-3.0-or-later` vs `MIT`; unificar dominio productivo; sincronizar `README.md`, `ESTADO_ACTUAL_PROYECTO.md`, `SECURITY.md`, `KNOWN_WARNINGS.md`, `Makefile` y `scripts/deploy.sh` | `OPS-04`, `DOC-01` | 6 h | `git ls-files vendor/ | wc -l` = `0`; `make ci-quality` funcional; 0 discrepancias entre documentación y métricas reales. |

---

## Apéndices Técnicos de Referencia Completa

### Apéndice A — Índice Maestro Consolidado de Hallazgos por Dominio e ID

| ID | Pilar | Sev. | Resumen Técnico | Fase |
|---|---|---|---|---|
| **`SEC-01`** | Seguridad / Auth | 🔴 P0 | Bypass total de auth y MFA en `AppleAuthController` (JWT `base64_decode` sin firma JWKS ni `iss`/`aud`/`exp`) | Fase 0 |
| **`SEC-02`** | Multi-Tenancy | 🔴 P0 | Inyección/transferencia cross-tenant vía `empresa_id` en `$fillable` (55 modelos) + 25 FormRequests + `BelongsToTenant` sin overwrite ni `updating` hook | Fase 0 |
| **`SEC-03`** | RBAC / AuthZ | 🔴 P0 | Auto-registro SSO otorga `Administrador` (378 permisos sobre `roles`/`permisos` globales) + auto-asignación de `Super Administrador` en `RolUsuarioController` | Fase 0 |
| **`SEC-04`** | Negocio / Fraude | 🔴 P0 | Emisión gratuita de boletos `'Vendido'/'pagado'`, disparo no autenticado de reembolsos y cambio cross-tenant en `TransportSelfServiceTicketService` | Fase 0 |
| **`SEC-05`** | Seguridad / OAuth | 🔴 P0 | Open Redirect en Google/Apple OAuth filtrando Sanctum Bearer token en query string + bypass de MFA | Fase 0 |
| **`SEC-06`** | Seguridad / SSRF | 🔴 P0 | SSRF sin validación en webhooks del portal + seguimiento de redirects 307 guardando 2,000 bytes internos en `webhook_logs` + bypass IPv6/DNS rebinding | Fase 0 |
| **`SEC-07`** | Compliance / SQLi | 🔴 P0 | SQLi sin whitelist de tablas/columnas/operadores en `DataRetentionPolicy` + exposición cross-tenant de `AuditLog` y `GdprDeletionRequest` | Fase 2 |
| **`SEC-08`** | Secretos / Git | 🔴 P0 | Contraseñas administrativas en texto plano en `2026_06_15`/`2026_06_16`, `echo` de contraseñas en `FoundersSeeder`, `.env.testing` y `init.sql` en Git | Fase 0 |
| **`SEC-09`** | IA / Multi-Tenancy | 🟠 P1 | Exfiltración cross-tenant `DB::table('clientes')` + crash 500 por tabla inexistente `facturas` en `ContentController` | Fase 2 |
| **`SEC-10`** | Multi-Tenancy | 🟠 P1 | `EmpresaController::index()` enumera todos los tenants; `Producto::withoutGlobalScopes()->update()` sin `empresa_id` en EntradaInventario/OrdenCompra | Fase 1 |
| **`SEC-11`** | Billing / SaaS | 🟠 P1 | Header `X-Senselab-Tenant-Id` sin validar en `getProfile()` + bypass simulado a plan `enterprise` + `EnforceTenantPlanLimits` ignora `status` | Fase 0 |
| **`SEC-12`** | Perímetro / Proxy | 🟠 P1 | `TrustCloudflareProxy` confía en `CF-Connecting-IP` desde RFC1918; Caddy `:443` sin `@internal_only` permite evadir métricas, `caddyAsk` y rate limit | Fase 0 |
| **`SEC-13`** | RBAC / AuthZ | 🟠 P1 | 84 rutas autenticadas con 0 RBAC + 11 `apiResource` con middleware `OR` + caché de permisos obsoleto 1h tras revocación | Fase 2 |
| **`SEC-14`** | Transporte / BOLA | 🟠 P1 | `releaseSeat()` sin ownership cuando omiten parámetros + spoofing de `user_id` desde body + sin límite de bloqueos por sesión/IP | Fase 0 |
| **`SEC-15`** | Seguridad / SQLi | 🟠 P1 | `BaseService::applyOrdering()` y `CabyController:165` pasan `sort_by`/`sort_order` sin whitelist a `orderBy()` | Fase 2 |
| **`SEC-16`** | Criptografía | 🟠 P1 | `FeOAuthToken`, `Webhook.secret`, `CuentaBancaria.iban` en texto plano; bug orden mutador `ConfiguracionApi`; `hasPermissionTo()` inexistente | Fase 2 |
| **`SEC-17`** | Rate Limit / DoS | 🟡 P2 | Regex `'/'` en `ThrottleRequestsWithRetryAfter`, OOM DoS en `RequestMetricsMiddleware`, `Cache::flush()` en `PermissionService` | Fase 2 |
| **`SEC-18`** | RBAC / GDPR | 🟡 P2 | 8 slugs ingleses ausentes de `PermisosSeeder`, `hasRole('admin')` vs `Administrador`, OTP sin `hash_equals()` ni tope de intentos | Fase 2 |
| **`SEC-19`** | Auth / Tenancy | 🟡 P2 | Login permitido en empresas suspendidas, `TenantFinder` resuelve inactivas, `AuthenticateApiKey` sin `forgetCurrent()` en `finally` | Fase 2 |
| **`SEC-20`** | Auditoría / Logs | 🟡 P2 | `md5(time())` en `AuditObserver`, `$user->name`/`$model->tenant_id` nulos, `LogRequest` pre-auth logueando query strings sensibles | Fase 2 |
| **`SEC-21`** | Hardening | 🔵 P3 | CORS fallback `localhost`, API keys 128-bit, `BasePolicy::ownsResource` nullable, `eliminado = now()` | Fase 2 |
| **`DB-01`** | Base de Datos | 🔴 P0 | Split-brain fiscal de 3 vías (`hacienda_comprobantes` vs `comprobantes_electronicos_fe` vs `ventas`), códigos DGT erróneos y `venta_id` inexistente | Fase 1 |
| **`DB-02`** | Migraciones | 🟠 P1 | `2025_11_24_120000` `down()` roto (`dropForeign([$name])`), omitido en SQLite y crash en PostgreSQL (`DATABASE()`/backticks); `2026_04_07` encoge `clave` 50→29 | Fase 1 |
| **`DB-03`** | Precisión CRC | 🔴 P0 | Desbordamiento `decimal(10,2)` (techo ₡99.99M) en `ventas`, `detalle_asientos`, `pagos`, `pagos_nomina` y `decimal(4,2)` impidiendo exoneración `100.00%` | Fase 1 |
| **`DB-04`** | Integridad / Legal | 🔴 P0 | 97 `ON DELETE CASCADE` (35+ tablas fiscales/contables/auditoría/GDPR) violando retención legal DGT de 5 años (CNPT Art. 109) | Fase 1 |
| **`DB-05`** | Esquema / Unicidad | 🔴 P0 | `tiquetes_detalle` `UNIQUE(horario_ruta_id, asiento_numero)` bloquea permanentemente asientos cancelados/cambiados/multitramo | Fase 1 |
| **`DB-06`** | Eloquent / Crash | 🔴 P0 | `Configuracion` consulta columnas inexistentes `activo`/`eliminado` (`SQLSTATE[42S22]`) y chequeo unicidad muerto en `create()` | Fase 1 |
| **`DB-07`** | Eloquent / Schema | 🟠 P1 | `eliminado` en `$fillable` de 6 modelos; `BusUnidad` sin columnas plantilla; 8 modelos con `HasActiveScope` roto; 11 sin `HasCustomSoftDeletes`; 4 pivots `withTimestamps` rotos | Fase 1 |
| **`DB-08`** | Multi-Tenancy DB | 🔴 P0 | `fe_oauth_tokens` sin `empresa_id` ni `BelongsToTenant` + `scopeUltimoValido(): Builder` lanzando `TypeError` | Fase 1 |
| **`DB-09`** | Traits / SoftDelete | 🔴 P0 | `HasCustomSoftDeletes` ejecuta HARD DELETE en bulk `where()->delete()`, no persiste `deleted_by` y deja `restore()` con `exists=false`/`activo=false` | Fase 1 |
| **`DB-10`** | Config DB | 🔴 P0 | `config/database.php:75-80` define `'read' => []` abriendo 2× conexiones PDO por worker + `'engine' => null` | Fase 1 |
| **`API-01`** | Routing / Binding | 🔴 P0 | 11 rutas vivas devuelven 200 silencioso con `new Model()` vacío por desajuste de implicit route-model binding (incl. `DELETE /usuarios/{u}/roles/{r}`) | Fase 2 |
| **`API-02`** | Routing / OpenAPI | 🔴 P0 | 2 rutas 100% sombreadas (`por-entidad`, `actualizar-multiples`) + 176/684 ops fantasma (25.7%) en OpenAPI/TS + `public/docs/api-docs.json` congelado en v1.0.0 | Fase 2 |
| **`API-03`** | Routing / Regla 2 | 🟠 P1 | `por-vencer/list` apunta a `vencidas()`; solo 56/109 (51.4%) controladores thin; 24 de negocio sin Service; 15 `Validator::make()` inline; 61/76 DTOs muertos | Fase 2 |
| **`API-04`** | REST / Contratos | 🟡 P2 | 4 esquemas de versionado, 21 grupos de rutas duplicadas, `GET` con 4 escrituras (`getProfile`/`mfa-setup`), 5 formatos de paginación, 36 controllers tragando excepciones | Fase 2 |
| **`DOM-01`** | Hacienda v4.4 | 🔴 P0 | `ClaveNumericaGenerator` genera `5` + `dmY` en vez de `506` + `dmy` (100% rechazo en Hacienda) | Fase 1 |
| **`DOM-02`** | Hacienda XAdES | 🔴 P0 | `XadesEpesSigner`: doble `Carbon::now()`, política placeholder `DGT-R-000-2024.pdf`, hash hex-en-base64 88 chars, `hexdec()` corrompiendo serial, doble escape RDN | Fase 1 |
| **`DOM-03`** | Hacienda XML/Firma | 🔴 P0 | `FirmaDigitalService` (`convertirP12Legacy` roto + `$certs['key']` + `verificarFirma` sin `validateReference()`); `XmlComprobanteBuilder` orden/tags v4.4 inválidos y sin tipo 10 REP | Fase 1 |
| **`DOM-04`** | Hacienda Jobs/OAuth | 🔴 P0 | `OAuthTokenManager` storm `diffInMinutes <= 5`; `EnviarComprobanteJob`/`SyncHaciendaJob` columnas inexistentes; `ConsultarEstado` lee `estado` → bucle infinito; `generarConsecutivo()` sin lock | Fase 1 |
| **`DOM-05`** | CxC / CxP / Pagos | 🔴 P0 | `PagoService`/`PagoCuenta*Service` nunca actualizan `monto_pendiente`, sin `lockForUpdate()`, sin anti-sobrepago y estado atascado al reversar | Fase 1 |
| **`DOM-06`** | Contabilidad | 🔴 P0 | `AsientoContableService` permite editar/borrar `Mayorizado`, acepta bypass de estado, usa tolerancia `float < 0.01` y secuencia sin lock | Fase 1 |
| **`DOM-07`** | Tributación CR | 🔴 P0 | `TaxReportingService`: crédito IVA ilegal desde Órdenes de Compra (Ley 9635 Art. 21), suma USD+CRC sin FX, clamping negativo y CSV formula injection | Fase 1 |
| **`DOM-08`** | Bancos SINPE/ACH | 🔴 P0 | `ConciliacionBancariaService`: importa extracto en tabla de libros (auto-conciliación), inflación 100× en `"1250,50"`, flip de fecha US y sin locks | Fase 1 |
| **`DOM-09`** | Inventario | 🔴 P0 | `Entrada/SalidaInventarioService`: doble procesamiento sin lock de header, documentos cancelados procesables, cross-tenant `Producto` update | Fase 1 |
| **`DOM-10`** | Compras B2B | 🔴 P0 | `OrdenCompraService`: `recibir()` sin locks, `producto_id` duplicado recibe 200%, divergencia GL vs Kardex y aritmética 100% `float` | Fase 1 |
| **`DOM-11`** | Ventas / POS | 🔴 P0 | `VentaService`: FE sin `<Receptor>` (`identificacion`), sin líneas, cédula ficticia, crash `generarReportePdf`, TOCTOU stock negativo, `anular()` incompleto | Fase 1 |
| **`DOM-12`** | Planilla / CCSS | 🔴 P0 | Sin motor regulatorio CCSS/Renta/Aguinaldo/Vacaciones; `PeriodoNominaService::procesar()` es stub; `NominaEmpleado` sin `BelongsToTenant` | Fase 3 |
| **`DOM-13`** | Transporte | 🔴 P0 | Consultas de ocupación olvidan estado `'Cambiado'`, `changeTrip` sin ajustar `asientos_disponibles`, `TiqueteDetalleService` ignora bloqueos y sin lock | Fase 3 |
| **`DOM-14`** | APIs Públicas CR | 🟠 P1 | BCCR token en GET; `AresepTransportService::parseFloat()` 100×; `forzarRefresco` destruye caché antes del fetch; exoneración fail-open; sin circuit breaker | Fase 3 |
| **`DOM-15`** | Inteligencia Artificial | 🔴 P0 | SSRF/LFI en `prepareImageData()`, crashes SQL (`dv.subtotal`, `num_identificacion`), contrato roto OpenAI/Gemini, PII a Gemini Free Tier, prompt injection, placeholder `L294` | Fase 0 / 2 |
| **`DOM-16`** | Legal GDPR/CNPT | 🔴 P0 | Borrado GDPR sin legal-hold de 5 años sobre tablas fiscales CNPT Art. 51/109; sin job ejecutor; `executeArchive()` stub | Fase 2 |
| **`PERF-01`** | FrankenPHP | 🔴 P0 | `FRANKENPHP_CONFIG="worker ./public/index.php"` sin `laravel/octane` (crash-loop + 9 vectores de fuga cross-tenant) | Fase 0 / 3 |
| **`PERF-02`** | Colas / Tenancy | 🔴 P0 | `queues_are_tenant_aware_by_default => true` con 0/10 jobs implementando `NotTenantAware`/`TenantAware` | Fase 2 |
| **`PERF-03`** | Colas / Concurrencia | 🔴 P0 | `retry_after = 90s` < `--timeout=120` y job `$timeout=600s`; `after_commit = false`; 3 jobs de Hacienda en cola `default` | Fase 2 |
| **`PERF-04`** | Caché | 🔴 P0 | `HasCacheableQueries` envenena `tenant_0:*`; split-brain `CACHE_DRIVER` vs `CACHE_STORE`; 3 `Cache::flush()` destructivos; 40k escrituras muertas; `ETagMiddleware` borra `SecurityHeaders` | Fase 2 |
| **`PERF-05`** | Rate Limiting | 🔴 P0 | Global pre-auth degrada todos los usuarios a guest 30 req/min + ban IP 1h; condición de carrera `TTL = -1` en Redis; `usleep()` en Hacienda | Fase 2 |
| **`PERF-06`** | Redis / MySQL | 🔴 P0 | Redis único 256MB `allkeys-lru` sin auth expulsa colas/locks; MySQL `innodb_flush_log_at_trx_commit = 2` | Fase 2 |
| **`PERF-07`** | Read Replicas | 🟡 P2 | `UseReadReplica` 0 usos y rompe `'sticky' => true` vía `DB::setDefaultConnection()`; mismatch `DB_READ_HOSTS` vs `DB_READ_HOST` | Fase 3 |
| **`PERF-08`** | Performance / N+1 | 🟠 P1 | 10 API Resources con trampas N+1 verificadas + `HeaderSubdomainTenantFinder` sin caché + `AuditObserver` query por escritura | Fase 3 |
| **`PERF-09`** | Memoria / Precisión | 🟠 P1 | Queries sin límite (39 scans en `TaxReportingService`, `AnomalyDetectionService`, `ProcessImportJob` RAM), 487 casts `(float)`, `MovimientoBancarioService` sin lock | Fase 1 / 3 |
| **`PERF-10`** | Multi-Tenancy I/O | 🔴 P0 | `ReportExportService` colisiona nombres de archivo sin `empresa_id`/UUID con `deleteFileAfterSend(true)` (fuga de reportes entre tenants) | Fase 2 |
| **`PERF-11`** | Observabilidad | 🟠 P1 | Cardinalidad ilimitada en `RequestMetricsMiddleware`, `/api/metrics` con `throttle:reports` (5/min), `HealthCheckController:146` crash 500, `SentryService:69` `TypeError`, stack fantasma | Fase 2 |
| **`PERF-12`** | Scheduler / CLI | 🟠 P1 | `DispatchWebhookListener` síncrono; 6 cron jobs sin `onOneServer()`; `TenantMigrateAllCommand --parallel` corrompe BD compartida | Fase 2 |
| **`QA-01`** | Static Analysis | 🔴 P0 | `phpstan.neon` (42 `ignoreErrors`) neutraliza Niveles 0–8 (undefined methods/properties, type mismatches, nulls) enmascarando bugs en producción | Fase 3 |
| **`QA-02`** | Quality Gates | 🟠 P1 | Sonar `coverage.xml` roto por `sed` + `sonar.test.exclusions=tests/**`; Infection solo Unit; conflicto Pint vs PHP-CS-Fixer; `phpcpd` abandonado | Fase 3 |
| **`QA-03`** | Cobertura Tests | 🟠 P1 | 0 tests en IA services / 5 IA controllers, Transporte Self-Service, Reservas, Stripe Webhook; 42 servicios sin unit tests; `MultiTenantIsolationTest` solo 2/57 modelos | Fase 3 |
| **`QA-04`** | Calidad Tests | 🟠 P1 | Aserciones tautológicas (`FinancialModuleTest:99`, `MetricsControllerTest:69`, `MultiTenantIsolationTest:260`); Pact `/pact/provider-states` inexistente; 7 factories rotas | Fase 3 |
| **`QA-05`** | Paridad DB CI | 🟠 P1 | 0 tests contra MySQL/PG en CI (`phpunit.xml:37` fuerza SQLite); 11 `lockForUpdate()` no-op; 37 FKs omitidas; bug `ONLY_FULL_GROUP_BY` en `AuditoriaActividadController:217-231` | Fase 3 |
| **`OPS-01`** | Docker / Secretos | 🔴 P0 | `.dockerignore` hornea `aws-pem/Senselab-key-holder.pem` y `.p12` en imágenes; `Dockerfile.frankenphp` como `root`; tags flotantes | Fase 0 |
| **`OPS-02`** | CI/CD Pipelines | 🔴 P0 | `deploy-production/staging.yml` borran `.env`/certs con `rsync --delete`; `trivy-action@master`; 0 actions fijadas a SHA; 0 `permissions:`; deploy duplicado en `ci-cd.yml` | Fase 0 / 3 |
| **`OPS-03`** | Kubernetes | 🔴 P0 | `CrashLoopBackOff` por `php artisan queue:health` inexistente; omite colas `webhooks`/`default`; sin PVC en worker; `namePrefix` rompe DNS; sin `SecurityContext`/`PDB`/`NetworkPolicy` | Fase 3 |
| **`OPS-04`** | Infra / Git | 🟠 P1 | 15,368 archivos `vendor/` (242 MB) + 7 PDFs (8.3 MB) en Git; Compose expone MySQL/Redis en `0.0.0.0`; Caddy `:443` apunta a Vite `:5173`; `deploy.sh` ignora fallos PHPUnit | Fase 0 / 3 |
| **`OPS-05`** | Supply Chain | 🔴 P0 | **56 CVEs activos**: 33 Composer (`laravel/framework v12.70.2`, `symfony/* v7.4.22`, `doctrine/annotations` abandonado) + 23 pnpm (`tar@7.5.22` vía `surge`) + extensiones PHP faltantes en `composer.json` | Fase 0 |
| **`DOC-01`** | Documentación | 🟡 P2 | 15 discrepancias mayores entre docs y código (paquetes fantasma Horizon/Octane/Reverb/Pennant/OTel, 186 env vars faltantes, conflicto `AGPL-3.0` vs `MIT`, 3 dominios, 5 enlaces rotos) | Fase 3 |

---

### Apéndice B — Inventario Verificado de los 109 Modelos Eloquent (`app/Models/`)

> Generado directamente por análisis estático sobre el 100% de `app/Models/*.php`, `database/migrations/*.php` y `database/factories/*.php` el **2026-12-09**.  
> **Leyenda:** `Tenant` = trait `BelongsToTenant` · `emp_id Fill.` = `'empresa_id'` en `$fillable` (riesgo `SEC-02`) · `SoftDelete` = estrategia implementada · `ActiveScope` = estado de `HasActiveScope` · `Fac.` = Factory existente.

| # | Modelo | Tabla | Tenant | `emp_id` Fill. | SoftDelete | ActiveScope | Fac. | Alertas Verificadas |
|---:|---|---|---|---:|---|---|---|---|
| 1 | `Almacen` | `almacenes` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 2 | `ApiKey` | `api_keys` | ✅ | 🔴 Sí | — | — | ❌ | — |
| 3 | `Archivo` | `archivos` | ✅ | 🔴 Sí | 🔴 Falta | — | ✅ | — |
| 4 | `AsientoBloqueoTemporal` | `asientos_bloqueos_temporales` | ✅ | 🔴 Sí | — | — | ❌ | 🟠 `HasFactory` sin factory |
| 5 | `AsientoContable` | `asientos_contables` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 6 | `AuditLog` | `audit_logs` | 🔴 Falta | ✅ No | — | — | ❌ | 🔴 Sin `empresa_id` + doble tabla auditoría |
| 7 | `AuditoriaActividad` | `auditoria_actividades` | ✅ | 🔴 Sí | — | — | ✅ | — |
| 8 | `BusAsiento` | `bus_asientos` | ✅ | 🔴 Sí | 🔴 Falta | — | ❌ | 🟠 `HasFactory` sin factory; `eliminado` en `$fillable` |
| 9 | `BusPlantillaAsiento` | `bus_plantillas_asientos` | ✅ | 🔴 Sí | 🔴 Falta | — | ❌ | 🟠 `HasFactory` sin factory; `eliminado` en `$fillable` |
| 10 | `BusUnidad` | `buses_unidades` | ✅ | 🔴 Sí | 🔴 Falta | — | ✅ | 🟠 Faltan columnas plantilla en `$fillable` |
| 11 | `Cabys` | `cabys` | 🌐 Catálogo | ✅ No | 🔴 Falta | — | ❌ | — |
| 12 | `Caja` | `cajas` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 13 | `CajaChica` | `caja_chica` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 14 | `Cargo` | `cargos` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 15 | `CategoriaProducto` | `categorias_productos` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 16 | `Cliente` | `clientes` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 17 | `CodigoActividadEconomica` | `codigos_actividad_economica` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 18 | `ComprobanteElectronicoFe` | `comprobantes_electronicos_fe` | ✅ | 🔴 Sí | Laravel (`deleted_at`) | — | ✅ | — |
| 19 | `ComprobanteRecibidoElectronico` | `comprobantes_recibidos_electronicos` | ✅ | 🔴 Sí | 🔴 Falta | — | ✅ | — |
| 20 | `ConciliacionBancaria` | `conciliaciones_bancarias` | ✅ | 🔴 Sí | — | — | ❌ | — |
| 21 | `Configuracion` | `configuraciones` | ✅ | 🔴 Sí | — | — | ✅ | 🔴 Crash `activo`/`eliminado` inexistentes |
| 22 | `ConfiguracionApi` | `configuraciones_api` | ✅ | 🔴 Sí | — | — | ✅ | 🟠 Bug orden mutador cifrado |
| 23 | `ConsecutivoFe` | `consecutivos_fe` | ✅ | 🔴 Sí | 🔴 Falta | — | ✅ | — |
| 24 | `CuentaBancaria` | `cuentas_bancarias` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | 🟠 `iban`/`numero_cuenta` texto plano |
| 25 | `CuentaContable` | `cuentas_contables` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | 🟠 Sin `UNIQUE(empresa_id,codigo)` + 2 FKs |
| 26 | `CuentaPorCobrar` | `cuentas_por_cobrar` | ✅ | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 27 | `CuentaPorPagar` | `cuentas_por_pagar` | ✅ | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 28 | `DataRetentionPolicy` | `data_retention_policies` | 🔴 Falta | ✅ No | — | — | ✅ | 🔴 SQLi + sin `empresa_id` + stub archive |
| 29 | `DeclaracionTributaria` | `declaraciones_tributarias` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | — |
| 30 | `DeduccionLegal` | `deducciones_legales` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | 🔴 Roto | ✅ | — |
| 31 | `Departamento` | `departamentos` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ❌ | — |
| 32 | `DetalleAsiento` | `detalle_asientos` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | 🔴 `debe`/`haber` `decimal(10,2)` |
| 33 | `DetalleEntradaInventario` | `detalle_entradas_inventario` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 34 | `DetalleOrdenCompra` | `detalle_ordenes_compra` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 35 | `DetallePresupuesto` | `detalle_presupuestos` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 36 | `DetalleSalidaInventario` | `detalle_salidas_inventario` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 37 | `DetalleVenta` | `detalle_ventas` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 38 | `Empleado` | `empleados` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 39 | `Empresa` | `empresas` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 40 | `EntidadEtiqueta` | `entidad_etiquetas` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 41 | `EntradaInventario` | `entradas_inventario` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 42 | `Etiqueta` | `etiquetas` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 43 | `FeCertificadoDigital` | `fe_certificados_digitales` | ✅ | 🔴 Sí | Laravel (`deleted_at`) | — | ✅ | — |
| 44 | `FeCodigoComercial` | `fe_codigo_comercial` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 45 | `FeDetalleSurtido` | `fe_detalle_surtido` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 46 | `FeInformacionReferencia` | `fe_informacion_referencia` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 47 | `FeLineaDescuento` | `fe_linea_descuentos` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 48 | `FeLineaDetalle` | `fe_lineas_detalle` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 49 | `FeLineaImpuesto` | `fe_linea_impuestos` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | 🟠 `exoneracion_porcentaje` `decimal(4,2)` |
| 50 | `FeMedioPago` | `fe_medios_pago` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 51 | `FeOAuthToken` | `fe_oauth_tokens` | 🔴 Falta | ✅ No | — | — | ✅ | 🔴 Sin `empresa_id` + `scopeUltimoValido` TypeError |
| 52 | `FeOtroCargo` | `fe_otros_cargos` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 53 | `FeSurtidoImpuesto` | `fe_surtido_impuesto` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 54 | `FormaPago` | `formas_pago` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 55 | `GdprDeletionRequest` | `gdpr_deletion_requests` | 🔴 Falta | ✅ No | — | — | ✅ | 🔴 Sin `empresa_id` + sin motor ejecución |
| 56 | `HaciendaComprobante` | `hacienda_comprobantes` | ✅ | 🔴 Sí | — | — | ❌ | 🔴 Split-brain FE + códigos DGT erróneos |
| 57 | `HorarioRuta` | `horarios_ruta` | ✅ | 🔴 Sí | 🔴 Falta | — | ✅ | — |
| 58 | `InventarioProducto` | `inventario_productos` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 59 | `LogAccesoSistema` | `logs_acceso_sistema` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 60 | `Marca` | `marcas` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 61 | `MensajeHacienda` | `mensajes_hacienda` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | — |
| 62 | `ModeloBus` | `modelos_buses` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 63 | `MovimientoBancario` | `movimientos_bancarios` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | — |
| 64 | `MovimientoCajaChica` | `movimientos_caja_chica` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 65 | `MovimientoPresupuesto` | `movimiento_presupuestos` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ❌ | — |
| 66 | `NominaEmpleado` | `nomina_empleados` | 🔴 Falta | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 67 | `Notificacion` | `notificaciones` | ✅ | 🔴 Sí | — | — | ✅ | — |
| 68 | `OrdenCompra` | `ordenes_compra` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 69 | `Pago` | `pagos` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | 🔴 `monto` `decimal(10,2)` + 0 FKs base |
| 70 | `PagoCuentaCobrar` | `pagos_cuentas_cobrar` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 71 | `PagoCuentaPagar` | `pagos_cuentas_pagar` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 72 | `PagoNomina` | `pagos_nomina` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | 🔴 `monto_*` `decimal(10,2)` + 0 FKs base |
| 73 | `PeriodoNomina` | `periodos_nomina` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 74 | `Permiso` | `permisos` | 🔴 Falta | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 75 | `PlanillaCcss` | `planillas_ccss` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | — |
| 76 | `Presupuesto` | `presupuestos` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 77 | `Producto` | `productos` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 78 | `Proveedor` | `proveedores` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 79 | `RegimenTributario` | `regimenes_tributarios` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 80 | `ReporteProgramado` | `reportes_programados` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | 🟠 `eliminado` en `$fillable` |
| 81 | `Reserva` | *(implícito: `reservas`)* | ✅ | 🔴 Sí | Laravel (`eliminado_en`) | — | ✅ | 🔵 Sin `$table` explícito + `eliminado_en` |
| 82 | `RetencionImpuesto` | `retenciones_impuestos` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | — |
| 83 | `Rol` | `roles` | 🔴 Falta | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 84 | `RolPermiso` | `roles_permisos` | 🔴 Falta | ✅ No | — | ✅ | ✅ | — |
| 85 | `RolUsuario` | `rol_usuario` | 🔴 Falta | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 86 | `Ruta` | `rutas` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 87 | `RutaParada` | `ruta_paradas` | ✅ | 🔴 Sí | 🔴 Falta | — | ❌ | 🟠 `HasFactory` sin factory; `eliminado` en `$fillable` |
| 88 | `RutaTarifaTramo` | `ruta_tarifas_tramos` | ✅ | 🔴 Sí | 🔴 Falta | — | ❌ | 🟠 `HasFactory` sin factory; `eliminado` en `$fillable` |
| 89 | `SalidaInventario` | `salidas_inventario` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 90 | `SesionUsuario` | `sesiones_usuarios` | ⚠️ Hijo/Padre | ✅ No | — | — | ✅ | — |
| 91 | `Subscription` | `subscriptions` | ✅ | 🔴 Sí | — | — | ❌ | — |
| 92 | `Sucursal` | `sucursales` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 93 | `TasaImpuesto` | `tasas_impuesto` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 94 | `TenantDomain` | `tenant_domains` | ✅ | 🔴 Sí | — | — | ❌ | — |
| 95 | `TenantUsage` | `tenant_usages` | 🔴 Falta | ✅ No | — | — | ❌ | — |
| 96 | `TipoCambioHistorial` | `tipos_cambio_historial` | 🌐 Catálogo | ✅ No | — | — | ✅ | — |
| 97 | `TipoCliente` | `tipos_clientes` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 98 | `TipoComprobanteFe` | `tipos_comprobantes_fe` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 99 | `TipoCuenta` | `tipos_cuentas` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 100 | `TipoImpuesto` | `tipos_impuesto` | 🌐 Catálogo | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 101 | `TiqueteDetalle` | `tiquetes_detalle` | ✅ | 🔴 Sí | 🔴 Falta | — | ✅ | 🔴 `UNIQUE` bloquea asientos liberados |
| 102 | `UnidadMedida` | `unidades_medida` | ⚠️ Hijo/Padre | ✅ No | Custom (`eliminado`) | ✅ | ✅ | — |
| 103 | `UrlShortener` | `url_shorter_db` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | — |
| 104 | `Usuario` | `usuarios` | 🔴 Falta | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | Único con cast `encrypted` (MFA); falta `BelongsToTenant` |
| 105 | `UsuarioRol` | `rol_usuario` | 🔴 Falta | ✅ No | Custom (`eliminado`) | ✅ | ❌ | 🟡 Duplicado huérfano de `RolUsuario` |
| 106 | `Venta` | `ventas` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | 🔴 `monto_total_venta` `decimal(10,2)` |
| 107 | `Webhook` | `webhooks` | ✅ | 🔴 Sí | Custom (`eliminado`) | ✅ | ✅ | 🟠 `eliminado` en `$fillable`; `secret` texto plano |
| 108 | `WebhookLog` | `webhook_logs` | ✅ | 🔴 Sí | — | — | ✅ | — |
| 109 | `ZonaGeografica` | `zonas_geograficas` | ✅ | 🔴 Sí | Custom (`eliminado`) | 🔴 Roto | ✅ | — |

---

### Apéndice C — Checklist Go/No-Go para Certificación Productiva en Costa Rica

> **Política de Liberación:** Ningún despliegue a producción con clientes o facturación real ante el Ministerio de Hacienda debe aprobarse mientras alguno de los siguientes controles permanezca sin marcar (`[ ]`):

- [ ] **Seguridad de Identidad:** `AppleAuthController` verifica RS256 JWKS + `iss`/`aud`/`exp` + MFA; `GoogleAuthController`/`AppleAuthController` validan `redirect_origin` y usan intercambio opaco (0 tokens en URL).
- [ ] **Aislamiento Multi-Tenant:** `BelongsToTenant` sobrescribe `empresa_id` en `creating`, bloquea cambios en `updating`, califica columnas y falla cerrado en HTTP; 0 FormRequests aceptan `empresa_id`; `MultiTenantIsolationTest` cubre 57/57 modelos.
- [ ] **Segregación RBAC:** `Administrador` de tenant NO puede mutar `roles`/`permisos` globales ni asignar `Super Administrador`; 0 rutas financieras/IA/portal sin RBAC; revocación de roles invalida caché inmediatamente.
- [ ] **Perímetro y SSRF:** Webhooks del portal y del core usan `SafeWebhookHttpClient` (`withoutRedirecting()` + `CURLOPT_RESOLVE` + IPv4/IPv6); `GeminiService`/`OpenAIService` no leen URLs/archivos locales arbitrarios; Caddy `:443` bloquea `/api/metrics*` y `/api/internal/*` y limpia `CF-Connecting-IP` no confiable.
- [ ] **Cero CVEs & Secretos:** `composer audit` = 0, `pnpm audit` = 0; `.dockerignore` excluye `.pem`/`.p12`/`.env*`; `deploy-*.yml` preserva `.env` y certificados; contraseñas de migraciones rotadas y removidas; `git ls-files vendor/` = 0.
- [ ] **Hacienda FE v4.4 Validado:** `ClaveNumericaGenerator` genera `506` + `dmy`; XML validado contra XSD oficial v4.4 vía `$doc->schemaValidate()`; firma XAdES-EPES pasa `validateReference() === true` y pruebas en sandbox de Hacienda; `FeOAuthToken` aislado por `empresa_id` y cifrado; `ConsultarEstadoComprobanteJob` parsea `ind-estado`/`respuesta-xml` con límite de intentos.
- [ ] **Integridad Financiera y Fiscal:** Todas las columnas monetarias ≥ `decimal(18,2)` y porcentajes ≥ `decimal(5,2)`; FKs fiscales en `ON DELETE RESTRICT`; `PagoService` sincroniza `monto_pendiente` bajo `lockForUpdate()`; `AsientoContable` `Mayorizado` inmutable; D-104 excluye Órdenes de Compra y convierte divisas; `DataRetentionPolicy` respeta piso legal de 5 años (CNPT Art. 109).
- [ ] **Colas, Caché y Runtime:** 10/10 jobs con `NotTenantAware`/`TenantAware`; `retry_after > max($timeout)` y `after_commit = true`; Redis separado (`cache` LRU vs `queue` `noeviction` con `requirepass`); `CACHE_STORE=redis` unificado; `HasCacheableQueries` seguro ante `auth.apikey`; `Dockerfile.frankenphp` no-root sin worker mode roto (o con `laravel/octane` completo); `ReportExportService` aislado por `empresa_id` + UUID.
- [ ] **Contratos y QA Honesto:** `OpenApiRouterParityTest` con `0` ops fantasma; `public/docs/api-docs.json` eliminado/sincronizado; `phpstan.neon` sin comodines Nivel 0–8; CI ejecutando PHPUnit real contra **MySQL 8.0** con 0 aserciones permisivas.

---

*Fin de la Auditoría Maestra Integral — `Senselab_Core_API` (`ba664d1b`, 2026-12-09). Generado mediante análisis forense estático, auditoría de caja blanca multi-dominio y verificación directa sobre el código fuente.*
