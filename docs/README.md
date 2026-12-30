# 📚 Documentación del Proyecto Senselab Core API

**Última actualización:** 30 de Diciembre 2026 — `v6.4.0` (`0 CVEs` · `MensajeReceptor` DGT v4.4 · Cierre Anual & NIC 21 · Nómina CR / D-152 / Colilla PDF · OpenTelemetry OTLP/HTTP · Cold Archive S3 CNPT · PHPStan L8 Puro `0` baseline · `0` servicios `> 750 LOC`)

![PHPStan Level 8](../.gitbook/assets/phpstan-level8.svg) ![Audit Score 9.2/10](../.gitbook/assets/audit-score-9.2.svg) ![Hacienda v4.4 Compliance](../.gitbook/assets/hacienda-v44-compliance.svg) ![AI Services](../.gitbook/assets/ai-services-10.svg) ![Multi-Tenant](../.gitbook/assets/multi-tenant-spatie.svg)

Este directorio contiene toda la documentación organizada del proyecto.

## 📁 Estructura

```
docs/
├── api/           # Documentación de la API y contratos TypeScript (senselab-api.types.d.ts)
├── architecture/  # ADRs arquitectónicos vigentes (ADR-002 versionado /api/*, ADR-003 runtime/colas/FASE 22)
├── archive/       # Documentación histórica (fases completadas, sprints, sesiones)
├── database/      # Configuración y esquema de base de datos
├── diagrams/      # 📊 Diagramas de arquitectura, ERDs, flujos, benchmarks (Mermaid)
├── guides/        # Guías de instalación, docker, testing, rutina diaria, refactorización
├── hacienda/      # Integración con Ministerio de Hacienda CR (normativa + diagramas)
├── images/badges/ # 🏆 Badges SVG de auditoría y métricas
├── sprints/       # Documentación de sprints y resúmenes ejecutivos
├── examples.http  # Ejemplos REST Client para probar endpoints
└── *.md           # Documentos de referencia activa
```

## 📖 Documentos Principales

| Archivo | Descripción |
| --- | --- |
| [README.md](../README.md) | Punto de entrada conciso y guía de inicio rápido para nuevos desarrolladores (`v6.4.0`) |
| [PROJECT\_OVERVIEW.md](PROJECT_OVERVIEW.md) | Visión general completa, características, métricas verificadas, stack, requisitos y versiones soportadas |
| [architecture/OVERVIEW.md](architecture/OVERVIEW.md) | Arquitectura Service Layer, convenciones de BD, los 10 módulos del sistema y árbol del repositorio |
| [ROADMAP.md](../ROADMAP.md) | Roadmap Maestro `v5.7.0 → v7.0.0` (`v6.4.0` actual — 23/30 fases completadas) |
| [ESTADO\_ACTUAL\_PROYECTO.md](../ESTADO_ACTUAL_PROYECTO.md) | Estado actual con métricas verificadas en código y Docker (`v6.4.0`) |
| [CHANGELOG.md](../CHANGELOG.md) | Historial de cambios por versión (`v6.4.0` actual) |
| [SECURITY.md](../SECURITY.md) | Políticas de seguridad, hardening y remediaciones Dependabot (`0 CVEs`) |
| [SUMMARY.md](../SUMMARY.md) | Tabla de contenidos completa para navegación / GitBook |

## 📘 Curso y Glosario

| Archivo | Descripción |
| --- | --- |
| [Curso Completo: De Cero a Experto](curso_completo_senselab_core_api.md) | Curso autodidacta integral — arquitectura, módulos, seguridad, testing, despliegue, IA, facturación electrónica y roadmap |
| [Glosario Completo de Terminología](GLOSARIO_COMPLETO_SENSELAB_CORE_API.md) | Referencia exhaustiva (`v6.0.0 GA`): 110 modelos, 136 servicios, 17 DTOs activos, 10 traits, FrankenPHP/Octane, Hacienda v4.4, Planilla CCSS, IA, ADR-002 y ADR-003 |

## 📐 Diagramas de Arquitectura

| Diagrama | Tipo | Audiencia |
| --- | --- | --- |
| [Arquitectura Multi-Tenant](diagrams/01-arquitectura-multi-tenant.md) | Topología | Desarrolladores, DevOps |
| [Flujo Facturación Electrónica](diagrams/02-flujo-facturacion-electronica.md) | Secuencia | Desarrolladores, QA |
| [Ciclo de Vida del Dato con IA](diagrams/03-ciclo-vida-dato-ia.md) | Flujo | Ejecutivos, Ventas |
| [Precisión de Servicios IA](diagrams/04-precision-servicios-ia.md) | Gráficos | Ejecutivos, Ventas |
| [ERD Módulo Contable](diagrams/05-erd-modulo-contable.md) | ERD | Desarrolladores |
| [ERD Módulo Logística](diagrams/06-erd-modulo-logistica.md) | ERD | Desarrolladores |
| [Matriz RBAC Seguridad](diagrams/07-matriz-rbac-seguridad.md) | Tabla + Grafo | Admins, Seguridad |
| [Benchmarks Rendimiento Redis](diagrams/08-benchmarks-rendimiento-redis.md) | XY Chart | Ventas, DevOps |

> Ver el [índice completo de diagramas](diagrams/README.md) con resumen ejecutivo y badges.

## 📄 Documentos de Referencia Activa (este directorio)

| Archivo | Descripción |
| --- | --- |
| [AUDITORIA\_MAESTRA\_INTEGRAL\_2026-12-09.md](AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md) | 🛡️ Auditoría forense integral de caja blanca (74 grupos / 118 hallazgos, nota `5.4/10` pre-remediación) |
| [CERTIFICACION\_V6\_GA\_GO\_NOGO.md](CERTIFICACION_V6_GA_GO_NOGO.md) | 🏆 Acta de Certificación `v6.0.0 GA` — 100% Checklist Go/No-Go verificado (`9.6/10`) |
| [PLAN\_IMPLEMENTACION\_MAESTRO\_2026-12-11.md](PLAN_IMPLEMENTACION_MAESTRO_2026-12-11.md) | 🧭 Plan maestro de ejecución detallado para Fases 44–57 (`FASES 44–57 ✅` completadas) |
| [architecture/ADR-002-api-versioning-canonical-strategy.md](architecture/ADR-002-api-versioning-canonical-strategy.md) | 🏛️ ADR-002: Estrategia canónica de versionado HTTP `/api/*` + `SunsetMonitorMiddleware` |
| [architecture/ADR-003-runtime-queues-scalability-v6.md](architecture/ADR-003-runtime-queues-scalability-v6.md) | 🏛️ ADR-003: Runtime FrankenPHP/Octane, Observabilidad de Colas, Read Replicas `sticky` y cierre FASE 22 |
| [INDICE\_AUDITORIAS.md](INDICE_AUDITORIAS.md) | 📚 Índice cronológico y comparativa histórica de todas las auditorías (hasta `v6.0.0 GA`) |
| [archive/ROADMAP\_LEGACY\_V1\_V5\_2026-12-09.md](archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md) | 📦 Roadmap histórico `v1–v5` (Fases 1–43 archivadas como documentación secundaria) |
| [IA\_FUNCIONALIDADES.md](IA_FUNCIONALIDADES.md) | Módulo de Inteligencia Artificial (`12` servicios concretos + interfaz, `7` controllers, `38` endpoints, PII redactor y quota guard) |
| [VALORACION\_COMERCIAL\_Y\_PRICING.md](VALORACION_COMERCIAL_Y_PRICING.md) | 💰 Valoración comercial, estudio de mercado y estrategia de pricing (4 tiers) |
| [KNOWN\_WARNINGS.md](KNOWN_WARNINGS.md) | Warnings conocidos y aceptados (PHPStan L8 Honesto / SonarQube `6.0.0` / PHPUnit 12) |
| [PENDIENTES\_PROYECTO.md](PENDIENTES_PROYECTO.md) | Registro vivo de cierre 100% del Roadmap Maestro (`v6.0.0 GA`) e historial resuelto |
| [MAPA\_ESTRUCTURAL\_API.txt](MAPA_ESTRUCTURAL_API.txt) | Mapa estructural de la arquitectura |
| [api/senselab-api.types.d.ts](api/senselab-api.types.d.ts) | Contratos TypeScript autogenerados (`34` schemas / `455` paths / `680` operaciones · `v6.0.0` 0-Ghost) |
| [guides/rutina-diaria-ecosistema.md](guides/rutina-diaria-ecosistema.md) | Rutina diaria de verificación y sincronización del ecosistema Senselab |
| [examples.http](examples.http) | Ejemplos REST Client para probar endpoints |

## 📊 Estado Actual Verificado (15 de Diciembre 2026 — `v6.0.0 GA`)

| Métrica | Valor Verificado |
| --- | --- |
| **Controladores API** | **111** archivos (`94` en `API/`, `6` en `Api/`, `1` en `Testing/`, `10` raíz incl. `Controller.php`) |
| **Modelos Eloquent** | **110** (`63` con `BelongsToTenant`, `76` `HasCustomSoftDeletes`, `63` `HasAuditFields`, `60` `HasActiveScope`, `3` `SoftDeletes` estándar) |
| **Servicios** | **136** (`12` servicios IA + interfaz, Hacienda FE v4.4, Planilla CCSS/Renta CR, APIs Públicas CR, ERP Core) |
| **FormRequests / API Resources / DTOs** | **246** FormRequests · **81** API Resources (`0` N+1) · **17** DTOs activos |
| **Policies RBAC / Permisos** | **82** Policies (`81` + `BasePolicy`) · **391** permisos canónicos (`PermisosSeeder::TOTAL_PERMISOS`) · **8** roles |
| **Migraciones / Factories / Seeders** | **129** migraciones (MySQL/PostgreSQL/SQLite reversibles) · **109** factories · **75** seeders |
| **Tests (`senselab_php` + MySQL 8.0)** | **207** archivos PHPUnit (`73` Unit + `133` Feature + `1` Architecture) + `7` Pact Contract + `5` k6 Load → **`1,971` passed (`7,912+` assertions), `35` skipped, `0` failed, `0` deprecations** (SQLite) + verificación real en **MySQL 8.0** |
| **PHPStan & Formato** | **Level 8 Honesto** (`0` comodines, `reportUnmatchedIgnoredErrors: true`, `898` archivos, `0` errores, `baseline = 3,034`) · **Laravel Pint `1.33`** (`pint.json`) |
| **Runtime & Kubernetes** | **FrankenPHP `v1.14` + `laravel/octane v2.28`** no-root (`ResetSenselabRequestState`) · **Kubernetes** validado con Kustomize v5.4.3 (`ExternalSecret`, `PDB`, `NetworkPolicy`, `queue:health`, Backup CronJob) |
| **Seguridad Supply Chain & Git** | `composer audit --locked` = **0 CVEs** · `pnpm audit` = **0 CVEs** · `git ls-files vendor/` = **`0`** · `.env.example` = **`312/312`** |
| **OpenAPI / Contratos TS** | `darkaonline/l5-swagger 10.1.0` (`v6.0.0`, 100% PHP 8 `#[OA\*]`) — **34 schemas / 455 paths / 680 operaciones** (`0` ghost ops, `OpenApiRouterParityTest`) |
| **Hacienda v4.4 + Planilla + APIs CR** | XAdES-EPES (`xmlseclibs 4.0.2`, `proc_open` `pass:fd`, 9 XSD) + Planilla CCSS/Renta/SICERE (`ParametroPlanilla`) + Hacienda/RECOPE/ARESEP/BCCR (`ExternalApiCircuitBreaker`) |
| **Rutas API** | **19** archivos en `routes/api/` (**773 rutas `/api/*`**, `779` totales, `route:cache` OK, `0` closures) |
| **Roadmap Maestro** | 🏆 **14/14 Fases Completadas (`FASES 44–57`, `v6.0.0 GA`)** — ver [CERTIFICACION\_V6\_GA\_GO\_NOGO.md](CERTIFICACION_V6_GA_GO_NOGO.md) |

## 🚀 Guías Rápidas

### Instalación

* [Setup & API Quickstart](guides/SETUP_AND_API_QUICKSTART.md) - Instalación Docker/manual, configuración, credenciales, cURL y referencia rápida API/Swagger
* [Installation Guide](guides/INSTALLATION_GUIDE.md) - Instalación completa paso a paso
* [Docker Guide](guides/DOCKER_GUIDE.md) - Configuración Docker
* [Docker Quickstart](guides/DOCKER_QUICKSTART.md) - Inicio rápido con Docker
* [Instalación Docker Resumen](guides/INSTALACION_DOCKER_RESUMEN.md) - Resumen rápido

### Desarrollo

* [Mejores Prácticas, Contribución y Comunidad](guides/BEST_PRACTICES_AND_COMMUNITY.md) - Estándares PSR-12, Conventional Commits, PRs, licencia, soporte y equipo
* [Troubleshooting y FAQ](guides/TROUBLESHOOTING_AND_FAQ.md) - Solución a problemas comunes, logs de diagnóstico y preguntas frecuentes
* [Rutina Diaria del Ecosistema](guides/rutina-diaria-ecosistema.md) - Flujo diario de desarrollo y sincronización con Vercel
* [Contributing](guides/CONTRIBUTING.md) - Guía de contribución
* [Colaboradores README](guides/COLABORADORES_README.md) - Onboarding para colaboradores
* [Testing Guide](guides/TESTING_GUIDE.md) - Cómo ejecutar tests
* [Guía Datos Testeo](guides/GUIA_DATOS_TESTEO.md) - Datos de prueba
* [Como Probar API](guides/COMO_PROBAR_API.md) - Probar endpoints
* [Setup VS Code](guides/SETUP_EXTENSIONES_VSCODE.md) - Extensiones recomendadas
* [Generador de Módulos](guides/GENERADOR_MODULOS.md) - Crear nuevos módulos ERP
* [Refactorización Controladores](guides/REFACTORIZACION_CONTROLADORES.md) - Patrón Service Layer

### API

* [Índice de API y Contratos TS](api/README.md) - Contratos OpenAPI y regeneración TypeScript
* [API Documentation](api/API_DOCUMENTATION.md) - Endpoints completos
* [Controllers Summary](api/CONTROLLERS_SUMMARY.md) - Resumen de controllers
* [Controllers Complete](api/CONTROLLERS_COMPLETE_SUMMARY.md) - Detalle completo
* [Models Relations](api/MODELS_RELATIONS.md) - Relaciones de modelos
* [Models with Traits](api/MODELS_WITH_TRAITS.md) - Inventario verificado de traits multi-tenant y auditoría
* [FormRequests Guide](api/FORMREQUESTS_USAGE_GUIDE.md) - Validación
* [Policies Guide](api/POLICIES_GUIDE.md) - Autorización RBAC

### Inteligencia Artificial 🤖

* [IA Quickstart](guides/AI_QUICKSTART.md) - Guía rápida de los 10 servicios de IA, endpoints, API keys y costos
* [IA Funcionalidades](IA_FUNCIONALIDADES.md) - Documentación técnica completa
* **12 Servicios Concretos** (+ `AIServiceInterface`): OCR, Chatbot, Predicciones, Anomalías, Contenido, `ContentContextService`, CABYS, Credit Scoring, Gemini, OpenAI, `AiPiiRedactor` y `AiQuotaGuardService`
* **38 Endpoints** bajo `/api/ai/` (`routes/api/ai.php`, `7` controladores)

### Hacienda Costa Rica y APIs Públicas CR

* [Facturación Electrónica Setup](hacienda/FACTURACION_ELECTRONICA_SETUP.md) - Configuración FE v4.4
* [Facturación Electrónica API](hacienda/FACTURACION_ELECTRONICA_API.md) - Endpoints FE y validación de exoneraciones
* [Análisis v4.4](hacienda/ANALISIS_HACIENDA_CR_V44_COMPLETO.md) - Análisis completo
* [Plan Implementación v4.4](hacienda/PLAN_IMPLEMENTACION_V44_HACIENDA.md) - Plan detallado

### Base de Datos

* [Database README](database/DATABASE_README.md) - Esquema de BD
* [Database Config](database/DATABASE_CONFIG.md) - Configuración

### Infraestructura

* [Despliegue, Testing, CI/CD, Performance y Monitoreo](guides/DEPLOYMENT_AND_OPERATIONS.md) - Referencia operativa consolidada
* [CI/CD Guide](guides/CI_CD_GUIDE.md) - Pipeline de integración continua
* [Backup Strategy](guides/BACKUP_STRATEGY.md) - Estrategia de backups
* [Multi Tenancy](guides/MULTI_TENANCY.md) - Arquitectura multi-tenant
* [Sentry Setup](guides/SENTRY_SETUP.md) - Monitoreo de errores
* [Branding](guides/BRANDING.md) - Guía de marca

## 📊 Sprints y Fases

Los documentos de sprints completados están en `sprints/`:

| Sprint / Fase | Estado | Documento |
| --- | --- | --- |
| Sprint 1 | ✅ | [Policies & RBAC](sprints/SPRINT_1_COMPLETADO_100.md) |
| Sprint 2 | ✅ | [Controllers & Bugs](sprints/SPRINT_2_COMPLETADO_100.md) |
| Sprint 3 | ✅ | [Cache & Performance](sprints/SPRINT_3_OPTIMIZACION_CACHE.md) |
| Sprint 4 | ✅ | [Redis Cache](sprints/SPRINT_4_CACHE_REDIS_COMPLETADO.md) |
| Sprint 5 | ✅ | [RBAC Tests](sprints/SPRINT_5_RBAC_TESTS_100_COMPLETADO.md) |
| Sprint 6 | ✅ | [Cache Optimization](sprints/SPRINT_6_CACHE_OPTIMIZATION.md) |
| Sprint 7 | ✅ | [Controllers/Policies](sprints/SPRINT_7_COMPLETITUD_CONTROLLERS_POLICIES.md) |
| Sprint 8 | ✅ | [Módulo IA + PHPStan](sprints/SPRINT_8_COMPLETO.md) |
| Sprint 9 | ✅ | [PHPUnit Attributes](sprints/SPRINT_9.1_PHPUNIT_ATTRIBUTES.md) |
| FASE 10 | ✅ | Service Layer (CQRS retirado en FASE 13) |
| FASE 11 | ✅ | Test fixes + Production bugs |
| FASES 12–43 | ✅ (Histórico) | Hardening v5.4, APIs Públicas CR v5.5 y Legacy Sweep v5.6 ([ROADMAP\_LEGACY](archive/ROADMAP_LEGACY_V1_V5_2026-12-09.md)) |
| **FASES 44–46** | ✅ (`v5.7.0`) | Bloque 1: Seguridad P0, Auth Apple JWT/SSO, `BelongsToTenant`, SSRF webhooks, secretos |
| **FASES 47–50** | ✅ (`v5.8.0`) | Bloque 2: Hacienda v4.4 real, BD CRC `DECIMAL(18,2)` + `RESTRICT`, motor financiero |
| **FASES 51–54** | ✅ (`v5.9.0`) | Bloque 3: Colas tenant-aware + Redis Dual, OpenAPI 0-Ghost, Regla 2 completa, IA segura & GDPR/CNPT |
| **FASES 55–56** | ✅ (`v5.10.0`) | Bloque 4: PHPStan L8 Honesto, CI MySQL 8.0/PG, Planilla CCSS/Renta CR, Transporte & APIs CR |
| **FASE 57** | 🧭 Pendiente | Bloque 5 (`v6.0.0 GA`): FrankenPHP/Octane, Kubernetes endurecido, 0 N+1, desversionado `vendor/` ([ROADMAP.md](../ROADMAP.md)) |

## 📦 Archivos Históricos

La carpeta `archive/` contiene documentación histórica que ya no es activa pero se preserva para referencia:

* Documentos de fases completadas (FASE 1–11)
* Resúmenes de sesiones de trabajo
* Auditorías y análisis anteriores
* Planes de implementación completados
* Backups de archivos refactorizados
