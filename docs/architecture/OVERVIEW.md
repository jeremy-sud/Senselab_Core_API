# 🏗️ Arquitectura, Módulos y Estructura del Proyecto — Senselab Core API

> Documento complementario al [README principal](../../README.md). Explica las capas arquitectónicas del backend, convenciones de base de datos, los 10 módulos funcionales con enlaces directos al código fuente, el árbol de directorios del repositorio y los diagramas Mermaid disponibles.

---

## 📋 Tabla de Contenidos

* [Patrón de Diseño (Service Layer)](#-patrón-de-diseño-service-layer)
* [Base de Datos y Convenciones](#-base-de-datos-y-convenciones)
* [Módulos del Sistema](#-módulos-del-sistema)
* [Estructura del Proyecto](#-estructura-del-proyecto)
* [Diagramas de Arquitectura](#-diagramas-de-arquitectura)

---

## 🏗️ Patrón de Diseño (Service Layer)

El proyecto sigue una arquitectura en capas regida por las 4 reglas obligatorias de [AGENTS.md](../../AGENTS.md):

* **Controllers (`app/Http/Controllers/`)**: Capa HTTP delgada (`111` archivos) con atributos OpenAPI PHP 8 (`#[OA\*]`) que delega toda la lógica de negocio a servicios (`0` `$request->validate()`, `0` `DB::transaction()`).
* **FormRequests (`app/Http/Requests/`)**: Validación estricta desacoplada (`246` clases).
* **Services (`app/Services/`)**: Lógica de negocio, transacciones `DB::transaction()` y reglas de dominio (`136` servicios).
* **Models & Traits (`app/Models/`, `app/Traits/`)**: Persistencia Eloquent (`110` modelos) y comportamientos transversales (`8` traits: `BelongsToTenant`, `HasActiveScope`, `HasCustomSoftDeletes`, `HasAuditFields`, `HasCacheableQueries`, etc.).
* **Policies (`app/Policies/`)**: Autorización granular RBAC + multi-tenant (`82` políticas registradas en `AuthServiceProvider`).
* **API Resources & DTOs (`app/Http/Resources/`, `app/DTOs/`)**: Serialización uniforme (`81` resources con `0` N+1) y transferencia tipada (`17` DTOs activos).

> 🏛️ Consulta también las decisiones arquitectónicas formales vigentes:
> * [ADR-002 — Estrategia Canónica de Versionado API y SemVer SSOT](ADR-002-api-versioning-canonical-strategy.md)
> * [ADR-003 — Runtime FrankenPHP/Octane, Colas y Escalabilidad v6.0](ADR-003-runtime-queues-scalability-v6.md)

---

## 🗄️ Base de Datos y Convenciones

### Estrategia Multi-Tenant y Esquema

* **Migraciones unificadas (`database/migrations/`, `129` archivos)**: Reversibles y compatibles con MySQL 8.0+, PostgreSQL 16 y SQLite (testing), con precisión financiera `DECIMAL(18,2)` / `DECIMAL(18,4)` y claves foráneas `ON DELETE RESTRICT`.
* **Aislamiento lógico**: Columna `empresa_id` con trait `BelongsToTenant` fail-closed en los **63 modelos** de datos de cliente; catálogos globales (`RegimenTributario`, `Cabys`, `Moneda`, etc.) compartidos.

### Convenciones de Nomenclatura

* **Tablas**: plural, `snake_case` (ej: `ordenes_compra`)
* **Columnas de timestamps**: `creado_en`, `actualizado_en`
* **Soft deletes**: columna `eliminado` (boolean + `HasCustomSoftDeletes`)
* **Estado activo**: columna `activo` (boolean + `HasActiveScope`)

> 📘 Más detalles en [docs/database/DATABASE\_README.md](../database/DATABASE_README.md) y [docs/database/DATABASE\_CONFIG.md](../database/DATABASE_CONFIG.md).

---

## 📦 Módulos del Sistema

### 1. Gestión de Empresas y Portal Multi-Tenant

* **Modelos**: [`Empresa`](../../app/Models/Empresa.php), [`Sucursal`](../../app/Models/Sucursal.php), [`Configuracion`](../../app/Models/Configuracion.php), [`TenantDomain`](../../app/Models/TenantDomain.php)
* **Funcionalidades**: Registro de empresas, sucursales, dominios personalizados (Caddy On-Demand TLS), API keys B2B (`X-API-Key`) y facturación SaaS (Stripe).

### 2. Inventario Multi-Almacén

* **Modelos**: [`Producto`](../../app/Models/Producto.php), [`Almacen`](../../app/Models/Almacen.php), [`InventarioProducto`](../../app/Models/InventarioProducto.php), [`EntradaInventario`](../../app/Models/EntradaInventario.php), [`SalidaInventario`](../../app/Models/SalidaInventario.php)
* **Funcionalidades**: Control de stock con `lockForUpdate()`, costo promedio ponderado `bcmath`, kardex, entradas/salidas y categorización.

### 3. Ventas y Cuentas por Cobrar

* **Modelos**: [`Venta`](../../app/Models/Venta.php), [`Cliente`](../../app/Models/Cliente.php), [`CuentaPorCobrar`](../../app/Models/CuentaPorCobrar.php), [`PagoCuentaCobrar`](../../app/Models/PagoCuentaCobrar.php)
* **Funcionalidades**: Facturación de ventas, clientes (con enriquecimiento fiscal Hacienda `/fe/ae`), cuentas por cobrar y reportes PDF.

### 4. Compras B2B y Cuentas por Pagar

* **Modelos**: [`OrdenCompra`](../../app/Models/OrdenCompra.php), [`Proveedor`](../../app/Models/Proveedor.php), [`CuentaPorPagar`](../../app/Models/CuentaPorPagar.php), [`ComprobanteRecibidoElectronico`](../../app/Models/ComprobanteRecibidoElectronico.php)
* **Funcionalidades**: Órdenes de compra, proveedores (con enriquecimiento fiscal Hacienda `/fe/ae`), cuentas por pagar y recepción de comprobantes electrónicos.

### 5. Contabilidad, Tesorería y Reportes Fiscales

* **Modelos**: [`CuentaContable`](../../app/Models/CuentaContable.php), [`AsientoContable`](../../app/Models/AsientoContable.php), [`CajaChica`](../../app/Models/CajaChica.php), [`MovimientoBancario`](../../app/Models/MovimientoBancario.php)
* **Funcionalidades**: Plan de cuentas, asientos contables inmutables (`reversar`), caja chica, conciliación bancaria SINPE/ACH y reportes fiscales D-104/D-151.

### 6. Recursos Humanos y Nómina

* **Modelos**: [`Empleado`](../../app/Models/Empleado.php), [`PeriodoNomina`](../../app/Models/PeriodoNomina.php), [`NominaEmpleado`](../../app/Models/NominaEmpleado.php), [`PlanillaCcss`](../../app/Models/PlanillaCcss.php)
* **Funcionalidades**: Expediente de empleados, períodos de pago, motor regulatorio Planilla CR CCSS/LISR/SICERE en `bcmath` y reportes de nómina.

### 7. Transporte y Reservas

* **Modelos**: [`BusUnidad`](../../app/Models/BusUnidad.php), [`Ruta`](../../app/Models/Ruta.php), [`HorarioRuta`](../../app/Models/HorarioRuta.php), [`TiqueteDetalle`](../../app/Models/TiqueteDetalle.php)
* **Funcionalidades**: Flota de unidades, rutas y horarios, reservas temporales (`transport:release-expired-holds`), estimador de combustible RECOPE y auditoría tarifaria ARESEP.

### 8. Facturación Electrónica (Hacienda CR v4.4)

* **Modelos**: [`ComprobanteElectronicoFe`](../../app/Models/ComprobanteElectronicoFe.php), [`FeLineaDetalle`](../../app/Models/FeLineaDetalle.php), [`FeCertificadoDigital`](../../app/Models/FeCertificadoDigital.php), [`FeOAuthToken`](../../app/Models/FeOAuthToken.php), [`ConsecutivoFe`](../../app/Models/ConsecutivoFe.php), [`Cabys`](../../app/Models/Cabys.php)
* **Servicios**: [`HaciendaApiClient`](../../app/Services/Hacienda/HaciendaApiClient.php), [`ClaveNumericaGenerator`](../../app/Services/Hacienda/ClaveNumericaGenerator.php), [`XmlComprobanteBuilder`](../../app/Services/Hacienda/Xml/XmlComprobanteBuilder.php), [`FirmaDigitalService`](../../app/Services/Hacienda/Xml/FirmaDigitalService.php), [`XadesEpesSigner`](../../app/Services/Hacienda/Xml/XadesEpesSigner.php), [`OAuthTokenManager`](../../app/Services/Hacienda/OAuthTokenManager.php), [`RateLimiter`](../../app/Services/Hacienda/RateLimiter.php)
* **Jobs**: [`EnviarComprobanteJob`](../../app/Jobs/Hacienda/EnviarComprobanteJob.php), [`ConsultarEstadoComprobanteJob`](../../app/Jobs/Hacienda/ConsultarEstadoComprobanteJob.php), [`ProcesarRespuestaHaciendaJob`](../../app/Jobs/Hacienda/ProcesarRespuestaHaciendaJob.php)
* **Controller**: [`ComprobanteElectronicoController`](../../app/Http/Controllers/ComprobanteElectronicoController.php)
* **Funcionalidades**: Emisión v4.4 (facturas, tiquetes, notas crédito/débito, FEC, FEE, REP), firma digital XAdES-EPES con certificados `.p12`, validación de exoneraciones (`/fe/ex`), envío/consulta asíncrona OAuth 2.0, descarga XML y gestión de consecutivos y CAByS.

### 9. Integraciones Públicas de Costa Rica (`routes/api/cr.php`)

* **Servicios**: [`CostaRicaPublicApiService`](../../app/Services/CostaRicaPublicApiService.php), [`AresepTransportService`](../../app/Services/AresepTransportService.php), [`BccrIndicadoresService`](../../app/Services/BccrIndicadoresService.php)
* **Funcionalidades**: Consulta pública Hacienda (`/fe/ae`, `/fe/ex`, `/indicadores/tc`, `/fe/cabys`, MAG/INCOPESCA), precios de combustibles RECOPE, pliego/paradas ARESEP e indicadores históricos BCCR (`cr:sync-exchange-rate`), todos protegidos con `ExternalApiCircuitBreaker`.

### 10. Inteligencia Artificial (Google Gemini), Webhooks y Compliance

* **Servicios**: 12 servicios concretos IA (+ `AIServiceInterface`) en `app/Services/AI/` (OCR, Chatbot, Predicciones, Anomalías, Contenido, CAByS, Credit Scoring, `AiPiiRedactor`, `AiQuotaGuardService`) + Webhooks HMAC-SHA256 + GDPR / CNPT (5 años) / Auditoría + Observabilidad de colas (`/api/observabilidad/colas*`).

---

## 🎨 Estructura del Proyecto

```text
Senselab_Core_API/
├── app/
│   ├── Console/                     # Comandos Artisan personalizados (11)
│   │   └── Commands/
│   │       ├── QueueHealthCommand.php
│   │       ├── ReleaseExpiredSeatHoldsCommand.php
│   │       ├── SyncExchangeRateCommand.php
│   │       └── TenantMigrateAllCommand.php
│   ├── Http/
│   │   ├── Controllers/             # 111 archivos (100% delgados Regla 2)
│   │   │   ├── API/                 # 94 controladores REST (incl. API/AI/)
│   │   │   ├── Api/                 # 6 controladores (incl. Api/V1/AI/)
│   │   │   ├── Testing/             # 1 controlador Pact (solo APP_ENV=testing)
│   │   │   └── ...                  # 10 archivos en raíz (incl. Controller.php)
│   │   ├── Middleware/              # 13 middlewares (RBAC, tenancy, API key, métricas, Cloudflare)
│   │   ├── Requests/                # FormRequest validation (246)
│   │   ├── Resources/               # API Resources (81 — 0 N+1)
│   │   └── Schemas/                 # Schemas OpenAPI PHP 8 (34)
│   ├── Models/                      # Modelos Eloquent (110; 63 con BelongsToTenant)
│   ├── DTOs/                        # Data Transfer Objects activos (17)
│   ├── Services/                    # Servicios de negocio (136)
│   │   ├── Hacienda/                # Facturación electrónica v4.4 & XAdES-EPES
│   │   ├── AI/                      # Servicios de IA (12 + interfaz)
│   │   ├── Export/                  # Exportación de reportes
│   │   └── ...                      # Servicios ERP Core + Planilla CR + APIs Públicas CR
│   ├── Jobs/                        # Trabajos asíncronos (12, NotTenantAware, Redis Dual)
│   ├── Events/ & Listeners/         # 6 eventos de dominio + 2 listeners (Webhook & Octane reset)
│   ├── Exceptions/                  # 12 excepciones tipadas de dominio
│   ├── Policies/                    # Políticas de autorización RBAC (82 total)
│   ├── Support/                     # Utilidades core (AppVersion, Money\BcMath, etc.)
│   ├── Traits/                      # Comportamientos compartidos (8)
│   └── Observers/                   # Event observers (4)
├── bootstrap/
│   ├── app.php                      # Bootstrap de aplicación
│   └── providers.php
├── config/                          # Configuración (hacienda, multitenancy, octane, costa_rica_apis...)
├── database/
│   ├── migrations/                  # 129 migraciones reversibles multi-DB
│   ├── factories/                   # Model factories para testing (110/110 verificadas)
│   └── seeders/                     # Data seeders (75; MasterDataSeeder / DemoDataSeeder)
├── routes/
│   ├── api.php                      # Cargador de rutas API (773 rutas /api/*)
│   ├── api/                         # Rutas particionadas (19 archivos)
│   ├── web.php                      # Rutas web (incl. /pact/provider-states en testing)
│   └── console.php                  # Scheduler y comandos programados (onOneServer)
├── storage/
│   ├── logs/                        # Archivos de log
│   └── api-docs/                    # OpenAPI JSON generado (455 paths / 680 ops, 0 fantasma)
├── tests/                           # 214 archivos PHPUnit + Pact Contract + 5 scripts Load k6
│   ├── Feature/                     # 134 archivos
│   ├── Unit/                        # 79 archivos
│   ├── Architecture/                # 1 archivo (AntigravityRulesComplianceTest)
│   ├── Contract/                    # 7 archivos (Pact PHP)
│   └── Load/                        # 5 scripts k6
├── docker/                          # Nginx, PHP, MySQL, Redis Dual y Caddy (tunnel/production)
├── docs/                            # Documentación, auditorías, contratos TS y diagramas
├── kubernetes/                      # Manifiestos Kustomize v5.4.3 endurecidos
├── AGENTS.md                        # Reglas arquitectónicas obligatorias (1–4)
├── VERSION                          # SSOT de versionado SemVer (6.1.0)
├── composer.json                    # Dependencias PHP (^8.4, Laravel ^12.77)
├── package.json                     # Tooling Vite/Tailwind y contracts:generate (pnpm 9.15)
├── Dockerfile & Dockerfile.frankenphp
├── docker-compose.yml
├── Makefile
├── phpunit.xml / phpunit.mysql.xml / phpunit.pgsql.xml
├── phpstan.neon
├── pint.json
└── README.md
```

---

## 📐 Diagramas de Arquitectura

El proyecto incluye **8 diagramas Mermaid** que documentan visualmente la arquitectura, flujos y métricas del sistema:

| # | Diagrama | Descripción |
| --- | --- | --- |
| 01 | [Arquitectura Multi-Tenant](../diagrams/01-arquitectura-multi-tenant.md) | Topología completa: Nginx → Laravel → Landlord/Tenant DBs → Redis |
| 02 | [Flujo Facturación Electrónica](../diagrams/02-flujo-facturacion-electronica.md) | Secuencia XAdES-EPES completa con Hacienda |
| 03 | [Ciclo de Vida Dato IA](../diagrams/03-ciclo-vida-dato-ia.md) | Pipeline de 5 etapas de datos para IA |
| 04 | [Precisión Servicios IA](../diagrams/04-precision-servicios-ia.md) | Métricas de precisión por servicio |
| 05 | [ERD Módulo Contable](../diagrams/05-erd-modulo-contable.md) | Entidades: Empresa → CuentaContable → AsientoContable |
| 06 | [ERD Módulo Logística](../diagrams/06-erd-modulo-logistica.md) | Entidades: Ruta → HorarioRuta → BusUnidad → Venta |
| 07 | [Matriz RBAC Seguridad](../diagrams/07-matriz-rbac-seguridad.md) | 8 roles × 17 módulos + enforcement dual |
| 08 | [Benchmarks Redis](../diagrams/08-benchmarks-rendimiento-redis.md) | Comparativas de rendimiento + arquitectura cache |

> 📁 Ver índice completo en [docs/diagrams/README.md](../diagrams/README.md).
