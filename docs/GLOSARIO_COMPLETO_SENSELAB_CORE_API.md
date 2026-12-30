# Glosario Completo — Senselab Core API

**Fecha de creación:** 1 de abril de 2026  
**Última actualización:** 15 de diciembre de 2026  
**Proyecto:** Senselab Core API `v6.0.0 GA` (Bloques 1–5 / Fases 44–57 completadas)  
**Desarrollado por:** Senselab

> Este glosario recopila y define **toda** la terminología vigente del sistema ERP **Senselab Core API**: conceptos de dominio, nombres exactos de clases, patrones de arquitectura, convenciones de base de datos, seguridad, observabilidad, abreviaturas técnicas y vocabulario regulatorio de Costa Rica (Hacienda v4.4, CCSS/SICERE, LISR, ARESEP, BCCR, RECOPE y CNPT). Todas las cifras están verificadas contra el código fuente de `v6.0.0 GA`.

---

## Índice

- [A — Términos generales y arquitectura](#a--términos-generales-y-arquitectura)
- [B — Base de datos, bcmath y blindaje](#b--base-de-datos-bcmath-y-blindaje)
- [C — Controladores, compliance y Costa Rica](#c--controladores-compliance-y-costa-rica)
- [D — Declaraciones, Docker, DTOs y despliegue](#d--declaraciones-docker-dtos-y-despliegue)
- [E — Eventos, excepciones y encriptación](#e--eventos-excepciones-y-encriptación)
- [F — Facturación electrónica y Hacienda](#f--facturación-electrónica-y-hacienda)
- [G — GDPR, Gemini y glosario de IA](#g--gdpr-gemini-y-glosario-de-ia)
- [H — Hacienda, HTTP y helpers](#h--hacienda-http-y-helpers)
- [I — Inventario, IA e infraestructura](#i--inventario-ia-e-infraestructura)
- [J — Jobs y JSON](#j--jobs-y-json)
- [K — Kubernetes y k6](#k--kubernetes-y-k6)
- [L — Laravel, logging, LISR y listeners](#l--laravel-logging-lisr-y-listeners)
- [M — Modelos, migraciones, MFA y multi-tenancy](#m--modelos-migraciones-mfa-y-multi-tenancy)
- [N — Nómina, notificaciones y naming](#n--nómina-notificaciones-y-naming)
- [O — Observers, OAuth y OpenAPI](#o--observers-oauth-y-openapi)
- [P — Policies, planilla CR, permisos y patrones](#p--policies-planilla-cr-permisos-y-patrones)
- [Q — Queue y quality assurance](#q--queue-y-quality-assurance)
- [R — RBAC, Redis Dual, rutas y rate limiting](#r--rbac-redis-dual-rutas-y-rate-limiting)
- [S — Servicios, seguridad, SICERE y Sanctum](#s--servicios-seguridad-sicere-y-sanctum)
- [T — Testing, traits y transporte](#t--testing-traits-y-transporte)
- [U — Usuarios, unidades y utilidades](#u--usuarios-unidades-y-utilidades)
- [V — Ventas, versionado y validaciones](#v--ventas-versionado-y-validaciones)
- [W — Webhooks y workers](#w--webhooks-y-workers)
- [X — XML, XAdES, XSD y XDebug](#x--xml-xades-xsd-y-xdebug)
- [Apéndice A: Acrónimos y abreviaturas](#apéndice-a-acrónimos-y-abreviaturas)
- [Apéndice B: Diagrama de relaciones entre módulos](#apéndice-b-diagrama-de-relaciones-entre-módulos)

---

## A — Términos generales y arquitectura

### Activo (`activo`)
Campo booleano presente en los modelos de negocio (`60` modelos con `HasActiveScope`). Indica si un registro está operativo (`true`) o inactivo (`false`). Es independiente de la eliminación lógica (`eliminado`).

### ADR-002 (API Versioning Canonical Strategy)
Decisión de arquitectura formalizada en `docs/architecture/ADR-002-api-versioning-canonical-strategy.md` (FASE 52). Establece `/api/*` como espacio de nombres canónico respaldado por contratos OpenAPI/TypeScript sin duplicar controladores en `/api/v2`, retirando `/api/auth/v5/*` y aplicando encabezados RFC 8594 (`Deprecation` / `Sunset`) mediante `SunsetMonitorMiddleware` en rutas de transición.

### AES-256
Algoritmo de cifrado simétrico (`AES-256-CBC` vía `APP_KEY`) aplicado a datos sensibles en reposo: casts nativos `'encrypted'` de Laravel en `Webhook.secret`, `CuentaBancaria.{numero_cuenta,iban}` (acompañados de blind-index `iban_hash` / `numero_cuenta_hash`), `FeCertificadoDigital.password_encrypted`, `FeOAuthToken` y `ConfiguracionApi`, además de utilidades en `EncryptionService`.

### AI (Senselab AI — Inteligencia Artificial con Google Gemini)
Módulo de IA del ERP impulsado por **Google Gemini** y protegido con privacidad y control de cuotas (FASE 53): incluye `GeminiService` (bloqueado en Free Tier en producción sin `GEMINI_ENTERPRISE_ZERO_RETENTION=true`), `OpenAIService` (fallback), `OCRService`, `ChatbotService`, `PredictionService`, `AnomalyDetectionService`, `ContentGeneratorService`, `CabysClassifierService`, `CreditScoringService`, `AiPiiRedactor` y `AiQuotaGuardService`, expuestos en 7 controladores bajo `/api/ai/*` con 15 `FormRequest` dedicados y validación de consentimiento por inquilino (`empresas.ai_data_processing_consent`). *(Nota: **Eón** es únicamente un proyecto IoT independiente de Senselab que actualmente no cumple ninguna función en Core API ni en el ERP.)*

### AiPiiRedactor
Servicio de privacidad (`app/Services/AI/AiPiiRedactor.php`) que redacta datos personales sensibles de Costa Rica (correos, cédulas físicas/jurídicas, IBAN `CR`, tarjetas y teléfonos) antes de enviar prompts a modelos LLM, sanitiza historiales de conversación y aplica delimitadores anti-prompt-injection.

### AiQuotaGuardService
Guardia transaccional (`app/Services/AI/AiQuotaGuardService.php`) que exige consentimiento explícito de procesamiento IA por tenant, valida cumplimiento Zero-Retention en producción, controla cuota mensual de tokens/consultas con `Cache::lock` y protege con circuit breaker ante fallos de proveedores externos.

### AIServiceInterface
Contrato (interfaz PHP) que define la interfaz común de los proveedores LLM (`GeminiService` y `OpenAIService`) para intercambiar motores sin acoplar la lógica de negocio.

### Almacén (`Almacen`)
Modelo Eloquent (`BelongsToTenant`) que representa una bodega o almacén físico dentro de una sucursal. Campos clave: `nombre`, `codigo`, `descripcion`, `ubicacion`, `responsable_id`, `es_principal`, `activo`. Relaciones: `belongsTo(Empresa, Sucursal)`, `hasMany(EntradaInventario, SalidaInventario, InventarioProducto)`.

### AnomalyDetectionService
Servicio de IA que detecta anomalías en ventas, contabilidad y flujo de caja con consultas SQL portables multi-DB sobre el esquema real del ERP.

### ApiKey (`api_keys`)
Modelo (`BelongsToTenant`) para autenticación máquina-a-máquina (B2B) vía cabecera `X-API-Key`. Las llaves usan prefijos `sl_live_` / `sl_sandbox_` con entropía CSPRNG de 256 bits (`TenantApiKeyService`) y se almacenan exclusivamente como hash SHA-256 (`token_hash`).

### ApiResponse (Trait)
Trait (`app/Traits/ApiResponse.php`) que estandariza el envelope JSON de la API: `{success: bool, data?: mixed, message?: string, meta?: object, errors?: object, trace_id?: string}`. Métodos: `successResponse()`, `createdResponse()`, `paginatedResponse()`, `errorResponse()`, `deletedResponse()`.

### AppleOAuthService
Servicio de autenticación (`app/Services/Auth/AppleOAuthService.php`) que verifica criptográficamente tokens `id_token` de Apple Sign-In con RS256 contra el JWKS oficial (`https://appleid.apple.com/auth/keys`, cacheado 1 h con rotación `kid`), validando `iss`, `aud`, `exp` y `email_verified === true` y rechazando `alg: none`/HS256.

### AppServiceProvider
Proveedor principal de Laravel. Configura limitadores de tasa post-auth (`RateLimiter::for()`), registra listeners de eventos y validaciones de runtime (ej. exigencia de `bcmath` en producción). Las policies y observers se registran en `AuthServiceProvider` y `ObserverServiceProvider`.

### AresepTransportService
Conector (`app/Services/AresepTransportService.php`) para datos abiertos de ARESEP Costa Rica (`PliegoTarifario.svc` y `Autobus.svc`). Incluye `parseFloat()` seguro para decimales costarricenses (`"450,00"` → `'450.00'`, `"₡1.250,50"` → `'1250.50'`), auditoría tarifaria con coincidencia exacta por `codigo_ruta`/`descripcion_ruta` (sin fuzzy fallback) y protección vía `ExternalApiCircuitBreaker`.

### Artisan
CLI de Laravel (en este workspace ejecutado siempre dentro de Docker vía `docker compose exec -T php php artisan ...`). Define **10 comandos propios** en `app/Console/Commands/`: `AdminResetPasswordCommand`, `CacheWarmupCommand`, `CleanCacheCommand`, `FixModelTimestamps`, `InstallSecurityFeatures`, `PermissionCacheCommand`, `ReleaseExpiredSeatHoldsCommand` (`transport:release-expired-holds`), `SyncExchangeRateCommand` (`cr:sync-exchange-rate`), `TenantMigrateAllCommand` (`tenant:migrate-all`) y `ValidateDatabaseIntegrity`.

### AsientoBloqueoTemporal
Modelo (`BelongsToTenant`) del módulo de transporte que gestiona retenciones temporales de asientos (holding time de 10 minutos, tope de 6 asientos simultáneos por sesión/IP, liberación con `token_bloqueo` criptográfico). Respetado por `TiqueteDetalleService` (`409 Conflict` ante hold ajeno) y depurado cada 5 minutos por `transport:release-expired-holds`.

### AsientoContable
Modelo Eloquent (`BelongsToTenant`) para asientos contables de partida doble inmutable. Usa secuencias bloqueadas por empresa y año (`SecuenciaContable`), exige al menos 2 líneas sobre cuentas hoja (`permite_movimientos`), balance exacto `total_debe === total_haber` en `bcmath`, bloquea edición/eliminación (`409 Conflict`) cuando está `Mayorizado` o dentro de un período cerrado (`contabilidad.periodo_cerrado_hasta`) y soporta contra-asiento formal vía `POST /api/asientos-contables/{id}/reversar`.

### AuditLog
Modelo (`BelongsToTenant` desde FASE 54) que almacena la bitácora inmutable de auditoría (`empresa_id`, usuario, IP, user agent, valores antes/después enmascarados y `trace_id` UUID). Protegido por retención legal mínima de 5 años (`1,826` días CNPT).

### AuditoriaActividad
Modelo (`BelongsToTenant`) para seguimiento de actividades de negocio, estadísticas agrupadas compatibles con MySQL 8 `ONLY_FULL_GROUP_BY` y exportación CSV con neutralización anti-CSV injection.

### AuthController
Controlador de autenticación (`app/Http/Controllers/API/AuthController.php`). Gestiona `POST /api/login`, `POST /api/login/mfa`, `POST /api/logout` (protegido contra `TransientToken`), `GET /api/me` y `GET /api/user/permissions`.

### AuthServiceProvider
Proveedor que registra explícitamente las **82 Policies RBAC** (`81` políticas de dominio + `BasePolicy`) mediante `Gate::policy()`.

---

## B — Base de datos, bcmath y blindaje

### BasePolicy
Clase abstracta (`app/Policies/BasePolicy.php`) heredada por las 81 policies concretas. Implementa `ownsResource()`, `hasPermission()` y soporte diferenciado de `Super Administrador` frente a roles de inquilino.

### BaseService
Clase abstracta (`app/Services/BaseService.php`) base para servicios CRUD. Provee transacciones, hooks tipados (`beforeCreate`, `afterCreate`, `beforeUpdate`), ordenamiento seguro mediante whitelist `$sortableFields` (anti-SQLi en `applyOrdering()`), y soporte tanto para `HasCustomSoftDeletes` (`eliminado`) como para `SoftDeletes` estándar en `eliminar()`.

### bcmath
Extensión PHP de aritmética decimal de precisión arbitraria (obligatoria en producción y disponible en `senselab_php`). Utilizada en todo cálculo monetario, tributario, de inventario (costo promedio a 4 decimales), Hacienda v4.4 (escala 5) y planilla CR (`CostaRicaPayrollCalculatorService`) para eliminar errores de punto flotante binario.

### BccrIndicadoresService
Cliente (`app/Services/BccrIndicadoresService.php`) para el Web Service del Banco Central de Costa Rica (`wsindicadoreseconomicos.asmx`). Envía credenciales (`Token`, `CorreoElectronico`) exclusivamente mediante `POST application/x-www-form-urlencoded` (nunca en query string/logs), valida códigos numéricos (`/^\d{1,10}$/`) y rango máximo de 365 días, aplica `ExternalApiCircuitBreaker` + `connectTimeout(3)` y sincroniza series USD→CRC vía `TipoCambioHistorial::upsert()` atómico.

### BelongsToTenant (Trait)
Trait crítico de aislamiento multi-inquilino (`app/Traits/BelongsToTenant.php`, Regla 1 de `AGENTS.md`), activo en **63 modelos Eloquent** (certificados 63/63 en `MultiTenantIsolationTest`). Características:
- Calificación de columna (`qualifyColumn('empresa_id')`) segura en `JOIN`s.
- Modo **fail-closed (`1 = 0`)** en peticiones HTTP sin inquilino resuelto.
- Sobrescritura forzada de `empresa_id` en `creating` y bloqueo de mutación cross-tenant en `updating`.
- Helpers explícitos `createForTenant(int $empresaId, array $attributes)` y `createWithTenant()`.
- `empresa_id` excluido de `$fillable` en todos los modelos tenant.

### Blind Index
Columna hash HMAC-SHA256 determinística (`iban_hash`, `numero_cuenta_hash` en `cuentas_bancarias`) que permite búsquedas exactas y unicidad sobre campos cifrados en reposo (`'encrypted'`) sin exponer el valor en texto plano.

### BusAsiento / BusPlantillaAsiento / BusUnidad
Modelos (`BelongsToTenant`) del módulo de transporte que representan la flota (`BusUnidad`), sus plantillas de distribución de pisos/filas/columnas (`BusPlantillaAsiento`) y las celdas físicas de asientos (`BusAsiento`) utilizadas para validar existencia física y disponibilidad real en ventas y cambios de viaje.

### Boolean Columns
Columnas booleanas normalizadas (`activo`, `eliminado`, `es_principal`, `controla_inventario`, `ai_data_processing_consent`) compatibles con MySQL 8, PostgreSQL 16 y SQLite.

---

## C — Controladores, compliance y Costa Rica

### CABYS
*Catálogo de Bienes y Servicios* de la DGT Costa Rica (13 dígitos). Integrado con la tabla local `cabys`, hidratación en vivo desde Hacienda `/fe/cabys` (`CabysCatalogoService`) y clasificación asistida por IA (`CabysClassifierService`).

### Cache Tags & TenantCacheVersion
Estrategia de caché en Redis DB 1 (`redis-cache`, política `allkeys-lru`). Para evitar llamadas destructivas a `Cache::flush()`, el proyecto utiliza `TenantCacheVersion` (versionado atómico por tenant) junto con `HasCacheableQueries`, garantizando aislamiento por `empresa_id`, rol y sucursal, y omitiendo caché cuando no existe tenant válido (erradicando `tenant_0:*`).

### Caja
Modelo (`BelongsToTenant`) que representa un punto de cobro o caja registradora por sucursal.

### CajaChica
Modelo (`BelongsToTenant`) para fondos de caja chica con apertura, liquidación, reapertura y relación `hasMany(MovimientoCajaChica)`.

### Cantón
Subdivisión administrativa de Costa Rica dentro de cada provincia. Usado en direcciones fiscales DGT (`provincia`, `canton`, `distrito`, `barrio`).

### Cargo
Modelo de puestos laborales asociado a empleados y nómina.

### CategoriaProducto
Modelo (`BelongsToTenant`) para clasificar el catálogo de productos y servicios.

### CCSS (Caja Costarricense de Seguro Social)
Institución de seguridad social de Costa Rica. El módulo de planilla calcula cuotas obreras (`10.67%`: SEM `5.50%`, IVM `4.17%`, Banco Popular `1.00%`) y patronales (`26.67%`: SEM, IVM, BP, FODESAF, IMAS, INA, LPT) desde `parametros_planilla`, genera `PlanillaCcss` y exporta el archivo plano **SICERE**.

### CI/CD
Pipeline automatizado en **9 workflows** (`.github/workflows/`): matriz real PHPUnit en **SQLite, MySQL 8.0 y PostgreSQL 16** con `--fail-on-deprecation`, PHPStan Nivel 8 honesto + `scripts/check-phpstan-baseline.php`, formateo único con **Laravel Pint** (`pint --test`), mutation testing (**Infection** `--min-msi=60`), SonarQube, cobertura Codecov y auditoría de dependencias.

### ClaveNumericaGenerator
Servicio (`app/Services/Hacienda/ClaveNumericaGenerator.php`) que genera y valida la clave numérica oficial de **50 dígitos** según `MH-DGT-RES-0027-2024`: país `506` (3) + fecha `dmy` (6) + cédula emisor (12) + consecutivo (20) + situación `1|2|3` (1) + código de seguridad CSPRNG (8).

### Cliente
Modelo Eloquent (`BelongsToTenant`) de clientes. Soporta enriquecimiento fiscal en vivo desde Hacienda `/fe/ae` (`POST /api/clientes/{cliente}/enriquecer-hacienda`), límites de crédito y relación con `Venta` y `CuentaPorCobrar`.

### CNPT (Código de Normas y Procedimientos Tributarios)
Normativa tributaria de Costa Rica que exige conservar registros contables, fiscales y de auditoría durante un mínimo de **5 años (`1,826` días)**. Aplicado automáticamente por `StatutoryRetentionRegistry`, impidiendo `hard_delete` prematuro en `DataRetentionPolicy` y en solicitudes GDPR (Art. 17(3)(b)).

### ComprobanteElectronicoFe
Fuente única de verdad (`BelongsToTenant`) de Facturación Electrónica v4.4 (`comprobantes_electronicos_fe`). Soporta tipos oficiales DGT: `01` (Factura Electrónica), `02` (Nota de Débito), `03` (Nota de Crédito), `04` (Tiquete Electrónico), `08` (Factura Electrónica de Compra — FEC), `09` (Factura Electrónica de Exportación — FEE) y `10` (Recibo Electrónico de Pago — REP). Vinculado a `Venta` con FK `RESTRICT` y tablas normalizadas v4.4 (`fe_lineas_detalle`, `fe_linea_impuestos`, `fe_linea_descuentos`, `fe_informacion_referencia`, `fe_medios_pago`, `fe_otros_cargos`, `fe_codigo_comercial`, `fe_detalle_surtido`).

### ComprobanteRecibidoElectronico
Modelo (`BelongsToTenant`) para comprobantes recibidos de proveedores y aceptación/rechazo ante Hacienda (`MensajeHacienda`), base del crédito fiscal IVA en la declaración D-104 (Ley 9635 Art. 16).

### ConciliacionBancaria
Modelo (`BelongsToTenant`) y servicio (`ConciliacionBancariaService`) para conciliación bancaria SINPE/ACH contra extractos CSV de BNCR, BCR y BAC. Separa las líneas del extracto en `ExtractoBancarioLinea` (eliminando auto-conciliación), normaliza formatos de fecha/coma decimal CR, usa `bcmath` + `lockForUpdate()` y soporta conciliación automática 1:1 y manual aislada por tenant.

### Condición de Venta
Código DGT de modalidad comercial: `01` (Contado), `02` (Crédito), `03` (Consignación), `04` (Apartado), `05` (Arrendamiento con opción de compra), `06` (Arrendamiento financiero), `07` (Cobro a favor de un tercero), `08` (Servicios prestados al Estado a crédito), `09` (Pago de servicios prestado al Estado), `10` (Venta a crédito en IVA hasta 90 días), `11` (Pago de venta a crédito en IVA hasta 90 días), `99` (Otros).

### config/
Directorio de configuración de Laravel. Archivos clave: `app.php`, `costa_rica_apis.php` (Hacienda/RECOPE/ARESEP/BCCR), `cors.php`, `database.php` (InnoDB + read/write condicional), `encryption.php`, `filesystems.php` (incl. disco `private`), `gemini.php`, `hacienda.php`, `l5-swagger.php` (`auth:sanctum` en producción), `logging.php` (`stderr_json`), `multitenancy.php`, `openai.php`, `queue.php` (`retry_after = 660`, `after_commit = true`), `rate-limiting.php`, `sanctum.php`, `sentry.php`, `tracing.php`, `trustedproxy.php`.

### Consecutivo (`ConsecutivoFe`) & ConsecutivoFeService
Modelo (`BelongsToTenant`) y servicio que administran el consecutivo oficial DGT de 20 dígitos (`BBB` sucursal + `TTTTT` terminal + `TT` tipo + `CCCCCCCCCC` secuencia hasta `9999999999`). Usa `DB::transaction()` + `lockForUpdate()`, auto-marca `'Agotado'` al alcanzar el tope y prohíbe retroceder secuencias ya emitidas.

### Controlador (Controller)
Capa HTTP delgada (**Regla 2 de `AGENTS.md`**, verificada al 100% por `AntigravityRulesComplianceTest`): **0** `DB::transaction()`, **0** `Validator::make()` y **0** lógica de negocio inline. Total verificado: **111 archivos** (`94` en `app/Http/Controllers/API/`, más subdirectorios `Api/`, `Testing/` y controladores raíz).

### CORS (Cross-Origin Resource Sharing)
Configurado en `config/cors.php`. En producción exige orígenes explícitos sin `localhost` y sirve además como allowlist de `redirect_origin` en flujos OAuth (`OAuthProvisioningService`).

### CostaRicaPayrollCalculatorService
Motor regulatorio (`app/Services/Payroll/CostaRicaPayrollCalculatorService.php`, FASE 56) 100% en `bcmath` y conducido por `parametros_planilla`. Calcula cargas obreras y patronales CCSS, INS Riesgos del Trabajo, Impuesto Único sobre el Salario por tramos progresivos (Art. 33 LISR) y créditos familiares (Art. 34), horas extra simples (`1.5x` Art. 139 CT) y dobles (`2.0x` Art. 148 CT), aguinaldo (`1/12` Ley 2412 exento de cargas/renta), vacaciones (Art. 153 CT) y liquidación laboral (Preaviso Art. 28 + Cesantía Art. 29 tope 8 años).

### CostaRicaPublicApiService
Servicio centralizado (`app/Services/CostaRicaPublicApiService.php`) para APIs públicas de Ministerio de Hacienda (`/fe/ae`, `/fe/ex`, `/indicadores/tc`, `/fe/cabys`, `/fe/agropecuario`, `/fe/pesca`) y RECOPE (`/ventas/precio/consumidor`, `/ventas/precio/plantel`). Preserva caché previa ante caídas 5xx (nunca ejecuta `Cache::forget()` antes del fetch), aplica política **fail-closed** en exoneraciones (`vigente = false` sin `fechaVencimiento`), sincroniza tipo de cambio vía `TipoCambioHistorial::upsert()` y usa `ExternalApiCircuitBreaker`.

### CrIdentificacion (Rule)
Regla de validación (`app/Rules/CrIdentificacion.php`) para identificaciones de Costa Rica: Cédula física (9 dígitos), Cédula jurídica (10 dígitos, inicia con `3`), DIMEX (11–12 dígitos) y NITE (10 dígitos).

### CreditScoringService
Servicio de IA que evalúa el riesgo crediticio de clientes (escala 0–100) usando historial real de cuentas por cobrar y pagos en BD.

### CrTelefono (Rule)
Regla de validación para teléfonos de Costa Rica (`/^[2-8]\d{7}$/` con soporte de prefijo `+506`).

### CuentaBancaria
Modelo (`BelongsToTenant`) de cuentas bancarias empresariales. Cifra `numero_cuenta` e `iban` en reposo (`'encrypted'`) con blind-index (`numero_cuenta_hash`, `iban_hash`) y actualiza saldos atómicamente bajo `lockForUpdate()` en `MovimientoBancarioService`.

### CuentaContable
Modelo (`BelongsToTenant`) del catálogo contable jerárquico (`codigo`, `nombre`, `tipo_cuenta_id`, `cuenta_padre_id`, `permite_movimientos`, `saldo_actual`). Solo las cuentas hoja (`permite_movimientos = true`) admiten líneas de asiento.

### CuentaPorCobrar / CuentaPorPagar
Modelos (`BelongsToTenant`) de cuentas por cobrar (AR) y por pagar (AP), con precisión monetaria `DECIMAL(18,2)` (soporta > ₡250M), control anti-sobrepago `bcmath` + `lockForUpdate()` en `PagoCuentaCobrarService` / `PagoCuentaPagarService` y reversión de estado idempotente.

---

## D — Declaraciones, Docker, DTOs y despliegue

### D-104 / D-151 (`DeclaracionTributaria` & `TaxReportingService`)
Declaraciones fiscales de Costa Rica generadas en `bcmath`:
- **D-104 (IVA mensual):** débito desde `ComprobanteElectronicoFe` aceptados (sin truncar notas de crédito a `0.00`), crédito exclusivamente desde `ComprobanteRecibidoElectronico` aceptados y FEC `'08'` (excluyendo `OrdenCompra`, Ley 9635 Art. 16), conversión USD→CRC, arrastre de `saldo_a_favor` y bloqueo `409` en períodos presentados/aceptados.
- **D-151 (Declaración anual clientes/proveedores):** excluye operaciones ya cubiertas por FE (DGT-R-071-2019), aplica umbral de ₡50,000 en servicios `SP`/`A`/`M`/`I` y neutraliza CSV injection.

### DataRetentionPolicy
Modelo (`BelongsToTenant`) de gobierno de datos con allowlist estricta anti-SQLi de tablas/columnas/operadores, piso legal obligatorio de 5 años CNPT (`StatutoryRetentionRegistry`), anonimización CSPRNG y archivado cifrado.

### DeduccionLegal
Modelo para deducciones legales de planilla. Columna `porcentaje_base` ampliada a `decimal(6,3)` en FASE 56 (`10.670%`, `26.670%`, hasta `100.000%`) y método `calcularMonto()` en `bcmath`.

### Departamento
Modelo catálogo global para departamentos organizacionales.

### DetalleAsiento / DetalleEntradaInventario / DetalleOrdenCompra / DetalleSalidaInventario / DetalleVenta
Modelos de líneas de detalle de cada transacción ERP, todos respaldados por precisión `DECIMAL(18,2)` / `DECIMAL(18,4)` e integridad referencial `ON DELETE RESTRICT` en tablas fiscales/contables.

### DGT (Dirección General de Tributación)
Autoridad tributaria de Costa Rica que emite el estándar **Facturación Electrónica v4.4** (`MH-DGT-RES-0027-2024`). Los **9 esquemas XSD oficiales** + `xmldsig-core-schema.xsd` residen localmente en el repositorio para validación offline obligatoria antes de firmar.

### Distrito
Subdivisión administrativa de tercer nivel en Costa Rica (Provincia → Cantón → Distrito).

### Docker
Entorno de ejecución oficial y obligatorio del proyecto (`docker-compose.yml`):
- **`senselab_nginx`** — Proxy HTTP/FastCGI (puerto `8000`)
- **`senselab_php`** — PHP `8.4.28` FPM Alpine con `bcmath`, `redis`, `gmp`, `pdo_mysql`, `pdo_pgsql`, `pdo_sqlite`, `gd`, `intl`, `zip`
- **`senselab_mysql`** — MySQL `8.0` InnoDB (`innodb_flush_log_at_trx_commit = 1`, `sync_binlog = 1`)
- **`senselab_redis`** — Redis 7 cache (`allkeys-lru`, volátil)
- **`senselab_redis_queue`** — Redis 7 colas (`noeviction` + AOF, persistente)
- Perfiles opcionales: `queue`, `scheduler`, `phpmyadmin` (`tools`), `mailhog` (`development`)

### Dockerfile & Dockerfile.frankenphp
Imágenes multi-stage de producción endurecidas (`FASE 46`, `.dockerignore` estricto). `Dockerfile.frankenphp` prepara el despliegue de alto rendimiento para `v6.0.0` (FASE 57).

### DomainException
Jerarquía de **12 excepciones tipadas** en `app/Exceptions/` renderizadas uniformemente en JSON desde `bootstrap/app.php` (sin filtrar stack traces ni `$e->getMessage()` internos en producción): `DomainException`, `BusinessException`, `AIServiceException`, `CompraException`, `ContabilidadException`, `FailedBookingAuditException`, `HaciendaException`, `InventarioException`, `MultiTenancyException`, `SeatHoldConflictException`, `TripChangeNotAllowedException` y `VentaException`.

### DTO (Data Transfer Object)
Objetos inmutables de transferencia de datos ubicados en `app/DTOs/`. Tras la depuración de 59 DTOs código muerto en FASE 53, el proyecto mantiene **17 DTOs activos** cableados a casos de uso reales (principalmente módulo IA y respuestas estandarizadas).

---

## E — Eventos, excepciones y encriptación

### Eliminado (`eliminado`)
Bandera booleana de soft delete custom implementada por `HasCustomSoftDeletes` (`76` modelos). Combinada con índices únicos parciales (SQLite/PostgreSQL) y columnas generadas `VIRTUAL` (MySQL 8) en tablas críticas para permitir reutilizar claves tras borrado lógico.

### Eloquent
ORM de Laravel. El proyecto cuenta con **110 modelos Eloquent** en `app/Models/` (`63` con `BelongsToTenant`, `76` `HasCustomSoftDeletes`, `63` `HasAuditFields`, `60` `HasActiveScope`, `3` `SoftDeletes` estándar).

### Empleado
Modelo (`BelongsToTenant`) del módulo RRHH/Nómina (`nombre`, `primer_apellido`, `segundo_apellido`, `tipo_documento`, `numero_documento`, `fecha_ingreso`, `salario`, `cargo_id`, `departamento_id`).

### Empresa
Modelo raíz de multi-tenancy que extiende `Spatie\Multitenancy\Models\Tenant`. Incluye configuración fiscal DGT (`num_identificacion_dgt`, `actividad_economica_principal`, `proveedor_sistemas`, `regimen_tributario_id`), `ai_data_processing_consent` y `activo`.

### EncryptionService & Casts `'encrypted'`
Estrategia de cifrado en reposo (FASE 53): se retiraron los traits muertos `EncryptsAttributes` y `HasEncryptedAttributes` (verificado por `AntigravityRulesComplianceTest`) y se adoptaron los **casts nativos `'encrypted'`** de Laravel junto con blind indexes HMAC y `EncryptionService` (corregido en precedencia y `chunkById`).

### EnforceTenantPlanLimits
Middleware que aplica límites de suscripción SaaS (usuarios, facturas/mes, consultas IA/mes) derivando el tenant exclusivamente de `$user->empresa_id`, exigiendo `status === 'active'` y protegiendo incrementos con `Cache::lock`.

### EntradaInventario
Modelo (`BelongsToTenant`) de ingresos de bodega. Procesado atómicamente en `EntradaInventarioService` con `lockForUpdate()` ordenado por `producto_id ASC`, `409 Conflict` ante reprocesamiento y actualización de costo promedio ponderado en `bcmath` (escala 4).

### Envelope (respuesta JSON)
Formato estándar devuelto por `ApiResponse` y el manejador central de excepciones en `bootstrap/app.php`.

### `ESTADOS_ASIENTO_LIBERADO`
Constante canónica en `TiqueteDetalle` (`['Cancelado', 'Cambiado', 'Reembolsado']`, FASE 56) utilizada uniformemente por todos los servicios de transporte y mapas de asientos para liberar plazas para reventa sin colisiones.

### ETagMiddleware
Middleware condicional HTTP (`304 Not Modified`) ejecutado después de `SecurityHeaders` y emitiendo `Vary` correcto para no eliminar cabeceras OWASP.

### Etiqueta (`EntidadEtiqueta`)
Sistema polimórfico de etiquetado (`BelongsToTenant`) sobre entidades del ERP.

### Evento (Event)
**6 eventos de dominio** en `app/Events/`: `ClienteCreadoEvent`, `FacturaEmitidaEvent`, `InventarioBajoEvent`, `PagoRecibidoEvent`, `VentaCreadaEvent` y `WebhookEvent` (despachados con `DB::afterCommit()`).

### ExecuteApprovedGdprRequestsJob
Job programado diariamente (`onOneServer()`, `NotTenantAware`) que ejecuta solicitudes GDPR aprobadas separando el borrado/anonimización de PII no estatutaria de los registros protegidos por retención legal CNPT de 5 años (GDPR Art. 17(3)(b)).

### ExternalApiCircuitBreaker
Circuit Breaker compartido respaldado por Redis/Cache (`app/Services/Http/ExternalApiCircuitBreaker.php`, FASE 56). Tras 5 fallos consecutivos abre el circuito durante 60 s (`503` con `circuit_open: true`), evitando tormentas de reintentos y saturación de workers PHP ante caídas de BCCR, ARESEP, Hacienda o RECOPE.

### ExtractoBancarioLinea
Modelo (`BelongsToTenant`) que almacena de forma aislada las líneas importadas de extractos bancarios CSV (con clave de deduplicación `line_seq`), eliminando la auto-conciliación contra `movimientos_bancarios`.

---

## F — Facturación electrónica y Hacienda

### Factura Electrónica
Comprobante tributario electrónico tipo `01` conforme a DGT v4.4, validado contra XSD local, firmado con XAdES-EPES y enviado asincrónicamente a Hacienda.

### FacturaEmitidaEvent
Evento de dominio despachado tras commit al emitir un comprobante electrónico.

### FeCertificadoDigital
Modelo (`BelongsToTenant`) para llaves criptográficas `.p12` de cada empresa. Almacena `password_encrypted` con cast nativo `'encrypted'` y metadatos de vigencia.

### FeInformacionReferencia
Modelo v4.4 (`fe_informacion_referencia`) para documentos referenciados (obligatorio en Notas de Crédito `'03'`, Notas de Débito `'02'`, REP `'10'` y FEC `'08'`), utilizado también al emitir Notas de Crédito reales en cambios de viaje de transporte.

### FeLineaDetalle
Modelo de líneas de comprobante electrónico con código CAByS, impuestos normalizados (`FeLineaImpuesto`), descuentos múltiples (`FeLineaDescuento`), códigos comerciales (`FeCodigoComercial`) y detalle surtido (`FeDetalleSurtido`).

### FeOAuthToken
Modelo (`BelongsToTenant`) que almacena tokens OAuth 2.0 del IDP de Hacienda cifrados (`'encrypted'`), con ventana de renovación preventiva (`<= 45s`) y `Cache::lock` anti-stampede en `OAuthTokenManager`.

### FirmaDigitalService
Servicio (`app/Services/Hacienda/Xml/FirmaDigitalService.php`) que gestiona la conversión de certificados `.p12` legacy RC2-40 en OpenSSL 3 mediante `proc_open` con PIN pasado por descriptor `pass:fd` (nunca expuesto en línea de comandos ni `shell_exec`), firma XAdES-EPES y verificación estricta `$resultado === 1` con `LIBXML_NONET` y `validateReference()` sobre `robrichards/xmlseclibs 4.0.2`.

### FormaPago
Catálogo DGT de medios de pago (`01` Efectivo, `02` Tarjeta, `03` Cheque, `04` Transferencia, `05` Recaudado por terceros, `06` SINPE Móvil, `99` Otros).

### FormRequest
Capa obligatoria de validación declarativa de entrada (**246 clases** en `app/Http/Requests/`). Ningún controlador invoca `$request->validate()` ni `Validator::make()`. Excluyen `empresa_id` de reglas modificables y aplican `Rule::exists()->where('empresa_id', ...)` en llaves foráneas de negocio.

---

## G — GDPR, Gemini y glosario de IA

### GDPR (y gobernanza CNPT Costa Rica)
Implementación completa (FASE 54) con `DataRetentionPolicy`, `GdprDeletionRequest`, `StatutoryRetentionRegistry`, `ExecuteApprovedGdprRequestsJob` y `ComplianceDashboardService`, conciliando el derecho al olvido (GDPR Art. 17) con la retención fiscal obligatoria de 5 años en Costa Rica (CNPT Art. 109 / GDPR Art. 17(3)(b)).

### GeminiService
Proveedor principal de Inteligencia Artificial en Senselab Core API (Google Gemini). En producción exige `GEMINI_ENTERPRISE_ZERO_RETENTION=true` (bloqueando automáticamente el tier gratuito para impedir entrenamiento con datos de clientes), aplica `AiPiiRedactor` y contabiliza consumo en `AiQuotaGuardService`. *(Nota: **Eón** no es la IA de la API, sino un proyecto IoT independiente de Senselab sin función actual en la API ni en el ERP.)*

### GdprDeletionRequest
Modelo (`BelongsToTenant`) que audita y controla el ciclo de vida de solicitudes de supresión/anonimización de datos personales.

---

## H — Hacienda, HTTP y helpers

### Hacienda
Ministerio de Hacienda de Costa Rica. El ERP se integra tanto con la API de recepción FE v4.4 (ATV Sandbox y Producción, OAuth 2.0) como con las APIs públicas de consulta (`/fe/ae`, `/fe/ex`, `/indicadores/tc`, `/fe/cabys`, `/fe/agropecuario`, `/fe/pesca`).

### HaciendaApiClient
Cliente HTTP para recepción y consulta de comprobantes electrónicos en Hacienda con OAuth 2.0, rate limiting atómico y reintentos con backoff.

### HaciendaComprobante & HaciendaWorkflowService
`HaciendaWorkflowService` orquesta el flujo unificado de FE v4.4 sobre `ComprobanteElectronicoFe` (reemplazando al antiguo `HaciendaIntegrationService`, ya eliminado del repositorio).

### HasActiveScope (Trait)
Trait (`60` modelos) que provee `scopeActivo()`, `scopeInactivo()`, `scopeConInactivos()` y `getActiveColumn()` (compatible también con tablas que usan `'activa'`).

### HasAuditFields (Trait)
Trait (`63` modelos) que registra `created_by`, `updated_by`, `deleted_by` y enmascara 13 campos sensibles sin doble `json_encode()`.

### HasAuditableEvents (Trait)
Trait para auditoría declarativa de eventos de modelo.

### HasCacheableQueries (Trait)
Trait para controladores con caché tenant-aware vía `TenantCacheVersion`, discriminado por `empresa_id`, rol, sucursal y parámetros whitelist ordenados con `ksort()`; se desactiva automáticamente si no existe tenant activo (`null`/`0`).

### HasCustomSoftDeletes (Trait)
Trait (`76` modelos) + `CustomSoftDeletingScope` que implementa eliminación lógica por bandera `eliminado = true` soportando `$model->delete()`, bulk `where()->delete()`, `restore()`, `withTrashed()` y `onlyTrashed()`.

### HasEmpresaContext (Trait)
Trait auxiliar para controladores/servicios (`getEmpresaId()`, `scopeEmpresa()`, `assertEmpresa()`, `resolveEmpresaOrFail()`).

### HasPermissionCache (Trait)
Cachea permisos efectivos por usuario/rol en Redis con invalidación inmediata al modificar roles o permisos (`clearPermissionCache()`).

### HasSafeErrorHandling (Trait)
Manejo seguro de errores con trazabilidad `trace_id` y supresión de detalles internos en producción.

### HeaderSubdomainTenantFinder
Finder personalizado (`app/Multitenancy/TenantFinder/HeaderSubdomainTenantFinder.php`) que resuelve únicamente empresas activas (`activo = true`, cacheado 60 s) vía subdominio o cabeceras permitidas, sin permitir suplantación cross-tenant en usuarios autenticados.

### Health Check (`/api/health*`)
Endpoints de salud y sondas Kubernetes: `/api/health`, `/api/health/live`, `/api/health/ready` (públicos) y `/api/health/details` (autenticado con `auth('sanctum')`, `SELECT 1` real, `503` si Redis requerido falla, sin exponer hosts internos).

### HorarioRuta
Modelo (`BelongsToTenant`) de salidas programadas de autobuses (`fecha_salida`, `hora_salida`, `asientos_disponibles`, `estado`). Gestionado bajo `lockForUpdate()` determinístico en ventas, cancelaciones y cambios de viaje.

---

## I — Inventario, IA e infraestructura

### Infection PHP
Motor de mutation testing configurado en `infection.json5` y `.github/workflows/mutation-testing.yml`. Cubre `Services` (incl. `Services/AI`), `Policies`, `Multitenancy` y `Jobs` con umbral mínimo obligatorio `--min-msi=60`.

### Ingress (Kubernetes)
Recurso de entrada HTTP/HTTPS definido en `kubernetes/base/ingress.yaml` (endurecimiento final K8s programado en FASE 57).

### InventarioBajoEvent
Evento disparado post-commit (`DB::afterCommit()`) cuando el stock actualizado cae por debajo de `stock_minimo`.

### InventarioProducto
Tabla de existencias por producto y almacén con `costo_promedio` y `precio_compra` en `DECIMAL(18,4)` y actualización atómica bajo lock ordenado por `producto_id ASC`.

### InventarioException & InventarioService
Excepción de dominio y servicio de gestión de inventario, Kardex (iniciando desde `0.0000`) y costo promedio ponderado en `bcmath`.

---

## J — Jobs y JSON

### Jobs (Queued — 12 clases)
Todos los jobs implementan `NotTenantAware` (compatibilidad segura con `spatie/laravel-multitenancy` sin estado residual) gestionando `makeCurrent()`/`forgetCurrent()` explícitamente en `try/finally`, con `retry_after = 660` (`> max($timeout) = 600`) y `after_commit = true` en `config/queue.php`:
- **Generales / Reporting / Compliance:** `CleanCacheJob`, `DeliverWebhookJob`, `DispatchScheduledReportsJob` (fan-out), `SendSingleScheduledReportJob`, `ExecuteApprovedGdprRequestsJob`, `GeneratePdfReportJob`, `ProcessImportJob` (streaming `fgetcsv` chunks de 500), `SendEmailJob`.
- **Hacienda (cola dedicada `hacienda`):** `EnviarComprobanteJob`, `ConsultarEstadoComprobanteJob`, `ProcesarRespuestaHaciendaJob`, `SyncHaciendaJob`.

### JSON
Formato estándar de intercambio HTTP (`Accept: application/json`), complementado con `text/plain` para exportaciones SICERE, `text/csv` para reportes/auditoría y `application/pdf` para documentos imprimibles.

---

## K — Kubernetes y k6

### k6
Suite de pruebas de carga en `tests/Load/` (**5 scripts** incluyendo `k6-config.js` alineado al seeder real, `smoke-test.js`, `load-ventas-facturacion.js` y `load-n1-detection.js`).

### Kubernetes & Kustomize
Manifiestos declarativos en `kubernetes/base/` y `kubernetes/overlays/{development,production}/` (endurecimiento integral K8s y FrankenPHP/Octane programados en Bloque 5 — FASE 57).

---

## L — Laravel, logging, LISR y listeners

### L5-Swagger (`10.1.0`)
Paquete `darkaonline/l5-swagger 10.1.0` (`zircote/swagger-php 6.x`, sin `doctrine/annotations`). Genera `storage/api-docs/api-docs.json` **100% desde atributos PHP 8 `#[OA\*]`** (`455` paths, `680` operaciones, `34` schemas, **0 operaciones fantasma**). En `APP_ENV=production` exige `auth:sanctum` (`config/l5-swagger.php`).

### Laravel (`v12.77.0`)
Framework PHP base ejecutado sobre **PHP `8.4.28`** en `senselab_php`.

### Laravel Pint
Único formateador oficial PSR-12 del repositorio (`pint.json`, `make cs-check` / `make cs-fix`), adoptado en FASE 55 tras retirar `friendsofphp/php-cs-fixer` y `.php-cs-fixer.php`.

### Laravel Sanctum (`v4.3.3`)
Sistema de autenticación Bearer por tokens SHA-256 con soporte de múltiples dispositivos, expiración y revocación.

### LISR (Ley del Impuesto sobre la Renta — Costa Rica)
Normativa fiscal que rige el **Impuesto Único sobre el Salario** (Art. 33: 5 tramos progresivos 0%, 10%, 15%, 20%, 25% y Art. 34: créditos familiares por hijo y cónyuge), parametrizado por fecha de vigencia en `parametros_planilla` y calculado en `bcmath` por `CostaRicaPayrollCalculatorService`.

### Listener
`DispatchWebhookListener` (único listener activo en `app/Listeners/`), implementado con `ShouldQueue` y `after_commit` para no bloquear transacciones ERP.

### LogAccesoSistema
Modelo para auditoría de accesos e inicios de sesión (IP, user agent, resultado, `fecha_acceso`).

### Logging
Pipeline unificado (FASE 54): `TracingMiddleware` genera/propaga `X-Trace-Id` W3C, escribe logs JSON estructurados post-auth en `terminate()` (`stderr_json`), redacta parámetros sensibles de query string y limpia el contexto con `Log::flushSharedContext()`.

---

## M — Modelos, migraciones, MFA y multi-tenancy

### Makefile
Automatización local y CI: `build`, `up`, `down`, `test`, `test-mysql`, `test-pgsql`, `test-coverage`, `phpstan`, `phpstan-baseline-check`, `cs-check`, `cs-fix`, `ci-test`, `ci-quality`, `ci-security`, `shell`, `logs`.

### Marca
Modelo catálogo (`BelongsToTenant` opcional / global según uso) para marcas comerciales de productos.

### MasterDataSeeder, DemoDataSeeder & ParametrosPlanillaCrSeeder
- `MasterDataSeeder` — Catálogos productivos idempotentes (incluye `PermisosSeeder`, `RolesSeeder`, `ParametrosPlanillaCrSeeder`, `DeduccionesLegalesSeeder`, catálogos DGT).
- `DemoDataSeeder` — Datos ficticios exclusivos para entornos no productivos.
- `ParametrosPlanillaCrSeeder` — Tasas oficiales vigentes de CCSS, INS, tramos LISR Art. 33, créditos Art. 34, prestaciones y tabla de cesantía Art. 29 (idempotente multi-DB).

### MensajeHacienda & MensajeHaciendaService
Registro y procesamiento de mensajes XML de aceptación/rechazo de comprobantes electrónicos ante Hacienda.

### Medio de Pago
Ver [FormaPago](#formapago).

### MFA (Autenticación Multifactor TOTP)
Implementada vía `MfaService` y `MfaChallengeService` (setup estrictamente `POST`, exigido tanto en login tradicional como en flujos OAuth/SSO Google y Apple).

### Migración (Migration)
**129 migraciones** reversibles en `database/migrations/`, portables entre **MySQL 8.0, PostgreSQL 16 y SQLite** (certificadas con `MigrationRollbackTest` y corrida real en MySQL 8.0). Convenciones: `creado_en`/`actualizado_en`, `DECIMAL(18,2)` en montos CRC, `DECIMAL(18,4)` en costos de inventario, FKs fiscales con `ON DELETE RESTRICT` y unicidad compatible con soft-delete.

### ModeloBus
Catálogo de modelos de autobús del módulo de transporte.

### Moneda
Soporte multimoneda (`CRC` por defecto, `USD`, `EUR`) respaldado por `TipoCambioHistorial` sincronizado vía BCCR/Hacienda.

### MovimientoBancario / MovimientoCajaChica / MovimientoPresupuesto
Modelos (`BelongsToTenant`) de movimientos de tesorería, caja chica y ajustes presupuestarios. `MovimientoBancarioService` opera bajo `lockForUpdate()` sobre `CuentaBancaria` + `bcmath` + eliminación idempotente.

### Multi-tenancy
Arquitectura SaaS compartida con `spatie/laravel-multitenancy 4.2`:
- Modelo tenant: `Empresa` (`activo = true`).
- Finder: `HeaderSubdomainTenantFinder`.
- Aislamiento automático fail-closed: **63 modelos** con `BelongsToTenant` (63/63 certificados en `MultiTenantIsolationTest`).
- Jobs: `NotTenantAware` con contexto explícito `makeCurrent()`/`forgetCurrent()`.
- Comando `tenant:migrate-all` protegido contra `--parallel` en BD compartida.

---

## N — Nómina, notificaciones y naming

### Naming Conventions (Convenciones de nombres)
- **Columnas BD:** `creado_en`, `actualizado_en`, `activo`, `eliminado`, `{modelo}_id`, `monto_*`, `total_*`, `fecha_*`, `estado_*`.
- **Clases PHP:** `{Modelo}Controller`, `{Modelo}Service`, `Store{Modelo}Request`/`Update{Modelo}Request`, `{Modelo}Resource`, `{Modelo}Policy`, `{Modelo}Factory`.
- **Permisos RBAC (canónicos desde FASE 53):** `{acción}-{módulo}` (ej. `ver-productos`, `crear-ventas`, `editar-planilla_ccss`, `eliminar-usuarios`). La notación con punto (`productos.ver`) y listas `OR` por coma están prohibidas y verificadas por `AntigravityRulesComplianceTest`.

### NominaEmpleado
Modelo (`BelongsToTenant` desde FASE 56, `empresa_id` con FK `RESTRICT` excluido de `$fillable`) que registra el detalle salarial de cada trabajador por período. Valida en `saving` mediante `bcmath` que `salario_neto >= 0`.

### Notificación (`Notificacion`) & NotificacionService
Sistema de notificaciones internas por usuario/tenant con controlador montado y documentado en OpenAPI.

### Nota de Crédito (`03`) & Nota de Débito (`02`)
Comprobantes electrónicos DGT v4.4 con referencia obligatoria (`FeInformacionReferencia`). La Nota de Crédito `03` se emite automáticamente tanto al anular ventas (`VentaService::anular()`) como al generar saldo a favor en cambios de viaje de transporte (`TransportSelfServiceTicketService::changeTrip()`).

### NotTenantAware
Interfaz de `spatie/laravel-multitenancy` implementada por los **12 Jobs** del sistema para garantizar aislamiento explícito por `empresa_id` sin fugas de contexto entre jobs consecutivos en un mismo worker.

---

## O — Observers, OAuth y OpenAPI

### OAuth 2.0 (`OAuthTokenManager` & `OAuthProvisioningService`)
- **Hacienda (`OAuthTokenManager`):** gestiona tokens OAuth 2.0 cifrados en `FeOAuthToken` con `Cache::lock` anti-stampede.
- **SSO Google & Apple (`OAuthProvisioningService`):** valida `redirect_origin` contra `cors.allowed_origins`, provisiona usuarios atómicamente, intercambia códigos opacos de un solo uso (TTL 60 s, hash SHA-256 en caché) vía `POST /api/oauth/exchange` y exige reto MFA + `empresa.activo`.

### Observer & ObserverServiceProvider
**4 Observers activos** registrados en `ObserverServiceProvider`: `AuditObserver` (guard `sanctum`, `Str::uuid()`, caché de retención CNPT), `ProductoObserver`, `PermisoObserver` y `RolObserver`.

### OpenAI
Proveedor secundario de respaldo (`OpenAIService`, `config/openai.php`) bajo `AIServiceInterface` y `AiPiiRedactor`.

### OpenAPI (Swagger) & `OpenApiRouterParityTest`
Especificación OpenAPI 3.0 generada al 100% con PHP 8 Attributes en `storage/api-docs/api-docs.json` (`v6.0.0`, **455 paths**, **680 operaciones**, **34 schemas**) y exportada a TypeScript en `docs/api/senselab-api.types.d.ts` (`pnpm run contracts:generate`, incluye `SenselabApiVersion`). El test automatizado `OpenApiRouterParityTest` garantiza **0 operaciones fantasma, 0 colisiones y 0 rutas sin documentar**.

### OrdenCompra
Modelo (`BelongsToTenant`) de compras B2B. `OrdenCompraService` recibe mercadería bajo locks ordenados por `producto_id`, agrega líneas duplicadas, exige cuenta contable explícita de IVA (sin capitalizar IVA), genera asiento `Mayorizado` en `bcmath` y actualiza Kardex.

### OWASP Top 10
Cobertura verificada de A01–A10: RBAC 391 permisos + 82 Policies + `BelongsToTenant` fail-closed (A01), AES-256 casts `'encrypted'` + Bcrypt + XAdES-EPES (A02), Eloquent bindings + whitelist `$sortableFields` + `proc_open` `pass:fd` (A03), Service Layer + 246 FormRequests (A04), `SecurityHeaders` + Swagger `auth:sanctum` en prod (A05), `composer audit` & `pnpm audit` = 0 CVEs (A06), Sanctum + MFA + Apple RS256 JWKS (A07), XSD local + `xmlseclibs 4.0.2` (A08), JSON logging W3C + Sentry + `AuditLog` CNPT (A09), y `SafeHttpClient` anti-SSRF IPv4/IPv6 sin redirects (A10).

---

## P — Policies, planilla CR, permisos y patrones

### Pact PHP & PactProviderStateService
Contract testing en `tests/Contract/`. Incluye el endpoint de estados `/pact/provider-states` (`PactProviderStateController` + `PactProviderStateService`) registrado exclusivamente cuando `app()->environment('testing')`.

### Pago / PagoCuentaCobrar / PagoCuentaPagar / PagoNomina
Modelos (`BelongsToTenant`) de cobros y pagos con `lockForUpdate()`, `bcmath`, bloqueo de mutaciones en `PagoNomina` ya `'pagado'` y eventos post-commit.

### ParametroPlanilla (`parametros_planilla`)
Catálogo global versionado por vigencia (`vigente_desde`, `vigente_hasta`, `tipo`, `clave`, `porcentaje` `decimal(8,4)`, `monto_desde`/`monto_hasta`/`monto_fijo` `decimal(18,2)`) que gobierna sin constantes quemadas todas las tasas oficiales de CCSS, INS, LISR, prestaciones y cesantía de Costa Rica.

### PeriodoNomina & PeriodoNominaService
Modelo (`BelongsToTenant`) y servicio de ciclos de nómina. `procesar()` ejecuta una transacción atómica bajo `lockForUpdate()` que genera `NominaEmpleado`, `PagoNomina`, `PlanillaCcss` y un `AsientoContable` balanceado, marcando el período como `'Procesado'` e impidiendo mutaciones posteriores.

### Permiso (`PermisosSeeder`)
**391 permisos idempotentes** (`PermisosSeeder::TOTAL_PERMISOS = 391`) con formato canónico `{acción}-{módulo}`, incluyendo permisos de compliance, observabilidad, sistema y módulos ERP.

### PHPStan (Nivel 8 Honesto)
Análisis estático al nivel máximo (`level: 8`) en `phpstan.neon` y `phpstan-no-baseline.neon` con **0 supresiones comodín** y `reportUnmatchedIgnoredErrors: true` (FASE 55/57). Verificado con **`[OK] No errors`** sobre **899 archivos**, respaldado por `phpstan-baseline.neon` con techo descendente estricto **`3,034 / 3,034 max`** (`scripts/check-phpstan-baseline.php` y `AntigravityRulesComplianceTest`).

### PHPUnit (`11.5.56`)
Suite de pruebas automatizadas con atributos PHP 8 (`#[Test]`, `#[DataProvider]`, `#[Group]`) y flag obligatorio `--fail-on-deprecation` (**0 deprecaciones**). Ejecutada en SQLite (`phpunit.xml`, **1,970 passed / 7,733 assertions**), **MySQL 8.0** (`phpunit.mysql.xml`) y **PostgreSQL 16** (`phpunit.pgsql.xml`).

### PlanillaCcss & PlanillaCcssService
Modelo (`BelongsToTenant`) y servicio de planilla mensual CCSS. Bloquea edición/eliminación cuando la planilla está en estado `'enviada'` o `'pagada'`, y expone la exportación oficial SICERE.

### Policy
**82 clases** (`81` políticas + `BasePolicy`) en `app/Policies/`, 100% registradas en `AuthServiceProvider` y alineadas a slugs canónicos `{acción}-{módulo}`.

### PredictionService
Servicio de IA para pronóstico de demanda, alertas de agotamiento y proyección de ingresos sobre datos multi-almacén reales.

### Presupuesto
Modelo (`BelongsToTenant`) de presupuestos con `DetallePresupuesto` y `MovimientoPresupuesto`.

### Producto
Modelo central (`BelongsToTenant`) del catálogo comercial, vinculado a `Cabys`, `CategoriaProducto`, `Marca`, `UnidadMedida`, `TipoImpuesto` e `InventarioProducto`.

### Proveedor
Modelo (`BelongsToTenant`) de proveedores con enriquecimiento fiscal desde Hacienda `/fe/ae` (`POST /api/proveedores/{proveedor}/enriquecer-hacienda`).

### Provincia
División territorial superior de Costa Rica (1–7: San José, Alajuela, Cartago, Heredia, Guanacaste, Puntarenas, Limón).

---

## Q — Queue y quality assurance

### Queue (Cola — Redis Dual)
Procesamiento asíncrono respaldado por una instancia Redis dedicada (`senselab_redis_queue`, `noeviction` + AOF) separada del Redis de caché. Supervisado vía `QueueObservabilityService` y `/api/observabilidad/colas*`. *(Nota: Laravel Horizon no está instalado; el panel oficial del proyecto es `QueueObservabilityController`.)*

### Quality Assurance (Anti-"Teatro de Calidad")
Conjunto de guardianes automáticos de `v6.0.0 GA`:
- `AntigravityRulesComplianceTest`: certifica 0 violaciones Regla 2 en controladores, 0 rutas RBAC con comas/dot-notation/`apiResource`, 0 traits de cifrado muertos, PHPStan L8 sin comodines (`<= 3,034`), **0 aserciones tautológicas** (`[200, 201, 422]`), higiene GA (`.gitignore`, `.env.example` 100%, licencia Apache-2.0 coherente en Composer y npm) y paridad SemVer SSOT (`VERSION`).
- `OpenApiRouterParityTest`: certifica 0 operaciones fantasma y 0 colisiones Swagger ↔ Router.
- `MultiTenantIsolationTest`: certifica **63/63 modelos `BelongsToTenant`** en SQLite y MySQL 8.0.
- `scripts/check-version-consistency.php`, `scripts/check-phpstan-baseline.php`, Laravel Pint, Infection (`--min-msi=60`), `composer audit` y `pnpm audit` (`0` CVEs).

---

## R — RBAC, Redis Dual, rutas y rate limiting

### Rate Limiting
Configurado con prioridad **post-auth** en `bootstrap/app.php` y `AppServiceProvider`, con limitadores atómicos nombrados cubriendo el 100% de las rutas (`api`, `login`, `payment_process`, `reports`, `hacienda`, `ai`, etc.), sin bloquear `/api/metrics`.

### RBAC (Role-Based Access Control)
Control de acceso en doble capa (middleware `permission:` + `Policy`):
- **391 permisos** canónicos (`{acción}-{módulo}`) en `PermisosSeeder`.
- **82 Policies** registradas en `AuthServiceProvider`.
- **8 roles** en `RolesSeeder` con segregación estricta Plataforma (`Super Administrador`) vs. Tenant (`Administrador`, `Gerente`, `Contador`, `Vendedor`, `Comprador`, `Bodeguero`, `Usuario`), previniendo escalada horizontal/vertical en `RolPolicy`, `PermisoPolicy`, `RolUsuarioService` y `UsuarioService`.

### RECOPE
Refinadora Costarricense de Petróleo. Consumida por `CostaRicaPublicApiService` (precios oficiales de combustible consumidor/plantel) y usada en `RutaService::estimarCostoCombustible()` con aritmética `bcmath`.

### Redis Dual
Topología de dos instancias Redis 7 independientes en `docker-compose.yml` (FASE 51):
1. **`senselab_redis` (`redis-cache`):** política `allkeys-lru` para caché, sesiones y rate limiting.
2. **`senselab_redis_queue` (`redis-queue`):** política `noeviction` + persistencia AOF para colas de trabajo sin pérdida de jobs.

### RegimenTributario
Catálogo global (excepción documentada a Regla 1) de regímenes tributarios de Costa Rica.

### Resource (API Resource)
**81 transformadores JSON** en `app/Http/Resources/`, alineados a timestamps `creado_en`/`actualizado_en` y relaciones de esquema real.

### RetencionImpuesto
Modelo (`BelongsToTenant`) para retenciones tributarias aplicadas a transacciones.

### Rol / RolPermiso / RolUsuario
Modelos del sistema RBAC con invalidación automática de caché de permisos al reasignar roles o permisos (`RolObserver`, `PermisoObserver`).

### Ruta (`routes/api/` — 19 archivos)
**773 rutas `/api/*`** (`779` totales, 100% compatibles con `php artisan route:cache`, sin closures) particionadas en **19 archivos** bajo `routes/api/`: `ai.php`, `auth.php`, `catalogos.php`, `compliance.php`, `compras.php`, `configuracion.php`, `contabilidad.php`, `core.php`, `cr.php`, `fe.php`, `inventario.php`, `nomina.php`, `observabilidad.php`, `reporting.php`, `reservas.php`, `tenant.php`, `transporte.php`, `ventas.php` y `webhooks.php`.

### Ruta (Modelo de Transporte)
Modelo (`BelongsToTenant`) de rutas de autobús con paradas (`RutaParada`), tramos (`RutaTarifaTramo`), estimación de combustible RECOPE y auditoría tarifaria oficial ARESEP.

---

## S — Servicios, seguridad, SICERE y Sanctum

### SafeHttpClient
Utilidad anti-SSRF (`app/Services/Security/SafeHttpClient.php`, FASE 45) que resuelve DNS y bloquea rangos privados/loopback/link-local/metadata en **IPv4 e IPv6** y desactiva redirecciones HTTP automáticas (`allow_redirects => false`) en webhooks y peticiones salientes configurables por usuario.

### SalidaInventario
Modelo (`BelongsToTenant`) de despachos y rebajos de bodega bajo `lockForUpdate()` ordenado por `producto_id ASC`.

### Sanctum
Ver [Laravel Sanctum](#laravel-sanctum-v433).

### SecuenciaContable (`secuencias_contables`)
Tabla de secuencias numéricas bloqueadas por `empresa_id` y `anio` para garantizar numeración correlativa sin colisiones en `AsientoContableService` bajo concurrencia.

### Seeder
**75 seeders** en `database/seeders/` (orquestados en producción por `MasterDataSeeder`, sin contraseñas hardcodeadas en producción).

### Sentry & SentryService
Monitoreo de errores en producción (`sentry/sentry-laravel 4.27`), corregido con `\Sentry\Severity`, `withScope()` y flag `enabled` en `config/sentry.php`.

### Service Layer (Capa de Servicios)
**136 servicios** en `app/Services/` que encapsulan toda la lógica de negocio, transacciones y consultas complejas (cumplimiento 100% de Regla 2 en los 111 controladores).

### SICERE & SicereExportService
*Sistema Centralizado de Recaudación* de la CCSS Costa Rica. `SicereExportService` genera archivos planos oficiales (`H|...|D|...|T|...`) con suma verificada en `bcmath` y firma de integridad `X-SICERE-SHA256`, descargables mediante `GET /api/planillas-ccss/{planillaCcss}/sicere`.

### Soft Delete (Eliminación lógica)
Ver [HasCustomSoftDeletes](#hascustomsoftdeletes-trait). Tres modelos (`ComprobanteElectronicoFe`, `Reserva`, `Subscription`) utilizan `SoftDeletes` estándar de Laravel.

### StatutoryRetentionRegistry
Registro normativo (`app/Services/Compliance/StatutoryRetentionRegistry.php`, FASE 54) que codifica los pisos obligatorios de retención legal de Costa Rica (5 años / `1,826` días CNPT) para impedir borrados físicos ilegales en políticas de retención y solicitudes GDPR.

### Subscription
Modelo (`BelongsToTenant`) de suscripciones SaaS integradas con Stripe (`stripe/stripe-php 20.3`), exigiendo firma HMAC `STRIPE_WEBHOOK_SECRET` fuera de `local`/`testing` y sin bypass simulados.

### Sucursal
Modelo (`BelongsToTenant`) de sucursales por empresa vinculadas a almacenes, cajas y consecutivos FE.

### SunsetMonitorMiddleware
Middleware de versionado (`X-API-Version`) y RFC 8594 / RFC 9745 (`Deprecation`, `Sunset`, `Link: rel="successor-version"`) activo en `/api` y rutas de transición según ADR-002.

---

## T — Testing, traits y transporte

### TasaImpuesto
Modelo catálogo de tasas vigentes de IVA (13%, 4%, 2%, 1%, 0% / exento) con fechas de vigencia.

### TenantCacheVersion
Servicio de versionado atómico por tenant para invalidar caché selectivamente en Redis sin ejecutar `Cache::flush()`.

### TenantDomain
Modelo (`BelongsToTenant`) de dominios personalizados por empresa verificados en `/api/internal/caddy/ask` para On-Demand TLS.

### TestCase (`tests/TestCase.php`)
Clase base de pruebas que delega el sembrado de permisos en `PermisosSeeder`, usa contadores determinísticos sin `rand()` flaky, siembra `ParametrosPlanillaCrSeeder` y mantiene 0 deprecaciones PHP 8.4 / PHPUnit 11.

### Testing (Estructura de pruebas)
**208+ archivos PHPUnit** (Unit, Feature y Architecture), **109 factories verificadas** (`109/109`), suite Contract Pact y **5 scripts k6**. Cobertura verificada en `v6.0.0 GA`: **1,976+ passed** en SQLite (`--fail-on-deprecation`, `0` failed, `0` deprecations) + **124/124 passed (`1,269` assertions)** en MySQL 8.0 real.

### Throttle (Middleware)
Limitación de tasa atómica post-auth aplicada al 100% de los endpoints sensibles.

### TipoCambioHistorial
Modelo histórico de tasas de cambio (`USD`/`EUR` → `CRC`) con índice único `(fecha, moneda_origen, moneda_destino)` actualizado de forma atómica e idempotente mediante `upsert()`.

### TipoCliente / TipoComprobanteFe / TipoCuenta / TipoIdentificación / TipoImpuesto
Catálogos normativos y contables del ERP (`TipoComprobanteFe` cubre `01, 02, 03, 04, 08, 09, 10`).

### TiqueteDetalle & TiqueteDetalleService
Modelo (`BelongsToTenant`) y servicio de boletos de autobús. Valida disponibilidad y holds ajenos (`AsientoBloqueoTemporal` → `409 Conflict`) bajo `lockForUpdate()`, unifica `ESTADOS_ASIENTO_LIBERADO` (`['Cancelado', 'Cambiado', 'Reembolsado']`) y hace `cancelar()` idempotente bloqueando boletos `'Usado'` sin inflar capacidad.

### Trace ID (`X-Trace-Id`)
Identificador W3C generado o propagado por `TracingMiddleware` en cada petición HTTP, incluido en logs JSON, respuestas de error y auditoría.

### Trait (`app/Traits/` — 10 clases activas)
1. `ApiResponse` — Envelope JSON estandarizado
2. `BelongsToTenant` — Aislamiento multi-inquilino fail-closed (63 modelos)
3. `HasActiveScope` — Scopes de estado activo/inactivo (60 modelos)
4. `HasAuditableEvents` — Registro declarativo de eventos de modelo
5. `HasAuditFields` — Campos `created_by`/`updated_by`/`deleted_by` y enmascaramiento (63 modelos)
6. `HasCacheableQueries` — Caché tenant-aware versionado por rol/sucursal
7. `HasCustomSoftDeletes` — Eliminación lógica por `eliminado` (76 modelos)
8. `HasEmpresaContext` — Contexto y validación de empresa en capa HTTP/servicios
9. `HasPermissionCache` — Caché RBAC por usuario/rol
10. `HasSafeErrorHandling` — Respuestas de error seguras sin filtración de internals

*(Los traits obsoletos `EncryptsAttributes` y `HasEncryptedAttributes` fueron eliminados en FASE 53; `UseReadReplica` fue retirado en FASE 57 — ADR-003.)*

### Transporte (Módulo TIG & Autoservicio)
Gestión completa de transporte público: `BusUnidad`, `BusPlantillaAsiento`, `BusAsiento`, `ModeloBus`, `Ruta`, `RutaParada`, `RutaTarifaTramo`, `HorarioRuta`, `TiqueteDetalle`, `AsientoBloqueoTemporal`, `TransportSeatHoldingService` y `TransportSelfServiceTicketService` (`changeTrip()` atómico con locks determinísticos y Nota de Crédito Electrónica tipo `03` real, `verifyFailedBooking()` autenticado con RBAC y verificación real en BD).

---

## U — Usuarios, unidades y utilidades

### UnidadMedida
Catálogo oficial DGT de unidades de medida (`Unid`, `Sp`, `kg`, `L`, `h`, etc.).

### UrlShortener
Modelo (`BelongsToTenant`) de acortamiento de URLs con índice único compatible con soft-delete.

### Usuario & UsuarioService
Modelo principal de usuarios (`nombre`, `apellidos`, `email`, `password_hash` oculto, `empresa_id`, `activo`, `eliminado`, soporte MFA). Métodos RBAC: `hasPermission(string)`, `hasRole(string)`, `assignRole(Rol)`, `clearPermissionCache()`.

---

## V — Ventas, versionado y validaciones

### Versionado de API & SSOT SemVer (`VERSION` / `AppVersion` / ADR-002)
Contrato canónico único `/api/*` gobernado por `storage/api-docs/api-docs.json` y `docs/api/senselab-api.types.d.ts`, con cabecera `X-API-Version` en toda respuesta `/api*` y encabezados RFC 8594 (`SunsetMonitorMiddleware`) en rutas legadas en transición. La versión SemVer 2.0.0 se gobierna desde una única fuente de verdad (`VERSION` + `App\Support\AppVersion`), verificada en 25 archivos mediante `scripts/check-version-consistency.php` (`make version-check`) y `AntigravityRulesComplianceTest`, y actualizable de forma atómica con `make version-bump VERSION=X.Y.Z`. No existe ni se duplica un árbol `/api/v2`.

### Validación
Doble barrera: **246 FormRequests** en entrada HTTP (con reglas `CrIdentificacion`, `CrTelefono`, `Rule::exists()->where('empresa_id', ...)`) y validaciones de invariantes de dominio en la capa `Service` (`DomainException` / `BusinessException`).

### Venta & VentaService
Modelo (`BelongsToTenant`) y orquestador atómico de ventas (FASE 50). `VentaService` valida stock agregado bajo lock, crea `SalidaInventario`, `CuentaPorCobrar`, `AsientoContable` `'Mayorizado'` y `ComprobanteElectronicoFe` completo (despachando `EnviarComprobanteJob` post-commit si existe certificado activo). `anular()` es idempotente: restaura stock, cancela CxC, genera contra-asiento contable y emite Nota de Crédito Electrónica (`03`).

### VentaCreadaEvent
Evento de dominio despachado tras commit al confirmar una venta.

---

## W — Webhooks y workers

### Webhook / WebhookLog / WebhookService / WebhookDispatcherService / WebhookEvent
Infraestructura event-driven con secreto cifrado (`'encrypted'`), firma HMAC-SHA256, validación anti-SSRF IPv4/IPv6 y bloqueo de redirects en `DeliverWebhookJob` (`SafeHttpClient`), y despacho asíncrono post-commit vía `DispatchWebhookListener`.

### Worker (Queue Worker)
Procesos consumidores de `senselab_redis_queue` (`noeviction`) con colas dedicadas (`hacienda`, `webhooks`, `reports`, `emails`, `imports`, `maintenance`, `default`) y timeout inferior a `retry_after = 660`.

---

## X — XML, XAdES, XSD y XDebug

### XAdES-EPES & XadesEpesSigner
Firma digital XML exigida por Hacienda Costa Rica (`MH-DGT-RES-0027-2024`). Implementada con `$this->signingTime` inmutable, `SignedProperties` canonicalizado dentro de `<ds:Signature>`, digest SHA-256 de 32 bytes crudos en Base64 (44 caracteres), `<ds:X509SerialNumber>` vía `gmp_strval()` sin desbordamiento float, `escapeRdn()` vía `strtr()` y firma verificada con `robrichards/xmlseclibs 4.0.2`.

### XDebug
Extensión opcional de depuración PHP (`INSTALL_XDEBUG=true` únicamente en desarrollo; excluida en producción).

### XML, XSD & XmlComprobanteBuilder
`XmlComprobanteBuilder` construye documentos XML DGT v4.4 (`01`, `02`, `03`, `04`, `08`, `09`, `10`) usando `createTextNode()`, `<ProveedorSistemas>` en posición #2, totales en `bcmath` escala 5 y **validación obligatoria offline `$doc->schemaValidate()` contra los 9 esquemas XSD oficiales locales** previa a la firma XAdES-EPES.

---

## Apéndice A: Acrónimos y abreviaturas

| Acrónimo | Significado |
|---|---|
| ADR | Architecture Decision Record |
| API | Application Programming Interface |
| ARESEP | Autoridad Reguladora de los Servicios Públicos (Costa Rica) |
| ATV | Administración Tributaria Virtual (Hacienda CR) |
| BCCR | Banco Central de Costa Rica |
| CABYS | Catálogo de Bienes y Servicios (DGT) |
| CA | Certificate Authority |
| CCSS | Caja Costarricense de Seguro Social |
| CI/CD | Continuous Integration / Continuous Deployment |
| CNPT | Código de Normas y Procedimientos Tributarios (retención 5 años CR) |
| CORS | Cross-Origin Resource Sharing |
| CQRS | Command Query Responsibility Segregation *(retirado en v3.0.0)* |
| CRC | Colón Costarricense (moneda ISO 4217) |
| CRUD | Create, Read, Update, Delete |
| CSPRNG | Cryptographically Secure Pseudorandom Number Generator |
| CT | Código de Trabajo de Costa Rica |
| DGT | Dirección General de Tributación (Ministerio de Hacienda CR) |
| DIMEX | Documento de Identidad Migratorio para Extranjeros |
| DTO | Data Transfer Object |
| E2E | End-to-End (testing) |
| ERP | Enterprise Resource Planning |
| FE / FEC / FEE | Factura Electrónica / de Compra (`08`) / de Exportación (`09`) |
| GDPR | General Data Protection Regulation |
| HPA | Horizontal Pod Autoscaler (Kubernetes) |
| INS | Instituto Nacional de Seguros (Costa Rica) |
| IVA | Impuesto al Valor Agregado |
| JWKS | JSON Web Key Set |
| LISR | Ley del Impuesto sobre la Renta (Costa Rica) |
| LPT | Ley de Protección al Trabajador (Costa Rica) |
| MFA | Multi-Factor Authentication |
| MSI | Mutation Score Indicator (Infection PHP) |
| NITE | Número de Identificación Tributario Especial |
| ORM | Object-Relational Mapping |
| OWASP | Open Web Application Security Project |
| PII | Personally Identifiable Information |
| RBAC | Role-Based Access Control |
| RECOPE | Refinadora Costarricense de Petróleo |
| REP | Recibo Electrónico de Pago (tipo `10` DGT v4.4) |
| RRHH | Recursos Humanos |
| SICERE | Sistema Centralizado de Recaudación (CCSS Costa Rica) |
| SSRF | Server-Side Request Forgery |
| TLS | Transport Layer Security |
| TTL | Time To Live |
| VU | Virtual User (k6) |
| WCF | Windows Communication Foundation (endpoints ARESEP) |
| XAdES | XML Advanced Electronic Signatures |
| XSD | XML Schema Definition |

---

## Apéndice B: Diagrama de relaciones entre módulos (`v6.0.0 GA`)

```text
┌─────────────────────────────────────────────────────────────────────────┐
│                     EMPRESA (Tenant — 63 modelos)                       │
│  Sucursal · Usuario (MFA/OAuth) · Rol (8) · Permiso (391) · ApiKey      │
│  TenantDomain · Subscription · Configuracion · ConfiguracionApi         │
├─────────────────────────────────┬───────────────────────────────────────┤
│          INVENTARIO             │           VENTAS Y COMPRAS            │
│  Almacen · Producto (CAByS)     │  Cliente · Venta ← DetalleVenta       │
│  InventarioProducto (18,4)      │  Proveedor · OrdenCompra ← Detalle    │
│  EntradaInventario ← Detalle    │  CuentaPorCobrar → PagoCuentaCobrar   │
│  SalidaInventario  ← Detalle    │  CuentaPorPagar  → PagoCuentaPagar    │
├─────────────────────────────────┼───────────────────────────────────────┤
│          CONTABILIDAD           │       FACTURACIÓN ELECTR. v4.4        │
│  CuentaContable · TipoCuenta    │  ComprobanteElectronicoFe (01-10)     │
│  AsientoContable ← Detalle      │  FeLineaDetalle + tablas v4.4         │
│  SecuenciaContable              │  ConsecutivoFe · FeCertificadoDigital │
│  DeclaracionTributaria D104/151 │  FeOAuthToken · MensajeHacienda       │
│  CuentaBancaria · Conciliacion  │  ComprobanteRecibidoElectronico       │
│  ExtractoBancarioLinea · Caja   │  XSD local (9) + XAdES-EPES           │
├─────────────────────────────────┼───────────────────────────────────────┤
│       PLANILLA CR / CCSS        │       TRANSPORTE TIG & APIS CR        │
│  ParametroPlanilla (versionado) │  BusUnidad · BusPlantilla · BusAsiento│
│  Empleado · Cargo · Periodo     │  Ruta · RutaParada · HorarioRuta      │
│  NominaEmpleado (BelongsToTen.) │  TiqueteDetalle · AsientoBloqueoTemp. │
│  PagoNomina · DeduccionLegal    │  Hacienda / RECOPE / ARESEP / BCCR    │
│  PlanillaCcss → Export SICERE   │  ExternalApiCircuitBreaker · FX upsert│
├─────────────────────────────────┴───────────────────────────────────────┤
│  SENSELAB AI / GEMINI (PII + Quota) · COMPLIANCE (AuditLog + GDPR/5a)   │
│  WEBHOOKS (HMAC + Anti-SSRF)   · COLAS REDIS DUAL (12 Jobs NotTenantAw) │
└─────────────────────────────────────────────────────────────────────────┘
```

---

**Última actualización:** 15 de diciembre de 2026  
**Versión del glosario:** `6.0.0`  
**Basado en:** Código fuente verificado de Senselab Core API `v6.0.0 GA` (`110` modelos, `111` controladores, `136` servicios, `246` FormRequests, `82` Policies / `391` permisos, `129` migraciones, `455` paths OpenAPI, FrankenPHP/Octane, PHPStan Nivel 8 Honesto `3,034`)
