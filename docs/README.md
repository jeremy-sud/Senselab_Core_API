# 📚 Documentación del Proyecto Senselab Core API

**Última actualización:** Diciembre 2026 — `v5.6.1`

![PHPStan Level 8](../.gitbook/assets/phpstan-level8.svg) ![Audit Score 9.2/10](../.gitbook/assets/audit-score-9.2.svg) ![Hacienda v4.4 Compliance](../.gitbook/assets/hacienda-v44-compliance.svg) ![AI Services](../.gitbook/assets/ai-services-10.svg) ![Multi-Tenant](../.gitbook/assets/multi-tenant-spatie.svg)

Este directorio contiene toda la documentación organizada del proyecto.

## 📁 Estructura

```
docs/
├── api/           # Documentación de la API y contratos TypeScript (senselab-api.types.d.ts)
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
| [README.md](../README.md) | Documentación principal del proyecto |
| [ROADMAP.md](../ROADMAP.md) | Roadmap completo (Fases 1–43 ✅) |
| [ESTADO\_ACTUAL\_PROYECTO.md](../ESTADO_ACTUAL_PROYECTO.md) | Estado actual con métricas verificadas en código |
| [CHANGELOG.md](../CHANGELOG.md) | Historial de cambios por versión |
| [SECURITY.md](../SECURITY.md) | Políticas de seguridad |

## 📘 Curso y Glosario

| Archivo | Descripción |
| --- | --- |
| [Curso Completo: De Cero a Experto](curso_completo_senselab_core_api.md) | Curso autodidacta integral — arquitectura, módulos, seguridad, testing, despliegue, IA, facturación electrónica y roadmap |
| [Glosario Completo de Terminología](GLOSARIO_COMPLETO_SENSELAB_CORE_API.md) | Referencia exhaustiva de toda la terminología: modelos, servicios, DTOs, traits, eventos, jobs, observers, config y más |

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
| [IA\_FUNCIONALIDADES.md](IA_FUNCIONALIDADES.md) | Módulo de Inteligencia Artificial (10 servicios, 32 endpoints) |
| [VALORACION\_COMERCIAL\_Y\_PRICING.md](VALORACION_COMERCIAL_Y_PRICING.md) | 💰 Valoración comercial, estudio de mercado y estrategia de pricing (4 tiers) |
| [KNOWN\_WARNINGS.md](KNOWN_WARNINGS.md) | Warnings conocidos y aceptados (PHPStan/SonarQube/PHPUnit) |
| [PENDIENTES\_PROYECTO.md](PENDIENTES_PROYECTO.md) | Notas y pendientes históricos |
| [MAPA\_ESTRUCTURAL\_API.txt](MAPA_ESTRUCTURAL_API.txt) | Mapa estructural de la arquitectura |
| [api/senselab-api.types.d.ts](api/senselab-api.types.d.ts) | Contratos TypeScript autogenerados (34 schemas / 457 endpoints) |
| [guides/rutina-diaria-ecosistema.md](guides/rutina-diaria-ecosistema.md) | Rutina diaria de verificación y sincronización del ecosistema Senselab |
| [examples.http](examples.http) | Ejemplos REST Client para probar endpoints |

## 📊 Estado Actual Verificado (Diciembre 2026 — `v5.6.1`)

| Métrica | Valor Verificado |
| --- | --- |
| **Controladores API** | 110 (0 `$request->validate()`, 0 `DB::beginTransaction()`) |
| **Modelos Eloquent** | 109 (57 con `BelongsToTenant`) |
| **Servicios** | 100 (10 IA + Hacienda + APIs Públicas CR + ERP Core) |
| **FormRequests** | 230 |
| **API Resources** | 79 |
| **Policies RBAC** | 82 (100% registradas en `AuthServiceProvider`, 378 permisos) |
| **Migraciones** | 119 (multi-DB MySQL/PostgreSQL/SQLite reversibles) |
| **DTOs** | 73 |
| **Tests** | 184 archivos (69 Unit + 108 Feature + 7 Contract) + 5 Load k6 |
| **PHPStan** | Level 8 — 0 errores en 909/909 archivos |
| **OpenAPI / Contratos TS** | 100% PHP 8 `#[OA\*]` (0 `@OA\` legacy) — 34 schemas / 457 endpoints |
| **Hacienda v4.4 + APIs CR** | 38/38 compliance FE v4.4 + Hacienda/RECOPE/ARESEP/BCCR |
| **Rutas API** | 19 archivos en `routes/api/` (**704 rutas `/api/*`**, 0 rotas) |
| **Fases completadas** | Fases 1–43 ✅ (Roadmap 100%) |

## 🚀 Guías Rápidas

### Instalación

* [Installation Guide](guides/INSTALLATION_GUIDE.md) - Instalación completa
* [Docker Guide](guides/DOCKER_GUIDE.md) - Configuración Docker
* [Docker Quickstart](guides/DOCKER_QUICKSTART.md) - Inicio rápido con Docker
* [Instalación Docker Resumen](guides/INSTALACION_DOCKER_RESUMEN.md) - Resumen rápido

### Desarrollo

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

* [IA Funcionalidades](IA_FUNCIONALIDADES.md) - Documentación completa
* **10 Servicios**: OCR, Chatbot, Predicciones, Anomalías, Contenido, CABYS, Credit Scoring
* **32 Endpoints** bajo `/api/ai/`

### Hacienda Costa Rica y APIs Públicas CR

* [Facturación Electrónica Setup](hacienda/FACTURACION_ELECTRONICA_SETUP.md) - Configuración FE v4.4
* [Facturación Electrónica API](hacienda/FACTURACION_ELECTRONICA_API.md) - Endpoints FE y validación de exoneraciones
* [Análisis v4.4](hacienda/ANALISIS_HACIENDA_CR_V44_COMPLETO.md) - Análisis completo
* [Plan Implementación v4.4](hacienda/PLAN_IMPLEMENTACION_V44_HACIENDA.md) - Plan detallado

### Base de Datos

* [Database README](database/DATABASE_README.md) - Esquema de BD
* [Database Config](database/DATABASE_CONFIG.md) - Configuración

### Infraestructura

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
| FASES 12–43 | ✅ | Hardening v5.4, APIs Públicas CR v5.5 y Legacy Sweep v5.6 ([ROADMAP.md](../ROADMAP.md)) |

## 📦 Archivos Históricos

La carpeta `archive/` contiene documentación histórica que ya no es activa pero se preserva para referencia:

* Documentos de fases completadas (FASE 1–11)
* Resúmenes de sesiones de trabajo
* Auditorías y análisis anteriores
* Planes de implementación completados
* Backups de archivos refactorizados
