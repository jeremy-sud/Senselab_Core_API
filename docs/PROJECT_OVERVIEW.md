# 🚀 Visión General, Características y Requisitos — Senselab Core API

> Documento complementario al [README principal](../README.md). Aquí se concentra la información detallada sobre la misión, capacidades, estado certificado (`v6.4.0`), stack tecnológico, requisitos del sistema, versiones soportadas y resumen del roadmap.

---

## 📋 Tabla de Contenidos

* [Acerca del Proyecto](#-acerca-del-proyecto)
* [Estado del Proyecto y Métricas Verificadas](#-estado-del-proyecto-y-métricas-verificadas)
* [Características Principales](#-características-principales)
* [Capacidades del Sistema](#-capacidades-del-sistema)
* [Stack Tecnológico](#-stack-tecnológico)
* [Requisitos del Sistema](#-requisitos-del-sistema)
* [Versiones Soportadas](#-versiones-soportadas)
* [Sobre Senselab](#-sobre-senselab)
* [Resumen del Roadmap](#-resumen-del-roadmap)

---

## 🚀 Acerca del Proyecto

**Senselab Core API** es un **sistema ERP empresarial completo** desarrollado por **Senselab** con Laravel 12 y tecnologías modernas, diseñado específicamente para empresas costarricenses que requieren soluciones tecnológicas robustas, escalables y seguras.

Este proyecto representa **más de 5 años de evolución** en sistemas empresariales, implementando las mejores prácticas de desarrollo, seguridad y escalabilidad. Es la base tecnológica para la transformación digital de empresas medianas y grandes en Costa Rica.

### 🎯 Misión del Proyecto

Proporcionar una plataforma ERP integral, moderna y asequible que permita a las empresas costarricenses:

* ✅ Cumplir con normativas locales (DGT, HACIENDA, CAJA)
* ✅ Optimizar procesos operacionales
* ✅ Mejorar toma de decisiones con IA y análisis de datos
* ✅ Escalar sin limitaciones técnicas
* ✅ Integrar fácilmente con otros sistemas

---

## 📊 Estado del Proyecto y Métricas Verificadas

<div align="center">
<img src="https://github.com/SenseLab-dev/Senselab_Core_API/actions/workflows/tests.yml/badge.svg" alt="Tests">
<img src="https://github.com/SenseLab-dev/Senselab_Core_API/actions/workflows/phpstan.yml/badge.svg" alt="PHPStan">
<img src="https://github.com/SenseLab-dev/Senselab_Core_API/actions/workflows/mutation-testing.yml/badge.svg" alt="Mutation Testing">
<img src="https://codecov.io/gh/SenseLab-dev/Senselab_Core_API/branch/main/graph/badge.svg" alt="Coverage">
<img src="https://img.shields.io/badge/PHPStan-level%208%20pure%20(0%20baseline)-brightgreen" alt="PHPStan Level 8 Pure">
<img src="https://img.shields.io/badge/strict__types-100%25-brightgreen" alt="strict_types 100%">
<img src="https://img.shields.io/badge/Pint-PSR--12%20(0%20issues)-brightgreen" alt="Pint PSR-12">
<img src="https://img.shields.io/badge/Infection%20MSI-86.73%25-brightgreen" alt="Infection MSI 86.73%">
<img src="https://img.shields.io/badge/Laravel-12.77%20%2B%20Octane-red" alt="Laravel 12.77 + Octane">
<img src="https://img.shields.io/badge/PHP-8.4%20FrankenPHP-blue" alt="PHP 8.4 FrankenPHP">
<img src="https://img.shields.io/badge/MySQL-8.0%20%2B%20PG%2016-336791" alt="MySQL 8.0 + PG 16">
<img src="https://img.shields.io/badge/version-6.4.0-brightgreen" alt="v6.4.0">
<img src="https://img.shields.io/badge/Security-0%20CVEs-brightgreen" alt="0 CVEs">
<img src="https://img.shields.io/badge/Tests-2075%20Passing-success" alt="2075 Passing">
<img src="https://img.shields.io/badge/OpenAPI%20PHP%208-464%20paths%20(0%20ghost)-teal" alt="OpenAPI 464 paths">
<img src="https://img.shields.io/badge/Hacienda%20v4.4-XSD%20%2B%20XAdES--EPES-teal" alt="Hacienda v4.4">
<img src="https://img.shields.io/badge/Multi--Tenant-62%2F62%20Certified-purple" alt="Multi-Tenant 62/62">
<img src="https://img.shields.io/badge/License-Apache--2.0-blue" alt="Apache-2.0">
</div>

**🔍 CERTIFICACIÓN `v6.4.0` (PARTE I `FASES 44–57` ✅ + PARTE II `FASES 58–64` ✅ + TOOLING `FASE 65` ✅ + PARTE III BLOQUE 9 `FASES 66–67` ✅):** Sobre la **[Auditoría Maestra Integral](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)**, el ciclo post-GA y la auditoría profunda de código `v6.3.0`, se completaron **23/30 fases del Roadmap Maestro** — ver **[ROADMAP.md](../ROADMAP.md)**, **[CHANGELOG.md](../CHANGELOG.md)** y **[ESTADO\_ACTUAL\_PROYECTO.md](../ESTADO_ACTUAL_PROYECTO.md)**.

**🛡️ Seguridad, Runtime & Calidad Certificada (`v6.4.0` — 30 de diciembre 2026):** **`0 CVEs activos`** (`composer audit --locked` + `pnpm audit`), `.github/secret_scanning.yml`, **`MensajeReceptor` DGT v4.4 (`05/06/07` XSD + XAdES-EPES)**, **Cierre Contable Anual + Revaluación NIC 21 + Replay de Contingencia + Sync CAByS**, **Nómina CR Completa (`Aguinaldo`, `Vacaciones`, `Liquidación`, Colilla PDF, `D-152`, Art. 34 LISR, INS y provisiones)**, **OpenTelemetry SDK `1.21` + OTLP/HTTP `1.8`**, **Archivado Frío Cifrado S3 (`ColdArchiveService`, CNPT 5 años)**, **PHPStan Nivel 8 Puro (`0` errores, `0` baseline)**, **`100%` `declare(strict_types=1);` (`947/947` en `app/`)**, **Laravel Pint PSR-12 `0` issues (`1,551` archivos)**, **`0` servicios `> 750 LOC`**, **0/79 API Resources con N+1**, **62/62 modelos `BelongsToTenant` fail-closed**, y licencia **Apache-2.0**.

### 📈 Estadísticas Verificadas en Código y Docker (`senselab_php` — `v6.4.0`)

* **✅ 112 Controladores** (`100` en `app/Http/Controllers/API/`, **`0` en `Api/`**, 100% delgados cumpliendo Regla 2 — blindado por `AntigravityRulesComplianceTest`)
* **✅ 82 Policies RBAC** (`81` políticas + `BasePolicy`, 100% registradas en `AuthServiceProvider`) + **391 permisos** canónicos (`{acción}-{módulo}`) en `PermisosSeeder` y **8 roles** segregados Plataforma vs. Tenant en `RolesSeeder`
* **✅ 782 Rutas API `/api/*`** (`788` rutas totales, `route:cache` OK, sin closures) particionadas en **19 archivos** (`routes/api/`)
* **✅ 109 Modelos Eloquent** (**`62` con `BelongsToTenant`** certificados `62/62` en SQLite y MySQL 8.0)
* **✅ 131 Migraciones** reversibles multi-DB (`MySQL 8.0`, `PostgreSQL 16`, `SQLite`) con `DECIMAL(18,2)` / `DECIMAL(18,4)`, FKs `ON DELETE RESTRICT` y soporte completo `MensajeReceptor` v4.4
* **✅ 173 Servicios** (**`0` servicios `> 750 LOC`** — ERP Core modular + IA Google Gemini + Hacienda FE v4.4 Sections & `MensajeReceptorBuilder` + `CierreContableAnualService` + `RevaluacionCambiariaService` + Planilla CR/SICERE/D-152 + APIs Públicas CR + `OpenTelemetryTracerService` + `ColdArchiveService` + `DeprecationTelemetryService` + `BcMath` + `SchemaColumnCache`) y **252 FormRequests**
* **✅ 79 API Resources (`0` N+1)**, **17 DTOs activos**, **34 Schemas OpenAPI**, **109 Factories (`109/109`)**, **75 Seeders**, **17 Comandos Artisan** (incl. `hacienda:replay-contingency`, `cr:sync-cabys`, `compliance:cold-archive`, `ops:verify-cutover-readiness`, `api:sunset-readiness`, `queue:health`) y **8 Traits**
* **✅ 228 Archivos PHPUnit** (`85` Unit + `142` Feature + `1` Architecture) + `7` Pact Contract + `6` scripts Load k6 — **`2,075` tests pasando (`8,924` aserciones, `33` skipped, `0` fallos, `0` deprecaciones)** en SQLite + **`124/124` (`1,191` aserciones)** en MySQL 8.0 real + Mutation Testing **`86.73% MSI`**
* **✅ PHPStan Nivel 8 Puro** (`0` supresiones comodín, `0` baseline, `reportUnmatchedIgnoredErrors: true`) — **`[OK] No errors`** en `947/947` archivos (`100%` `strict_types=1`) + formateador único **Laravel Pint** (PSR-12 `0` issues en `1,551` archivos)
* **✅ OpenAPI PHP 8 al 100% (0 Operaciones Fantasma)** (`darkaonline/l5-swagger 10.1.0`, `v6.4.0`, `0` `@OA\` legacy) + contratos TypeScript autogenerados ([senselab-api.types.d.ts](api/senselab-api.types.d.ts): **34 schemas / 464 paths / 689 operaciones**, verificado por `OpenApiRouterParityTest`)
* **✅ Facturación Electrónica v4.4 Completa** (9 XSD locales + firma XAdES-EPES `MH-DGT-RES-0027-2024` + `xmlseclibs 4.0.2` + tipos `01, 02, 03, 04, 08, 09, 10` + validación en vivo `/fe/ex` fail-closed)
* **✅ Planilla Regulatoria CR & SICERE (`v5.10.0`):** `parametros_planilla` versionada, `CostaRicaPayrollCalculatorService` 100% `bcmath` (CCSS `10.67%`/`26.67%`, INS, LISR Art. 33–34, aguinaldo, vacaciones, cesantía Art. 29) y exportación plana SICERE (`GET /api/planillas-ccss/{planillaCcss}/sicere`)
* **✅ Integraciones Públicas CR Resilientes (`v5.10.0`):** Ministerio de Hacienda, RECOPE, ARESEP (`parseFloat` decimal CR + auditoría exacta) y BCCR (`POST` sin credenciales en URL + `upsert()`), todas protegidas con `ExternalApiCircuitBreaker`
* **✅ Entorno Docker con Redis Dual** (`senselab_php` PHP `8.4.28`, `senselab_nginx`, `senselab_mysql` 8.0, `senselab_redis` cache + `senselab_redis_queue` colas AOF) + Caddy On-Demand TLS

### 🤖 Funcionalidades IA Implementadas (Google Gemini)

> *Aclaración:* Los endpoints `/api/ai/*` utilizan **Google Gemini** (`GeminiService`, con fallback opcional OpenAI). **Eón** es únicamente un proyecto IoT de Senselab y no cumple ninguna función en la API ni en el ERP.

* ✅ **OCR de Facturas** - Escaneo automático con Gemini Vision (92% precisión)
* ✅ **Chatbot ERP** - Asistente virtual con consultas en lenguaje natural
* ✅ **Predicciones de Inventario** - Análisis de demanda y alertas automáticas de stock
* ✅ **Detección de Anomalías** - Fraudes, errores contables, transacciones sospechosas (95% precisión)
* ✅ **Generación de Contenido** - Emails de cobro, agradecimiento, reportes automáticos
* ✅ **Clasificación CABYS** - Códigos tributarios automáticos para Costa Rica (98% precisión)
* ✅ **Credit Scoring** - Calificación de riesgo crediticio de clientes (0-100 basado en histórico)
* ✅ **Análisis Financiero** - Ratios, tendencias y proyecciones automáticas
* ✅ **Optimización de Rutas** - Para módulo de transporte (en evolución)
* ✅ **Recomendaciones Inteligentes** - Sugerencias de productos y clientes

> 📘 Ver guía detallada de IA en [guides/AI\_QUICKSTART.md](guides/AI_QUICKSTART.md) e [IA\_FUNCIONALIDADES.md](IA_FUNCIONALIDADES.md).

---

## ✨ Características Principales

### 🔐 Autenticación y Autorización Avanzada

* ✅ **Laravel Sanctum (`4.3`) + Socialite (`5.27`)** para autenticación API por tokens Bearer y SSO
* ✅ **Autenticación B2B (`X-API-Key`)** mediante llaves `sl_live_` / `sl_sandbox_` hasheadas con SHA-256 (`AuthenticateApiKey`)
* ✅ **Sistema RBAC** (Role-Based Access Control) con **391 permisos canónicos** (`{acción}-{módulo}` en `PermisosSeeder`) y **82 Policies** registradas en `AuthServiceProvider`
* ✅ **8 Roles predefinidos** en `RolesSeeder` con permisos configurables:
  * 🛡️ Super Administrador (acceso total multi-tenant y plataforma)
  * 👑 Administrador (acceso total operativo)
  * 💼 Gerente (gestión operacional)
  * 📊 Contador (contabilidad y declaraciones)
  * 🛍️ Vendedor (ventas y clientes)
  * 📦 Comprador (compras y proveedores)
  * 🏭 Bodeguero (inventario y almacenes)
  * 👤 Usuario (acceso básico)
* ✅ **Middleware `CheckPermission` (`permission:`) + Policies** para protección en doble capa
* ✅ **Métodos helper** en modelo `Usuario` para validaciones RBAC
* ✅ **Soporte para múltiples tokens** por usuario
* ✅ **Rate limiting** granular por usuario, IP y tipo de operación

### 💰 Facturación Electrónica Completa

* ✅ **Emisión de comprobantes electrónicos** según normativa DGT v4.4
* ✅ **Generación automática de claves** numéricas de 50 caracteres (validadas)
* ✅ **Construcción de XML** v4.4 (facturas, tiquetes, notas crédito/débito, FEC, FEE, REP)
* ✅ **Firma digital XAdES-EPES** con certificados `.p12` nativo
* ✅ **Integración completa con Hacienda** (OAuth 2.0 + Rate limiting)
* ✅ **Procesamiento asíncrono** con Laravel Queue (envío + consulta + respuesta)
* ✅ **7+ endpoints REST API** completos (CRUD + download XML + reenviar + anular + estadísticas)
* ✅ **Ambientes configurables**: Sandbox (ATV) y Producción
* ✅ **Recepción de comprobantes** electrónicos de proveedores
* ✅ **Gestión de consecutivos** automática y segura
* ✅ **Integración con códigos CAByS** (Clasificación de Actividades Económicas)
* ✅ **Soporte para tipos**: `01` (Factura), `02` (Nota Débito), `03` (Nota Crédito), `04` (Tiquete), `08` (FEC), `09` (FEE), `10` (REP)
* ✅ **Retry automático** con backoff exponencial
* ✅ **Estado de sincronización** en tiempo real
* 📘 **Guías completas**: [FACTURACION\_ELECTRONICA\_SETUP.md](hacienda/FACTURACION_ELECTRONICA_SETUP.md) | [FACTURACION\_ELECTRONICA\_API.md](hacienda/FACTURACION_ELECTRONICA_API.md)

### 📦 Gestión de Inventario Inteligente

* ✅ **Control multi-almacén** con soporte para ilimitados almacenes
* ✅ **Seguimiento de stock** en tiempo real (actualización instantánea)
* ✅ **Gestión de entradas y salidas** de inventario con auditoría
* ✅ **Transferencias entre almacenes** con validación de stock
* ✅ **Kardex detallado** por producto con histórico completo
* ✅ **Clasificación de productos** (categorías, códigos internos)
* ✅ **Alertas automáticas** cuando stock llega a mínimo
* ✅ **Predicción de demanda** con IA
* ✅ **Soporte para variantes** y atributos de productos
* ✅ **Costo promedio** ponderado (`bcmath`) y valuación FIFO

### 📊 Contabilidad Profesional

* ✅ **Plan de cuentas configurable** (5 dígitos según normativa costarricense)
* ✅ **Asientos contables** automáticos y manuales (inmutables con reversión)
* ✅ **Cuentas por cobrar** con seguimiento automático
* ✅ **Cuentas por pagar** con gestión de vencimientos
* ✅ **Caja chica** con control y reembolsos
* ✅ **Reportes financieros** (Estado de Resultados, Balance General, Flujo de Caja, D-104/D-151)
* ✅ **Cierre contable** automático y auditable
* ✅ **Pistas de auditoría** completas en cada asiento
* ✅ **Soporte multi-moneda** (colones, dólares, etc.)
* ✅ **Integración con facturación** (asientos automáticos)

### 👥 Recursos Humanos y Nómina

* ✅ **Gestión de empleados** completa con expediente y documentos
* ✅ **Cálculo de nómina** automático y flexible (CCSS/INS/LISR en `bcmath`)
* ✅ **Deducciones y bonificaciones** configurables
* ✅ **Periodos de pago** personalizables
* ✅ **Integración con CAJA / SICERE** (Costa Rica)
* ✅ **Liquidación de empleados** automática (aguinaldo, vacaciones, cesantía Art. 29)
* ✅ **Reportes de nómina** detallados
* ✅ **Gestión de incapacidades** y ausencias
* ✅ **Historial laboral** completo del empleado

### 🚌 Gestión de Transporte (Especializado)

* ✅ **Gestión de rutas y horarios**
* ✅ **Control de flota de buses**
* ✅ **Asignación de unidades**
* ✅ **Ventas de boletos** y reservas temporales integradas
* ✅ **Reportes de ocupación** y auditoría tarifaria ARESEP

### 🏢 Multi-Tenancy Avanzada

* ✅ **Soporte para múltiples empresas** en una sola instalación (`spatie/laravel-multitenancy ^4.0`)
* ✅ **Aislamiento de datos por empresa** con esquema compartido (`empresa_id` + trait `BelongsToTenant` fail-closed en **63 modelos** certificados)
* ✅ **Configuraciones y dominios independientes** por empresa (`TenantDomain`, On-Demand TLS Caddy)
* ✅ **Identificación flexible** vía headers (`X-Empresa-Id`, `X-Tenant-Id`, `X-Tenant`, `X-Senselab-Tenant-Id`) o subdominio (`HeaderSubdomainTenantFinder`)
* ✅ **Soporte opcional multi-BD** configurable mediante tasks en [config/multitenancy.php](../config/multitenancy.php) y comando `tenant:migrate-all`
* 📘 Guía de multi-tenancy: [MULTI\_TENANCY.md](guides/MULTI_TENANCY.md)

### 🇨🇷 Integraciones Públicas de Costa Rica (`v5.5+`)

* ✅ **Ministerio de Hacienda:** Consulta de contribuyentes (`/fe/ae`), exoneraciones (`/fe/ex`), tipo de cambio USD/EUR (`/indicadores/tc`), catálogo CAByS en vivo (`/fe/cabys`), MAG (`/fe/agropecuario`) e INCOPESCA (`/fe/pesca`)
* ✅ **RECOPE:** Precios oficiales de combustibles en CRC/L + estimador de costo de rutas con aritmética `bcmath`
* ✅ **ARESEP:** Pliego tarifario de transporte público, paradas georreferenciadas y auditoría de tarifas por ruta
* ✅ **BCCR:** Series históricas multi-indicador (`wsindicadoreseconomicos.asmx`) y sincronización automática diaria (`cr:sync-exchange-rate`)

### 🤖 Inteligencia Artificial Integrada

* ✅ **12 Servicios concretos de IA** (`+ AIServiceInterface`) con `AiPiiRedactor` y `AiQuotaGuardService`
* ✅ **38 Endpoints IA** bajo `/api/ai/`
* ✅ **Google Gemini** (capa gratuita + estable)
* ✅ **OpenAI GPT-4** como fallback
* ✅ **Procesamiento de imágenes** (OCR de facturas)
* ✅ **Análisis de texto** (clasificación, resumen)
* ✅ **Predicciones numéricas** (demanda, riesgo)
* ✅ **Cache inteligente** y **Rate limiting** para servicios de IA

---

## 🎯 Capacidades del Sistema

Este ERP proporciona gestión integral de:

* **Autenticación y Autorización** (Laravel Sanctum + Socialite + Apple RS256 + MFA + B2B `X-API-Key` + RBAC con **391 permisos** y **82 Policies**)
* **Facturación Electrónica** (integración DGT/Hacienda Costa Rica v4.4 con firma XAdES-EPES)
* **Integraciones Públicas CR** (Hacienda, RECOPE, ARESEP, BCCR)
* **Inventario Multi-Almacén y Compras B2B** (control en tiempo real, kardex y órdenes de compra)
* **Contabilidad y Fiscal** (plan de cuentas, asientos, conciliación bancaria SINPE/ACH, reportes D-104/D-151)
* **Recursos Humanos y Nómina** (gestión completa de empleados, períodos, planillas CCSS/LISR y exportación SICERE)
* **Gestión de Transporte y Reservas** (flota, rutas, horarios, tiquetes y auditoría ARESEP)
* **Inteligencia Artificial (Google Gemini)** (servicios especializados con Google Gemini y fallback opcional OpenAI)
* **Multi-Tenancy SaaS** (aislamiento por empresa, portal de tenants, dominios personalizados y facturación Stripe)

El sistema está diseñado siguiendo arquitectura **Service Layer**, estándares PSR-12 y reglas de ingeniería documentadas en [AGENTS.md](../AGENTS.md).

---

## 📚 Stack Tecnológico

### Backend

* [**Laravel 12.77**](https://laravel.com) — Framework PHP moderno (`^12.77`)
* **PHP 8.4+** — Lenguaje de programación (`8.4.28` en contenedor Docker `senselab_php`, `100%` `strict_types=1`)
* **MySQL 8.0+** — Base de datos principal (con migraciones compatibles también con PostgreSQL 16 y SQLite para testing)
* **Redis 7.0+** — Cache distribuido, sesiones y colas de trabajo (Redis Dual: `senselab_redis` + `senselab_redis_queue` AOF)

### Frontend & Tooling JS

* **Vite 7.3** (`laravel-vite-plugin ^2.1`) — Build tool y compilación de assets
* **Tailwind CSS 4.3** (`@tailwindcss/vite`) — Utilidades de estilo
* **Axios 1.21** — Cliente HTTP
* **pnpm 9.15+** — Gestor de paquetes con verificación estricta de integridad (`.npmrc`) y generador de contratos TypeScript (`pnpm run contracts:generate`)

### DevOps & Infrastructure

* **Docker & Docker Compose** — Containerización (`senselab_php`, `senselab_nginx`, `senselab_mysql`, `senselab_redis`, `senselab_redis_queue`, `queue`, `scheduler`)
* **Nginx / Caddy** — Proxy inverso, compresión Gzip y On-Demand TLS (`docker/caddy/`)
* **FrankenPHP** — Runtime alternativo worker mode con Octane (`Dockerfile.frankenphp`)
* **GitHub Actions** — 9 workflows CI/CD automatizados (`.github/workflows/`)
* **Kubernetes** — Manifiestos endurecidos con Kustomize v5.4.3 (`kubernetes/`)

### Testing & Quality

* **PHPUnit 11.5** — Suite de 214 archivos (`2,014` tests pasando en SQLite + matriz MySQL 8.0 / PG 16)
* **PHPStan 2.2 + Larastan 3.10** — Análisis estático de código (Nivel 8 Puro, `0` comodines, `0` baseline)
* **Laravel Pint 1.33** — Formateo automático PSR-12 (`pint.json`, `0` issues)
* **Pact PHP 10.2** — Contract testing consumidor/proveedor (`ext-ffi`)
* **Infection PHP 0.32** — Mutation testing (`86.73% MSI`)
* **k6** — Scripts de pruebas de carga (`tests/Load/`)

### Librerías Principales (`composer.json`)

* [**Laravel Octane 2.28**](https://laravel.com/docs/12.x/octane) + **FrankenPHP 1.14** — Runtime HTTP worker mode con limpieza multi-tenant (`ADR-003`)
* [**Spatie Laravel Multitenancy 4.x**](https://github.com/spatie/laravel-multitenancy) — Multi-tenancy flexible
* [**Laravel Sanctum 4.3**](https://laravel.com/docs/12.x/sanctum) — Autenticación API por tokens
* [**Laravel Socialite 5.27**](https://laravel.com/docs/12.x/socialite) — Autenticación SSO / OAuth
* [**DarkaOnLine L5-Swagger 10.1**](https://github.com/DarkaOnLine/L5-Swagger) (`zircote/swagger-php 6.x`) — Documentación OpenAPI PHP 8 Attributes
* [**XMLSecLibs 4.0**](https://github.com/robrichards/xmlseclibs) — Firma y verificación XMLDSig / XAdES-EPES endurecida
* [**Barryvdh Laravel DomPDF 3.1**](https://github.com/barryvdh/laravel-dompdf) — Generación de reportes y comprobantes PDF
* [**PhpSpreadsheet 5.10**](https://github.com/PHPOffice/PhpSpreadsheet) — Exportación/importación Excel y CSV
* [**Stripe PHP 20.x**](https://github.com/stripe/stripe-php) — Facturación SaaS y webhooks firmados
* [**Google Gemini API / OpenAI**](https://ai.google.dev) — Inteligencia Artificial del ERP (Senselab AI)
* [**Sentry Laravel 4.27**](https://sentry.io) — Monitoreo de errores y trazabilidad

---

## 💻 Requisitos del Sistema

### Requisitos Mínimos

* **PHP**: >= 8.4 (`^8.4`)
* **Composer**: >= 2.5
* **Node.js**: >= 20.0.0 (20.x o 22.x LTS recomendado)
* **PNPM**: >= 9.0.0 (`pnpm@9.15.0` requerido en `package.json` y `.npmrc`)
* **MySQL**: >= 8.0 o **MariaDB**: >= 10.6
* **Redis** (recomendado para producción): >= 7.0

### Extensiones PHP Obligatorias

```text
- OpenSSL              (criptografía)
- PDO                  (base de datos)
- Mbstring             (strings multibyte)
- Tokenizer            (parsing PHP)
- XML                  (procesamiento XML)
- Ctype                (clasificación de caracteres)
- JSON                 (soporte JSON)
- BCMath               (matemática arbitraria)
- Fileinfo             (tipo de archivos)
```

### Extensiones PHP Recomendadas

```text
- GD o Imagick         (procesamiento de imágenes)
- Intl                 (internacionalización)
- xdebug               (debugging - solo desarrollo)
- APCu                 (caché de opcode)
```

### Requisitos de Sistema Operativo

| OS | Versión | Estado |
| --- | --- | --- |
| **Ubuntu** | 20.04 LTS, 22.04 LTS, 24.04 LTS | ✅ Recomendado |
| **Debian** | 11, 12 | ✅ Soportado |
| **CentOS/RHEL** | 8, 9 | ✅ Soportado |
| **macOS** | 12+, Apple Silicon | ✅ Soportado |
| **Windows** | 10/11 + WSL2 | ✅ Con Docker |

### Requisitos de Hardware

**Desarrollo Local:**

* CPU: 2+ cores
* RAM: 4GB mínimo, 8GB recomendado
* Disco: 5GB disponibles

**Staging/Producción:**

* CPU: 4+ cores
* RAM: 16GB mínimo, 32GB+ recomendado
* Disco: 50GB+ SSD (según volumen de datos)
* Ancho de banda: 10Mbps+

### Requisitos de Red

* Puerto `80`/`443` (HTTP/HTTPS) — API
* Puerto `3306` (MySQL) — Base de datos
* Puerto `6379` (Redis) — Cache
* Puerto `8025` (Mailhog — solo desarrollo)

---

## 🔄 Versiones Soportadas

### Ciclo de Vida

| Versión | Rama / Plan | Status | Lanzamiento | Soporte |
| --- | --- | --- | --- | --- |
| **6.1.0** | `main` / activa | 🟢 Certificada Enterprise (0 CVEs · PHPStan L8 Puro · 86.73% MSI) | Dic 2026 | Soporte activo LTS y parches |
| **6.0.0 GA** | `v6.0.0` | 🟡 Superada | Dic 2026 | Actualizar a `6.1.0` |
| **5.10.0** | `release/v5.10.0` | 🟡 Superada | Dic 2026 | Actualizar a `6.1.0` |
| **5.0–5.9** | `v5.x` | 🟡 Superada | Abr–Dic 2026 | Actualizar a `6.1.0` |
| **4.x** | `v4.x` | 🔴 EOL | Mar 2026 | Finalizado |
| **1.x–3.x** | `v1–v3` | 🔴 EOL | Ene–Mar 2026 | Finalizado |

### Compatibilidad de Navegadores

Para acceso a Swagger UI y dashboards:

| Navegador | Versión | Estado |
| --- | --- | --- |
| Chrome | 120+ | ✅ Full support |
| Firefox | 121+ | ✅ Full support |
| Safari | 17+ | ✅ Full support |
| Edge | 120+ | ✅ Full support |

### Compatibilidad de Herramientas

* **Laravel**: `12.77+` (`^12.77`)
* **PHP**: `8.4+` (`8.4.28` en Docker `senselab_php`)
* **MySQL**: `8.0+` (`8.4` recomendado como motor principal)
* **PostgreSQL**: Migraciones compatibles multi-DB con matriz CI dedicada sobre PostgreSQL 16 (`phpunit.pgsql.xml`)
* **SQLite**: Soportado para ejecución rápida de tests locales

---

## 🏢 Sobre Senselab

En SenseLab no vendemos software a la fuerza. Escuchamos, exploramos y luego construimos con sentido. Si busca un aliado tecnológico que entienda tanto de servidores como de píxeles, de bases de datos como de narrativa interactiva, hablemos.

**"No hacemos cualquier cosa. Hacemos cosas con sentido."** — _SenseLab, tecnología versátil con alma costarricense._

**Nuestros Servicios:**

* ✨ Soluciones Tecnológicas Empresariales
* 💻 Desarrollo de Software (ERP, CRM, Sistemas a Medida)
* 🎨 Diseño Web Profesional
* 🖼️ Diseño Gráfico Corporativo

---

## 🧭 Resumen del Roadmap

> **Roadmap Maestro `v5.7.0 → v6.1.0+`** basado en la **[Auditoría Maestra Integral (2026-12-09)](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)**.  
> Ver detalle completo en **[ROADMAP.md](../ROADMAP.md)** y plan ejecutable en **[PLAN\_IMPLEMENTACION\_MAESTRO\_2026-12-11.md](PLAN_IMPLEMENTACION_MAESTRO_2026-12-11.md)**.  
> El historial de Fases 1–43 se conserva en **[ROADMAP\_LEGACY\_V1\_V5\_2026-12-09.md](archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md)**.

### ✅ Hitos Completados (`v5.7.0 – v6.1.0`)

* [x] **Release `v5.7.0` (`FASES 44–46`):** Contención de seguridad P0 (Apple JWT RS256, OAuth opaco + MFA, segregación RBAC Plataforma vs. Tenant, SSRF IPv4/IPv6 cero-bypass), aislamiento multi-tenant fail-closed (`BelongsToTenant`), Supply Chain `0 CVEs` y saneamiento Docker/CI.
* [x] **Release `v5.8.0` (`FASES 47–50`):** Hacienda v4.4 real (9 XSD locales + XAdES-EPES + clave 50 dígitos `506`), precisión financiera CRC `DECIMAL(18,2)` + `ON DELETE RESTRICT`, integridad contable inmutable (`reversar`), CxC/CxP, D-104/D-151, conciliación bancaria aislada e inventario/ventas atómicos.
* [x] **Release `v5.9.0` (`FASES 51–54`):** Colas `NotTenantAware` + Redis Dual (`redis-cache`/`redis-queue`), OpenAPI 0-Ghost (`OpenApiRouterParityTest`) + ADR-002, cierre real 100% Regla 2 + RBAC canónico (`391` permisos) + IA segura (`AiPiiRedactor`/`AiQuotaGuardService`), GDPR vs. CNPT (5 años) y telemetría real W3C.
* [x] **Release `v5.10.0` (`FASES 55–56`):** PHPStan Nivel 8 Honesto (`0` comodines), matriz CI MySQL 8.0 / PostgreSQL 16 + Pint único, `63/63` modelos `BelongsToTenant`, motor regulatorio Planilla CR CCSS/LISR/SICERE en `bcmath`, Transporte blindado (Nota de Crédito FE tipo `03` real) y Circuit Breaker en APIs públicas CR.
* [x] **Release `v6.0.0 GA` (`FASE 57`):** FrankenPHP + `laravel/octane`, manifiestos Kubernetes endurecidos (Kustomize `v5.4.3`), `0/81` API Resources con N+1, `vendor/` des-rastreado en Git, `.env.example` al `100%`, SSOT de versionado SemVer (`VERSION` + `AppVersion` + `X-API-Version` + `make version-check`) y acta Go/No-Go (`9.6/10`).
* [x] **Release `v6.1.0` (`FASES 58–60`):** Erradicación total de deuda estática (`phpstan-baseline.neon` `3,034 → 0`), `100%` `strict_types=1`, Laravel Pint PSR-12 `0` issues, Mutation Testing `86.73% MSI`, `110/110` factories, `0 CVEs` y migración de licencia del código fuente a `Apache-2.0`.

### Votación Comunitaria

¿Qué feature quieres que sea prioridad? Vota aquí: [GitHub Discussions](https://github.com/SenseLab-dev/Senselab_Core_API/discussions)
