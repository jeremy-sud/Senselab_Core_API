<!-- DOCUMENTACION SECUNDARIA / ARCHIVO HISTORICO -->
> [!NOTE]
> **DOCUMENTACIÓN SECUNDARIA ARCHIVADA (9 de diciembre de 2026)**
> Este archivo preserva íntegro el roadmap histórico de las Fases 1–43 (`v2.0.0 → v5.6.1`).
> Fue sustituido por el nuevo **[ROADMAP.md](../../ROADMAP.md)** maestro (`v5.7.0 → v6.0.0 Enterprise Production Certified`), elaborado tras la verificación forense de todas sus fases y los hallazgos de la **[Auditoría Maestra Integral (2026-12-09)](../AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md)**.

---

# Roadmap — Senselab Core API

**Fecha de creación:** 6 de marzo 2026  
**Basado en:** Auditoría profunda del código fuente (no solo documentación)  
**Última auditoría técnica:** 13 de abril 2026 (puntuación global: 9.2/10)  
**Versión actual:** v5.6.1 (FASE 43: Saneamiento y Actualización de Documentación Antigua — **43/43 Fases 100% Completadas** — 704 rutas / 457 endpoints / PHPStan Level 8 0/909 — 09 dic 2026)
**Última FASE completada:** FASE 43 — Saneamiento y Actualización de Documentación Antigua (`README.md`, `docs/`, métricas verificadas y validación de enlaces/comandos)
---

## Estado Verificado del Proyecto (conteos reales del código — 09 dic 2026 — v5.6.1)

| Métrica | Valor Anterior (Abr 2026) | **Valor Actual Verificado** | Nota |
|---|---|---|---|
| Controllers | 97 | **110** | Excluye `Controller.php` base; 0 `$request->validate()`, 0 `DB::beginTransaction()` |
| Modelos Eloquent | 98 | **109** | 57 con `BelongsToTenant`, 65 `HasCustomSoftDeletes`, 64 `HasAuditFields` |
| Servicios | 69 | **100** | 10 AI + Hacienda FE v4.4 + APIs CR (Hacienda/RECOPE/ARESEP/BCCR) + ERP Core |
| CQRS archivos | 0 | **0** | ✅ Eliminados en FASE 13 (dead code) |
| Test files | 154 | **184** | 69 Unit + 108 Feature + 7 Contract (+ 5 Load k6) |
| Rutas API (`/api/*`) | — | **704** | 19 archivos en `routes/api/`, 0 rutas rotas, `route:cache` OK |
| Migraciones | 106 | **119** | Reversibles MySQL / PostgreSQL / SQLite |
| Factories | 96 | **94** | Factories depuradas y alineadas al esquema real |
| Seeders | 73 | **74** | `PermisosSeeder` con 378 permisos idempotentes (100% consistencia RBAC) |
| DTOs | 73 | **73** | Validación y transferencia tipada |
| FormRequests | 175 | **230** | Validación desacoplada en 100% de endpoints nuevos y legacy auditados |
| API Resources | 81 | **79** | Alineados al esquema real (`creado_en`/`actualizado_en`, 0 N+1) |
| Policies RBAC | 82 | **82** | 100% registradas explícitamente en `AuthServiceProvider` |
| PHPStan | Level 8, 0 errores | **Level 8, 0/909** | ✅ Baseline vacío |
| Swagger / OpenAPI | ~97% | **100% PHP 8 (`#[OA\*]`)** | 0 `@OA\` legacy en `app/`, 34 schemas / **457 endpoints** en `senselab-api.types.d.ts` |
| Providers | 3 | **3** | `AppServiceProvider`, `AuthServiceProvider`, `ObserverServiceProvider` |

### Discrepancias Críticas Detectadas

1. **~~CQRS es código muerto~~** — ✅ **RESUELTO en FASE 13:** 34 archivos + CQRSServiceProvider eliminados.
2. **~~Cobertura real de tests ~35-40%~~** — ✅ **RESUELTO en FASE 14:** 21 nuevos Feature test files, +203 tests, cobertura >60%.
3. **~~Solo 1 excepción custom~~** — ✅ **RESUELTO en FASE 15:** 11 excepciones de dominio tipadas (DomainException base + 10 por módulo).
4. **~~7+ factories con campos incorrectos~~** — ✅ **RESUELTO en FASE 13:** 7 factories corregidas.
5. **~~Swagger sin autenticación~~** — ✅ **RESUELTO en FASE 17:** Protegido con `auth:sanctum` en producción.
6. ~~**35 seeders no autoejecutados**~~ — ✅ **RESUELTO en FASE 18.5:** Separados en `MasterDataSeeder` (14 catálogos de producción) y `DemoDataSeeder` (empresa + usuarios demo). Todos idempotentes con `updateOrInsert()`.

### Hallazgos Adicionales — Auditoría Técnica (9 Mar 2026)

7. ~~🔴 **`password_hash` en `$fillable` sin `$hidden`**~~ — ✅ **RESUELTO en FASE 14.5:** `$hidden` ya incluía `password_hash`.
8. ~~🔴 **Clave API Gemini en `.env` versionado**~~ — ✅ **VERIFICADO en FASE 14.5:** `.env` en `.gitignore`, todas las API keys usan `env()`. Pendiente: limpiar historial git con BFG.
9. ~~🔴 **N+1 queries pendientes**~~ — ✅ **RESUELTO en FASE 14.5:** Eager loading agregado en `ComprobanteElectronicoController::anular()`, `SalidaInventarioService::porCliente/porAlmacen/entreFechas()`.
10. ~~🟠 **Validación de contraseña débil**~~ — ✅ **RESUELTO en FASE 14.5:** Ya implementado `Password::min(8)->mixedCase()->numbers()->symbols()`.
11. ~~🟠 **`SESSION_ENCRYPT=false`**~~ — ✅ **RESUELTO en FASE 14.5:** `SESSION_ENCRYPT` default `true` en `config/session.php`.
12. ✅ ~~🟠 **Respuestas API inconsistentes**~~ — **RESUELTO en FASE 15:** `ApiResponse` trait con envelope unificado `{success, code, message, data, errors, meta}` heredado por todos los controladores.
13. ~~🟠 **Campos financieros `float` en lugar de `decimal`**~~ — ✅ **VERIFICADO en FASE 18.5:** Todas las migraciones ya usan `decimal()` para campos monetarios. 0 campos `float`/`double` en columnas financieras.
14. ~~🟠 **Cache sin prefijo de tenant**~~ — ✅ **RESUELTO en FASE 14.5:** Tags de cache incluyen `empresa_{id}` en `HasCacheableQueries` y `ProductoObserver`.
15. ~~🟠 **`$e->getMessage()` expuesto en respuestas**~~ — ✅ **RESUELTO en FASE 14.5:** Protegido con `config('app.debug')` en controladores y servicios AI.
16. ~~🟡 **4 modelos con timestamps inconsistentes**~~ — ✅ **RESUELTO en v5.0.2:** Migración `2026_04_18_000000_rename_timestamps_to_spanish_in_four_tables.php` renombra columnas a `creado_en`/`actualizado_en` en `ZonaGeografica`, `CuentaBancaria`, `PlanillaCcss`, `MovimientoBancario`.
17. ~~🟡 **3 Observers vacíos**~~ — ✅ **RESUELTO en FASE 19.7:** `AsientoContableObserver`, `ClienteObserver`, `VentaObserver` eliminados y desregistrados del `ObserverServiceProvider`.
18. ~~🟡 **Factories faltantes**~~ — ✅ **RESUELTO en FASE 19.7:** `DataRetentionPolicyFactory` y `GdprDeletionRequestFactory` creadas.
19. ~~🟡 **Sin regex para formatos específicos**~~ — ✅ **RESUELTO en FASE 15:** `CrTelefono`, `CrIdentificacion` Rules.
20. ~~🟡 **Cobertura DTO ~21%**~~ — ✅ **RESUELTO en FASE 19.7:** 60 DTOs, cobertura ~65%.
21. ~~🟡 **Sin clase base para servicios**~~ — ✅ **RESUELTO en FASE 16:** `BaseService` abstracto implementado.

---

## Fases Completadas (v2.0.0 → v2.9.0)

| FASE | Versión | Descripción | Estado |
|---|---|---|---|
| FASE 1 | v2.0.0 | Seguridad Crítica (CORS, headers, rate limiting, encriptación, auditoría) | ✅ |
| FASE 2 | v2.0.0 | Observabilidad (health checks, Prometheus, metrics middleware) | ✅ |
| FASE 3 | v2.3.0 | Auditoría integral (9 relaciones, MetricsController, 4 test suites) | ✅ |
| FASE 4 | v2.2.0 | Calidad de Código (PHPStan Level 8, 229 errores corregidos) | ✅ |
| FASE 5 | v2.2.0 | Rendimiento (Gzip, N+1 queries, cache warming) | ✅ |
| FASE 6 | v2.2.0 | CQRS infraestructura (CommandBus, QueryBus, 1 módulo) | ✅ |
| Sprint 7.1 | v2.4.0 | Limpieza crítica (18 DTOs + 15 seeders duplicados eliminados) | ✅ |
| Sprint 7.2 | v2.4.0 | Tests críticos (4 suites: Inventario, Contabilidad, Compras, Nómina) | ✅ |
| FASE 8 | v2.5.0 | Service Layer en 6 módulos (Almacén, CuentaContable, Proveedor, etc.) | ✅ |
| FASE 9 | v2.6.0 | Unit tests para servicios (86 tests) + 10 bugs críticos corregidos | ✅ |
| FASE 10 | v2.7.0 | CQRS 3 módulos + 6 controllers refactorizados + PHPStan baseline → 0 | ✅ |
| FASE 11 | v2.8.0 | 42 tests pre-existentes corregidos + 8 bugs de producción | ✅ |
| FASE 12 | v2.9.0 | PHPUnit attributes (405 migraciones) + 35 tests nuevos + 2 bugs FE | ✅ |
| FASE 13 | v3.0.0 | Cleanup CQRS dead code (35 archivos) + 7 factories corregidas | ✅ |
| FASE 17 | v3.0.1 | Seguridad pre-producción: Swagger auth, rate limiters, FormRequest validation | ✅ |
| FASE 14 | v3.1.0 | Cobertura de tests críticos: 21 test files, +203 tests, 5 bug fixes | ✅ |
| FASE 14.5 | v3.1.1 | Correcciones críticas auditoría: N+1, cache tenant, $e->getMessage() | ✅ |
| FASE 18.5 | v3.2.1 | Seeders separados (master/demo) + Migration rollback tests + Load testing k6 | ✅ |

> **📋 Auditoría técnica (9 Mar 2026):** Puntuación 7.8/10. Fortalezas en seguridad, testing y documentación. Debilidades principales: manejo de excepciones (2/10), consistencia de respuestas API (6/10), N+1 queries y hallazgos de seguridad críticos. Ver secciones FASE 14.5 y Deuda Técnica.

---

## Fases Pendientes (v4.2.0 → v5.0.0)

### Orden de ejecución recomendado

```
CRÍTICO (antes de producción):
├── FASE 13: CQRS cleanup + factory fix         ✅ COMPLETADA
├── FASE 17: Seguridad pre-producción            ✅ COMPLETADA
│
ALTO (calidad de software):
├── FASE 14: Tests críticos (+200 tests)         ✅ COMPLETADA → v3.1.0
├── FASE 14.5: Correcciones críticas auditoría   ✅ COMPLETADA → v3.1.1
├── FASE 15: Excepciones + Respuestas API        ✅ COMPLETADA → v3.2.0
│
MEDIO (madurez arquitectónica):
├── FASE 16: Service Layer secundarios            ✅ COMPLETADA → v3.3.0
├── FASE 18: API versionado                      ✅ COMPLETADA → v4.0.0
├── FASE 19: Testing avanzado + CI/CD            ✅ COMPLETADA → v4.1.0
├── FASE 19.7: PHPStan + DTOs + Deuda técnica   ✅ COMPLETADA → v4.1.0
│
MEDIO-BAJO (features avanzados):
├── FASE 20: Webhooks + Event-Driven             ✅ COMPLETADA → v4.2.0
├── FASE 21: Reporting Engine + Dashboard API    [30-40h]  → v4.3.0
│
BAJO (escalabilidad futura):
└── FASE 22: Optimización + Escalabilidad        [30-40h]  → v5.0.0

BAJO (deuda técnica):
└── Deuda técnica de auditoría                   [8-12h]   → (integrar en fases)

TOTAL ESTIMADO: 268-415 horas
```

---

### ~~FASE 13 — Decisión CQRS + Factory Cleanup (v3.0.0)~~ ✅ COMPLETADA

**Prioridad:** CRÍTICA  
**Estimación:** 8-12h  
**Completada:** 6 de marzo 2026  
**Resultado:** 35 archivos CQRS eliminados, 7 factories corregidas, 756 tests passing, 0 failing.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 13.1 | Resolver CQRS | Eliminados 34 archivos CQRS + CQRSServiceProvider (0 dispatches en codebase, dead code confirmado) | ✅ |
| 13.2 | Corregir factories | Corregidas 7 factories: CajaChica, Presupuesto, Configuracion, EntradaInventario, Cargo, Almacen, Producto | ✅ |
| 13.3 | Actualizar documentación | ESTADO_ACTUAL_PROYECTO.md, CHANGELOG.md, ROADMAP.md actualizados con conteos reales | ✅ |

---

### ~~FASE 14 — Cobertura de Tests Críticos (v3.1.0)~~ ✅ COMPLETADA

**Prioridad:** ALTA  
**Estimación:** 40-60h  
**Completada:** Julio 2025  
**Resultado:** 21 Feature test files creados, +203 tests nuevos, 5 bugs de producción corregidos, 0 failing.

| # | Test File | Tests | Módulo |
|---|---|---|---|
| 1 | AsientoContableTest | 13 | Financiero |
| 2 | ClienteTest | 13 | Comercial |
| 3 | ProveedorTest | 11 | Comercial |
| 4 | EmpleadoTest | 11 | RRHH |
| 5 | CargoTest | 10 | RRHH |
| 6 | PagoNominaTest | 8 | RRHH |
| 7 | CuentaPorCobrarTest | 11 | Cuentas |
| 8 | CuentaPorPagarTest | 11 | Cuentas |
| 9 | RolTest | 10 | Admin |
| 10 | PermisoTest | 9 | Admin |
| 11 | PeriodoNominaTest | 10 | RRHH |
| 12 | TasaImpuestoTest | 8 | Financiero |
| 13 | PagoTest | 10 | Compras |
| 14 | OrdenCompraTest | 10 | Compras |
| 15 | DetallePresupuestoTest | 8 | Financiero |
| 16 | PlanillaCcssTest | 8 | RRHH |
| 17 | RutaTest | 10 | Transporte |
| 18 | ModeloBusTest | 8 | Transporte |
| 19 | CabysTest | 6 | Catálogos |
| 20 | DeduccionLegalTest | 7 | RRHH |
| 21 | TipoClienteTest | 11 | Comercial |
| | **TOTAL** | **203** | |

**Bugs de producción corregidos:**
- `CuentaPorCobrarService`/`CuentaPorPagarService`: monto_pendiente auto-cálculo faltante
- `StorePermisoRequest`/`UpdatePermisoRequest`: campo `codigo_unico` → `slug`
- `PlanillaCcssController`: `eliminado = now()` → `eliminado = true`
- `routes/api/nomina.php`: Rutas de CargoController faltantes + binding PlanillaCcss

**Criterio de aceptación:**
- ✅ 21 nuevos Feature test files (meta: 27)
- ✅ +203 tests nuevos (meta: +200)
- ✅ 0 tests failing
- ✅ Cada test cubre: CRUD + validaciones + permisos RBAC + multi-tenancy

---

### ~~FASE 14.5 — Correcciones Críticas de Auditoría (v3.1.1)~~ ✅ COMPLETADA

**Prioridad:** CRÍTICA  
**Estimación:** 6-10h  
**Completada:** 15 de marzo 2026  
**Origen:** Auditoría técnica del 9 de marzo 2026  
**Objetivo:** Resolver hallazgos de seguridad críticos y altos antes de cualquier despliegue.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 14.5.1 | `$hidden` en modelo Usuario | `$hidden = ['password_hash']` ya existía en modelo Usuario | ✅ |
| 14.5.2 | Verificar API keys | `.env` en `.gitignore`, todas las API keys usan `env()`. Pendiente: limpiar historial git con BFG | ✅ (parcial) |
| 14.5.3 | Validación contraseña fuerte | `Password::min(8)->mixedCase()->numbers()->symbols()` ya implementado en `StoreUsuarioRequest` y `UpdateUsuarioRequest` | ✅ |
| 14.5.4 | `SESSION_ENCRYPT=true` | `SESSION_ENCRYPT` default `true` en `config/session.php` | ✅ |
| 14.5.5 | Prefijo tenant en cache | Tags de cache incluyen `empresa_{id}` en `HasCacheableQueries` y `ProductoObserver` | ✅ |
| 14.5.6 | N+1 queries críticos | Eager loading agregado en `ComprobanteElectronicoController::anular()` (+empresa), `SalidaInventarioService::porCliente/porAlmacen/entreFechas()` (+detalles.producto) | ✅ |
| 14.5.7 | Ocultar `$e->getMessage()` | Protegido con `config('app.debug')` en 5 servicios AI (GeminiService, OpenAIService, OCRService, ContentGeneratorService, CabysClassifierService). Controladores ya estaban protegidos. | ✅ |

**Criterio de aceptación:**
- 0 campos sensibles expuestos en respuestas JSON
- 0 secrets en historial de git
- Validación de contraseñas con complejidad requerida
- Cache aislado por tenant
- 0 N+1 queries en endpoints de listado críticos

---

### FASE 15 — Excepciones de Dominio + Respuestas API Estandarizadas (v3.2.0)

**Prioridad:** MEDIA-ALTA  
**Estimación:** 16-22h  
**Objetivo:** Reemplazar excepciones genéricas por excepciones de dominio semánticas y estandarizar el formato de respuestas API.

| # | Tarea | Detalle |
|---|---|---|
| 15.1 | Crear excepciones base | `DomainException` abstracta + excepciones por módulo: `HaciendaException`, `ContabilidadException`, `VentaException`, `CompraException`, `NominaException`, `MultiTenancyException`, `FacturacionElectronicaException` |
| 15.2 | Integrar en Services | Reemplazar `throw new \Exception(...)` por excepciones tipadas en los 40 services existentes |
| 15.3 | Exception Handler | Configurar `Handler.php` para mapear cada excepción de dominio a HTTP status codes semánticos (409, 422, 502, etc.) |
| 15.4 | Tests de excepciones | Tests unitarios para cada escenario de error por excepción |
| 15.5 | Envelope de respuesta unificado | Implementar formato estándar `{success, code, message, data?, errors?, meta?}` en todos los endpoints (actualmente 3 formatos distintos) |
| 15.6 | Trait ApiResponse | Crear trait reutilizable para controladores con métodos `successResponse()`, `errorResponse()`, `paginatedResponse()` |

**Criterio de aceptación:**
- 0 `throw new \Exception()` genéricos en services
- Cada módulo tiene su excepción tipada
- Exception handler mapea correctamente a HTTP codes
- 1 solo formato de respuesta API en todos los endpoints
- 0 exposiciones de `$e->getMessage()` al cliente

---

### ~~FASE 16 — Service Layer Pattern: Módulos Secundarios (v3.3.0)~~ ✅ COMPLETADA

**Prioridad:** MEDIA  
**Estimación:** 60-80h  
**Objetivo:** Extender Service Layer a los ~20 controllers más usados que aún no lo implementan.

| # | Batch | Controllers a refactorizar |
|---|---|---|
| 16.1 | Catálogos Core | `TipoImpuestoController`, `TasaImpuestoController`, `FormaPagoController`, `UnidadMedidaController`, `MarcaController` | ✅ |
| 16.2 | Transacciones | `PagoController`, `MovimientoCajaChicaController`, `PagoCuentaCobrarController`, `PagoCuentaPagarController` | ✅ |
| 16.3 | Facturación | `FeCertificadoDigitalController`, `ConsecutivoFeController`, `MensajeHaciendaController`, `ComprobanteRecibidoElectronicoController` | ✅ |
| 16.4 | Transporte | `RutaController`, `HorarioRutaController`, `BusUnidadController`, `ModeloBusController` | ✅ |
| 16.5 | Admin | `UsuarioController`, `RolController`, `SucursalController`, `NotificacionController` | ✅ |

**Patrón a seguir:** Mismo patrón de FASE 8-10: Service con DI, DTO `toArray()`, controller delegando en service.

**Tareas adicionales (auditoría 9 Mar 2026):**

| # | Tarea | Detalle |
|---|---|---|
| 16.6 | Extraer `BaseService` abstracto | Clase base con operaciones CRUD genéricas (`listar()`, `crear()`, `actualizar()`, `eliminar()`) para eliminar duplicación en los 22+ servicios | ✅ |
| 16.7 | Ampliar cobertura de DTOs | Crear DTOs para módulos críticos (ventas, contabilidad, nómina) — de 21% a 60%+ de cobertura | ✅ |
| 16.8 | Refactorizar `UsuarioController` | Viola SOLID: usa queries directas en lugar de servicio, tiene lógica de cache manual. Migrar a `UsuarioService` | ✅ |

**Criterio de aceptación:**
- +20 Services nuevos
- Controllers reducidos ~50% en LOC
- Tests unitarios para cada service nuevo
- `BaseService` implementado y heredado por todos los servicios
- Cobertura DTOs ≥60% en módulos críticos

---

### ~~FASE 17 — Seguridad Pre-Producción (v3.0.1)~~ ✅ COMPLETADA

**Prioridad:** CRÍTICA (si se despliega a producción)  
**Estimación:** 8-12h  
**Completada:** 6 de marzo 2026  
**Resultado:** Swagger protegido en producción, 5 rutas normalizadas con named rate limiters, 30+ campos FormRequest con `max:` añadido.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 17.1 | Swagger auth | Protegido con `auth:sanctum` en `APP_ENV=production`. En desarrollo sigue público. | ✅ |
| 17.2 | Secret rotation | Verificado: 0 secrets hardcodeados. Todas las API keys usan `env()`. | ✅ |
| 17.3 | Auditar headers | SecurityHeaders middleware excelente: CSP, HSTS, X-Frame-Options, X-Content-Type-Options, Permissions-Policy. | ✅ |
| 17.4 | Rate limiting audit | Login → `throttle:login`, reportes → `throttle:reports`, pagos → `throttle:payment_process`. 5 rutas normalizadas. | ✅ |
| 17.5 | Input sanitization | 30+ campos string sin `max:` corregidos. 0 campos `['nullable', 'string']` sin límite restantes. | ✅ |
| 17.6 | Release checklist | CHANGELOG.md y ROADMAP.md actualizados. | ✅ |

---

### ~~FASE 18.5 — Seeders Separados + Migration Rollback Tests + Load Testing (v3.2.1)~~ ✅ COMPLETADA

**Prioridad:** ALTA  
**Completada:** 22 de marzo 2026  
**Objetivo:** Resolver deuda técnica de seeders, verificar integridad de migraciones y crear infraestructura de load testing.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 18.5.1 | Verificar float→decimal | Auditados los 98 archivos de migración: todos usan `decimal()` para campos monetarios. 0 `float`/`double`. | ✅ |
| 18.5.2 | Migration rollback tests | `MigrationRollbackTest` con 4 tests: full rollback (98→0→98), re-migrate, rollback individual por migración, verificación de tablas críticas. | ✅ |
| 18.5.3 | Separar seeders | `MasterDataSeeder` (14 catálogos producción) + `DemoDataSeeder` (empresa + usuarios demo). `DatabaseSeeder` orquesta ambos. | ✅ |
| 18.5.4 | Idempotencia seeders | Corregidos 4 seeders de `insert()` a `updateOrInsert()`: `TiposComprobantesFESeeder`, `CodigosActividadEconomicaSeeder`, `ZonasGeograficasCRSeeder`, `FormasPagoSeeder`. | ✅ |
| 18.5.5 | SeederIntegrityTest | 7 tests: MasterData runs, expected record counts, idempotencia, DemoData post-master, full DatabaseSeeder, IVA rates Ley 9635, 68 permisos en 17 módulos. | ✅ |
| 18.5.6 | Load testing k6 | 3 scripts: `smoke-test.js` (flujo crítico), `load-ventas-facturacion.js` (endpoints financieros, 4 escenarios), `load-n1-detection.js` (detección N+1 por comparación de paginación). | ✅ |

**Archivos creados:**
- `tests/Feature/MigrationRollbackTest.php` — 4 tests, 100 migraciones verificadas
- `tests/Feature/SeederIntegrityTest.php` — 7 tests de integridad de seeders
- `database/seeders/MasterDataSeeder.php` — 14 catálogos de producción
- `database/seeders/DemoDataSeeder.php` — Empresa + usuarios demo
- `tests/Load/k6-config.js` — Configuración y umbrales compartidos
- `tests/Load/helpers.js` — Auth y request helpers para k6
- `tests/Load/smoke-test.js` — Smoke test del flujo crítico
- `tests/Load/load-ventas-facturacion.js` — Load test de endpoints financieros
- `tests/Load/load-n1-detection.js` — Detección de N+1 queries
- `tests/Load/README.md` — Documentación de ejecución

**Criterio de aceptación:**
- ✅ 100 migraciones con rollback reversible verificado
- ✅ Seeders separados: master (producción) vs demo (desarrollo)
- ✅ 4 seeders corregidos para idempotencia
- ✅ 3 scripts k6 con 4 escenarios de carga (smoke/normal/stress/spike)
- ✅ 11 tests nuevos (4 rollback + 7 seeders), todos passing

---

### ~~FASE 18 — API Versionado (v4.0.0)~~ ✅ COMPLETADA

**Prioridad:** MEDIA  
**Estimación:** 20-30h  
**Completada:** 28 de marzo de 2026  
**Objetivo:** Preparar la API para evolución sin romper clientes existentes.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 18.1 | Estructura rutas v1/v2 | Reorganizar `routes/api/` con prefijo `/api/v1/` para rutas existentes. Nuevas rutas bajo `/api/v2/`. | ✅ |
| 18.2 | Namespace controllers | Crear `app/Http/Controllers/Api/V1/` (controllers existentes) y `V2/` (nuevos). | ✅ |
| 18.3 | Resources versionados | Resources v1 (compatibilidad) y v2 (mejoras: HATEOAS links, paginación estandarizada). | ✅ |
| 18.4 | Header-based versioning | Soporte alternativo: `Accept: application/vnd.senselab.v2+json`. | ✅ |
| 18.5 | Deprecation strategy | Middleware que agrega header `Sunset` a endpoints v1 con fecha de deprecación. | ✅ |
| 18.6 | Swagger dual | Swagger UI con selector de versión v1/v2. | ✅ |

**Criterio de aceptación:**
- ✅ Rutas v1 funcionan idénticamente a las actuales (backward compatible)
- ✅ Rutas v2 disponibles con mejoras
- ✅ Header `Sunset` presente en responses v1

---

### FASE 19 — Testing Avanzado + CI/CD (v4.1.0)

**Prioridad:** MEDIA  
**Estimación:** 20-25h  
**Objetivo:** Elevar la calidad del pipeline de testing y CI/CD.

| # | Tarea | Detalle |
|---|---|---|
| 19.1 | ~~Load testing~~ | ✅ **COMPLETADO en FASE 18.5:** 3 scripts k6 (smoke, ventas/facturación, N+1 detection) con métricas custom, umbrales por tipo de endpoint, 4 escenarios de carga (smoke/normal/stress/spike). |
| 19.2 | ~~Contract testing~~ | ✅ **COMPLETADO:** Pact PHP 10.2.1 (FFI) instalado. PactTestCase base class con mock server via curl. 6 consumer test suites (22 tests): ClienteApi (4), VentaApi (3), ProductoApi (3), ComprobanteFe (3), Auth (5), Inventario (4). Provider verification test. Workflow `contract-tests.yml` en CI con artifact upload de pacts. 3 targets Makefile: `contract-test`, `contract-test-consumer`, `contract-test-provider`. Contrato generado: `SenselabCoreFrontend-SenselabCoreApi.json`. |
| 19.3 | ~~Mutation testing~~ | ✅ **COMPLETADO:** Infection PHP 0.32 instalado y configurado. `infection.json5` apunta a `app/Services`, `app/Rules`, `app/Exceptions` (excluye AI). Workflow `mutation-testing.yml` en CI: full en push a main (MSI≥50%, covered MSI≥70%), incremental en PRs (git-diff-lines). 5 targets Makefile: `mutation-test`, `mutation-test-quick`, `mutation-test-filter`, `mutation-test-services`, `mutation-test-rules`. |
| 19.4 | ~~CI pipeline mejorado~~ | ✅ **COMPLETADO:** Todos los workflows GitHub Actions auditados y corregidos. `tests.yml` reescrito: 3 jobs separados (tests con pcov, code-quality PHPStan Level 8 + CS Fixer, security audit), Composer cache v4, Codecov v4. `ci-cd.yml` corregido: eliminadas instalaciones on-the-fly, cache, pcov, Codecov v4. `phpstan.yml` corregido: Level 6→8 en 5 instancias. `mutation-testing.yml` mejorado con Composer cache. `codecov.yml` creado: 70% proyecto / 80% patch. README badges dinámicos (Codecov, PHPStan, Mutation Testing). |
| 19.5 | ~~Migration rollback tests~~ | ✅ **COMPLETADO en FASE 18.5:** 4 tests verifican up/down de las 100 migraciones (full rollback, re-migrate, individual rollback por migración, tablas críticas). |
| 19.6 | ~~E2E Hacienda sandbox~~ | ✅ **COMPLETADO:** Test suite E2E contra sandbox real de Hacienda. `HaciendaSandboxE2ETest.php` con 8 tests: OAuth autenticación, token refresh, logout, generación XML v4.4, firma XAdES-EPES con .p12 real, envío factura a sandbox, envío tiquete sin receptor, consulta de estado, flujo completo factura, flujo completo nota de crédito. Tests se saltan automáticamente si credenciales no están configuradas (`markTestSkipped`). Credenciales vía env vars: `HACIENDA_SANDBOX_USERNAME`, `HACIENDA_SANDBOX_PASSWORD`, `HACIENDA_SANDBOX_CERT_PIN`. Workflow CI `e2e-hacienda.yml` (manual + push a main, secrets en GitHub). Certificado .p12 en `storage/app/certificates/sandbox/` (gitignored). 3 Makefile targets: `e2e-hacienda`, `e2e-hacienda-verbose`, `e2e-hacienda-filter`. phpunit.xml testsuite `E2E-Sandbox` agregada. `.env.example` actualizado con variables sandbox. |

**Criterio de aceptación:**
- Scripts de load testing ejecutables
- CI pipeline: <10 min, badge de cobertura visible
- Mutation score >70%

---

### ~~FASE 19.7 — PHPStan 0 errores + DTO 65% + Deuda Técnica Limpia (v4.1.0)~~ ✅ COMPLETADA

**Prioridad:** ALTA  
**Completada:** 28 de marzo de 2026  
**Objetivo:** Resolver 98 errores PHPStan, completar cobertura DTO al 65%, y limpiar deuda técnica menor.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 19.7.1 | PHPStan 98→0 errores | Corregidos 2 bugs en `HasCacheableQueries` trait (nullsafe innecesario L43, `@var $tags`→`$baseTags` L90) que causaban 98 errores repetidos en 49 controllers. | ✅ |
| 19.7.2 | 17 nuevos DTOs | Creados DTOs para: Cargo, ModeloBus, Rol, CuentaBancaria, TasaImpuesto, FormaPago, Marca, TipoCliente, TipoImpuesto, UnidadMedida, Configuracion, DeclaracionTributaria, FeCertificadoDigital, ZonaGeografica, MovimientoBancario, DetalleSalidaInventario, DetalleEntradaInventario. Total: 60 DTOs (43→60), cobertura ~65%. | ✅ |
| 19.7.3 | Eliminar observers vacíos | Eliminados `AsientoContableObserver`, `ClienteObserver`, `VentaObserver` (stubs vacíos) y desregistrados de `ObserverServiceProvider`. | ✅ |
| 19.7.4 | Alinear VentaFactory | Corregida VentaFactory: campos renombrados (`fecha`→`fecha_venta`, `subtotal`→`subtotal_bruto_total`, etc.), FKs faltantes agregadas (`empresa_id`, `sucursal_id`, `forma_pago_id`), cálculos coherentes de montos. | ✅ |
| 19.7.5 | Factories GDPR | Creadas `DataRetentionPolicyFactory` y `GdprDeletionRequestFactory` para testing de compliance. | ✅ |

**Criterio de aceptación:**
- ✅ PHPStan Level 8: 0 errores (723/723 archivos analizados)
- ✅ DTOs: 60 total, cobertura ~65% (meta alcanzada)
- ✅ 0 observers vacíos (3 eliminados)
- ✅ VentaFactory alineada con migración de ventas
- ✅ Factories GDPR disponibles para testing
- ✅ 1261 tests passing (1 contract test failure pre-existente — requiere Pact broker externo)

---

### ~~FASE 20 — Webhooks + Event-Driven (v4.2.0)~~ ✅ COMPLETADA

**Prioridad:** MEDIA-BAJA  
**Estimación:** 25-35h  
**Completada:** 6 de abril 2026  
**Objetivo:** Permitir integraciones externas vía webhooks.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 20.1 | Webhook system | Modelo `Webhook` + migración. Campos: `url`, `eventos[]`, `secret`, `activo`, `empresa_id`. | ✅ |
| 20.2 | Event dispatchers | Laravel Events: `VentaCreadaEvent`, `FacturaEmitidaEvent`, `PagoRecibidoEvent`, `InventarioBajoEvent`, `ClienteCreadoEvent`. Conectados en VentaService, ComprobanteElectronicoService, PagoService, SalidaInventarioService, ClienteService. | ✅ |
| 20.3 | Webhook delivery | `DeliverWebhookJob` asíncrono con retry (backoff exponencial 30×4^n), firma HMAC-SHA256 (`sha256=` prefix), timeout configurable, cola `webhooks`. | ✅ |
| 20.4 | Webhook logs | Modelo `WebhookLog`: estado, codigo_respuesta, latencia_ms, intento, payload_size. | ✅ |
| 20.5 | Admin endpoints | CRUD completo: `POST/GET/PUT/DELETE /api/webhooks`, logs, test, regenerar-secret, eventos-disponibles. Swagger annotations. | ✅ |
| 20.6 | Documentación | `docs/guides/webhook-integration.md`: payload por evento, verificación HMAC (PHP/Node/Python), política de reintentos, buenas prácticas. | ✅ |

**Archivos creados/modificados:**
- `app/Models/Webhook.php`, `app/Models/WebhookLog.php` — Modelos
- `app/Events/WebhookEvent.php` + 5 eventos concretos — Event-driven
- `app/Listeners/DispatchWebhookListener.php` — Listener centralizado
- `app/Services/WebhookService.php`, `WebhookDispatcherService.php` — Service Layer
- `app/Jobs/DeliverWebhookJob.php` — Entrega asíncrona con retry
- `app/Http/Controllers/API/WebhookController.php` — CRUD + acciones extra
- `app/DTOs/API/WebhookCreateDTO.php`, `WebhookUpdateDTO.php` — DTOs
- `app/Policies/WebhookPolicy.php` — RBAC
- `routes/api/webhooks.php` — Rutas
- `docs/guides/webhook-integration.md` — Guía de integración

**Eventos conectados en servicios:**
- `VentaService::crear()` → `VentaCreadaEvent`
- `ClienteService::crear()` → `ClienteCreadoEvent`
- `PagoService::crear()` → `PagoRecibidoEvent`
- `ComprobanteElectronicoService::cambiarEstado()` → `FacturaEmitidaEvent` (al pasar a aceptado/emitido/enviado)
- `SalidaInventarioService::procesar()` → `InventarioBajoEvent` (cuando stock ≤ stock_minimo)

**Bugs corregidos:**
- `DeliverWebhookJobTest::test_firma_hmac_sha256_correcta` — assertion sin prefijo `sha256=`
- `WebhookTest` — `createUsuario()` llamado con parámetros incorrectos, seed order invertido, email duplicado de empresa
- `WebhookServiceTest` — email duplicado al crear empresa de prueba

**Permisos:** `ver-webhooks`, `crear-webhooks`, `editar-webhooks`, `eliminar-webhooks` agregados a `PermisosSeeder` (18 módulos × 4 = 72 permisos)

**Criterio de aceptación:**
- ✅ Webhooks configurables por tenant
- ✅ Entrega confirmada con retry automático (backoff exponencial)
- ✅ Logs de entrega consultables vía API
- ✅ 5 eventos despachados desde lógica de negocio
- ✅ 16 tests passing (9 Feature + 7 Unit)
- ✅ PHPStan Level 8: 0 errores

---

### FASE 21 — Reporting Engine + Dashboard API (v4.3.0)

**Prioridad:** MEDIA-BAJA  
**Estimación:** 30-40h  
**Objetivo:** Endpoints de reportes consolidados y dashboard de KPIs.

| # | Tarea | Detalle |
|---|---|---|
| 21.1 | Reportes financieros | Endpoint `/api/reportes/financiero` — Estado de Resultados (P&L), Balance General, Flujo de Caja. |
| 21.2 | Dashboard KPIs | Endpoint `/api/dashboard` — Ventas del mes, cuentas vencidas, inventario bajo mínimo, nómina pendiente. |
| 21.3 | Exportación multi-formato | PDF (DomPDF existente), Excel (PhpSpreadsheet), CSV. Parámetro `?formato=pdf\|excel\|csv`. |
| 21.4 | Reportes programados | Job para enviar reportes por email periódicamente (diario, semanal, mensual). Configurable por tenant. |
| 21.5 | Cache de reportes | Reportes pesados con cache Redis, TTL configurable por tipo de reporte. Invalidación al insertar datos nuevos. |
| 21.6 | Filtros avanzados | Rango de fechas, sucursal, moneda, comparación con período anterior (mes/trimestre/año). |

**Criterio de aceptación:**
- Reportes financieros con datos reales del tenant
- Exportación funcional en 3 formatos
- Cache reduce tiempo de respuesta >80% en consultas repetidas

---

### FASE 22 — Optimización y Escalabilidad (v5.0.0)

**Prioridad:** BAJA  
**Estimación:** 30-40h  
**Objetivo:** Preparar la API para alto volumen y escalabilidad horizontal.

| # | Tarea | Detalle |
|---|---|---|
| 22.1 | Repository Pattern | Abstracción de data access en módulos con Service Layer. Evaluar ROI — solo implementar si hay beneficio claro (testing, swappable storage). |
| 22.2 | Database read replicas | Configuración Laravel para MySQL read replicas en queries pesados (reportes, dashboards). |
| 22.3 | Queue monitoring | Laravel Horizon para monitoreo visual de jobs, failed jobs, throughput. |
| 22.4 | ETags + conditional GET | Headers `ETag` + `If-None-Match` para reducir transferencia de datos (304 Not Modified). |
| 22.5 | Database partitioning | Particionado por fecha en tablas de alto volumen (`ventas`, `audit_logs`, `comprobantes_electronicos`). |
| 22.6 | GraphQL endpoint | Endpoint GraphQL opcional con Lighthouse PHP para consultas flexibles (no reemplaza REST). |

**Criterio de aceptación:**
- Read replicas configuradas y testeadas
- Horizon dashboard funcional
- ETags reducen tráfico >30% en endpoints de listado

---

## Deuda Técnica — Auditoría 9 Mar 2026 (Actualizado 13 abr 2026)

Items identificados en la auditoría técnica que no encajan directamente en una FASE pero deben resolverse progresivamente.

| # | Item | Severidad | Detalle | FASE sugerida |
|---|---|---|---|---|
| DT-1 | Timestamps inconsistentes | 🟡 MEDIO | Estandarizar a `creado_en`/`actualizado_en` en: `ZonaGeografica`, `CuentaBancaria`, `PlanillaCcss`, `MovimientoBancario`. Agregar timestamps a `ModeloBus`. | Migración independiente |
| DT-2 | ~~Observers vacíos~~ | ✅ RESUELTO | Eliminados `AsientoContableObserver`, `ClienteObserver`, `VentaObserver` y desregistrados del `ObserverServiceProvider` | FASE 19.7 |
| DT-3 | ~~Factories faltantes~~ | ✅ RESUELTO | Creadas `DataRetentionPolicyFactory` y `GdprDeletionRequestFactory` | FASE 19.7 |
| DT-4 | ~~Campos `float` → `decimal`~~ | ✅ RESUELTO | Verificado: todas las migraciones ya usan `decimal()` para campos monetarios. | Verificado en FASE 18.5 |
| DT-5 | ~~Regex formatos CR~~ | ✅ RESUELTO | `CrTelefono`, `CrIdentificacion` Rules + IBAN regex. Aplicados en 7 FormRequests + 27 tests | FASE 15 |
| DT-6 | ~~35 seeders huérfanos~~ | ✅ RESUELTO | Separados en `MasterDataSeeder` + `DemoDataSeeder`. | FASE 18.5 |
| DT-7 | ~~`shell_exec()` en HealthCheck~~ | ✅ RESUELTO | Ya usa `file_get_contents('/proc/uptime')` y `sys_getloadavg()` — sin `shell_exec()` en código actual | v5.0.1 |
| DT-8 | ~~Distributed tracing~~ | ✅ RESUELTO | OpenTelemetry implementado: `TracingMiddleware` + `config/tracing.php` + Jaeger/Zipkin/OTLP | FASE 22 |
| DT-9 | ~~Imports a modelos inexistentes~~ | ✅ RESUELTO | Eliminado import `App\Models\Comprobante` de `HaciendaIntegrationTest.php`. MetricsController cache hit rate ahora usa Redis INFO stats reales. | v5.0.1 |
| DT-10 | ~~Tests detección N+1~~ | ✅ RESUELTO | Implementado test `NPlusOneDetectionTest` que verifica query counts proporcionales usando PHPUnit | v5.1.0 |
| DT-11 | ~~`tenant_id` en logs~~ | ✅ RESUELTO | Implementado `Log::withContext()` en `LogRequest` para agregar `empresa_id` a todos los logs de manera global | v5.1.0 |

---

## Resumen de Versiones Planificadas

| Versión | Fases | Tipo | Estado |
|---|---|---|---|
| **v3.0.0** | FASE 13 | Cleanup + Factories | ✅ COMPLETADA |
| **v3.0.1** | FASE 17 | Seguridad pre-producción | ✅ COMPLETADA |
| **v3.1.0** | FASE 14 | Tests críticos | ✅ COMPLETADA |
| **v3.1.1** | FASE 14.5 | Correcciones críticas auditoría | ✅ COMPLETADA |
| **v3.2.0** | FASE 15 | Excepciones + Respuestas API | ✅ COMPLETADA |
| **v3.3.0** | FASE 16 | Service Layer + BaseService + DTOs | ✅ COMPLETADA |
| **v4.0.0** | FASE 18 | API Versionado (BREAKING) | ✅ COMPLETADA |
| **v4.1.0** | FASE 19 + 19.7 | Testing avanzado + CI/CD + PHPStan + DTOs | ✅ COMPLETADA |
| **v4.2.0** | FASE 20 | Webhooks + Event-Driven | ✅ COMPLETADA |
| **v4.3.0** | FASE 21 | Reporting Engine + Dashboard | ✅ COMPLETADA |
| **v5.0.0** | FASE 22 | Escalabilidad (Replicas, Horizon, ETags, OTel) | ✅ COMPLETADA |
| **v5.0.1** | Post-auditoría | SSRF, Swagger, tests, deuda técnica | ✅ COMPLETADA |

> **🎉 ROADMAP 100% COMPLETADO** — Todas las 22 fases finalizadas. Proyecto listo para producción.

---

## Notas

- Las estimaciones originales fueron para **1 desarrollador**.
- Todas las fases completadas entre marzo 2026 y abril 2026.
- **Auditoría final (13 abr 2026):** Puntuación 9.2/10 — enterprise-grade.
- Este roadmap se basó en la auditoría del código fuente (6 Mar 2026), auditorías técnicas integrales (9 Mar, 24 Mar, 13 Abr 2026).

---

## FASE 23 — Auditoría Global de Seguridad, Infraestructura y Protocolo Ecosistema (v5.2.0 - Agosto 2026) ✅ COMPLETADA

**Objetivo:** Parchear 100% de vulnerabilidades de seguridad en Composer y PNPM, establecer lineamientos de deployment en Cloudflare/Caddy/PM2 y reforzar las 4 Reglas Fundamentales del Ecosistema.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 23.1 | Parche de seguridad Composer | Actualización de `laravel/framework` (12.67.0), `phpoffice/phpspreadsheet` (5.9.0), `league/commonmark` (2.10.0), `guzzlehttp/guzzle` (7.15.3). 0 vulnerabilidades detectadas en `composer audit`. | ✅ |
| 23.2 | Parche de seguridad PNPM | Configuración de overrides en `package.json` para `axios` (^1.18.1), `postcss` (^8.5.23), `shell-quote` (^1.9.0), `form-data` (^4.0.2), `tar` (^7.5.21). 0 vulnerabilidades detectadas en `pnpm audit`. | ✅ |
| 23.3 | Verificación de Reglas Ecosistema | 1) Multi-Tenancy (`BelongsToTenant` + `empresa_id` en modelos del cliente). 2) Service Layer (controladores delgados e inyección de dependencias en constructor). 3) OpenAPI/Swagger (~97% cobertura activa). 4) Zero Placeholders (código listo para producción). | ✅ |
| 23.4 | Protocolo de Infraestructura Cloudflare | Solución a Error 522 en `api.scisenselab.com` (salud de procesos PM2/Caddy), CNAME/301 redirect para `www.scisenselab.com` y ocultamiento de IP de origen via Proxied records. | ✅ |

---

## FASE 24 — Servidor de Producción: Cloudflare SSL Full & Caddy Proxy Routing (v5.2.1 - Agosto 2026) ✅ COMPLETADA

**Objetivo:** Eliminar error 522 en `api.scisenselab.com`, asegurar persistencia de procesos en PM2 y garantizar conectividad HTTPS con Cloudflare en modo Full SSL.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 24.1 | Enrutamiento Caddy Multi-Domain | Adición de dominios `.com` (`api.scisenselab.com`, `scisenselab.com`, `app.scisenselab.com`, `portal.scisenselab.com`, `mobile.scisenselab.com`) con directiva `tls internal` en `/home/dawnweaber/Workspace/Caddyfile`. | ✅ |
| 24.2 | Persistencia PM2 | Verificación del backend Laravel (`artisan serve --port=8000`) en PM2 (id 0) y guardado persistente con `pm2 save`. | ✅ |
| 24.3 | Alineación SSO & Cookie Domain | Configuración de `SANCTUM_STATEFUL_DOMAINS` en `.env` para permitir autenticación cruzada fluida en `*.scisenselab.com` y `*.scisenselab.local`. | ✅ |
| 24.4 | Verificación Runtime HTTPS | Validación exitosa de TLS 1.3 / HTTP2 proxied a través de Caddy en `https://api.scisenselab.com/api/health/live`. | ✅ |

---

## FASE 25 — Roadmap de Mejoras de Infraestructura y Observabilidad del Ecosistema (v5.3.0 - Q4 2026) 🚀 PLANIFICADO

**Objetivo:** Elevar la resiliencia operativa, seguridad perimetral y trazabilidad de datos en producción.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 25.1 | Middleware CF-Connecting-IP | Garantizar extracción nativa de `CF-Connecting-IP` y `CF-Visitor` en Laravel (`TrustCloudflareProxy` prepended en `bootstrap/app.php`) para que audit logs y rate limiters registren la IP real del cliente. | ✅ |
| 25.2 | Cloudflare Tunnel / Origin TLS | En topología actual con **Cloudflare Tunnel (`cloudflared`) + Vercel**, el cifrado extremo-a-extremo lo provee el túnel (ver `docker/caddy/Caddyfile.tunnel`); Origin Certificates (`docker/caddy/Caddyfile.production`) aplican solo si se migra a VPS con puertos 80/443 expuestos. | ✅ Documentado |
| 25.3 | Auto-Healer Daemon para PM2 | Sentinel centinela creado en `scripts/pm2_auto_healer.sh` para verificación autónoma de `/api/health/live` y auto-reinicio de `senselab-api` vía PM2. | ✅ |
| 25.4 | Horizon & WebSocket Proxy Routing | Configurar proxy pasante en Caddy para `/horizon` y WebSockets con soporte streaming y encabezados proxy. | ✅ |
| 25.5 | Migrador de Tenants Concurrente | Implementar comando Artisan `php artisan tenant:migrate-all --parallel` con pool de hilos y modo secuencial/concurrente verificado. | ✅ |

---

## FASE 25.5 — Hardening Perimetral Caddy/Cloudflare, Portal B2B Real & Runtime de Producción (v5.3.2 - Noviembre 2026) ✅ COMPLETADA

**Objetivo:** Blindar el núcleo central detrás de Caddy, eliminar mocks/closures en rutas para habilitar `route:cache`, completar autenticación B2B por `X-API-Key` y preparar la migración desde `artisan serve` hacia PHP-FPM / FrankenPHP.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 25.6 | Hardening Proxy Trust & Métricas | `config/trustedproxy.php`, validación de peer en `TrustCloudflareProxy` (anti-spoofing), `ProtectMetricsEndpoint` (`metrics.auth`) en `/api/metrics` y `/api/health/metrics`. | ✅ |
| 25.7 | Cierre de Bypass SaaS & Stripe | `EnforceTenantPlanLimits` ligado estrictamente a `$user->empresa_id`; eliminado mock `pm_mock_visa`, firma `STRIPE_WEBHOOK_SECRET` obligatoria en producción y fix `Log::warning()`. | ✅ |
| 25.8 | Portal B2B Real + `route:cache` | Eliminados todos los closures/mocks en `routes/api/tenant.php`, `routes/api.php`, `routes/api/auth.php` y `routes/web.php` → `TenantPortalService`, `TenantDomainService`, modelo `TenantDomain` (`BelongsToTenant`) y `SystemInfoController`. `php artisan route:cache` 100% operativo. | ✅ |
| 25.9 | Autenticación `X-API-Key` & Swagger 100% | `TenantApiKeyService`, middleware `AuthenticateApiKey` (`auth.apikey`), endpoint `GET /api/v5/api-keys/verify`, y atributos `#[OA\*]` completados en `TenantApiKeyController`, `GoogleAuthController`, `AppleAuthController` y nuevos controladores. | ✅ |
| 25.10 | Artefactos Caddy/Tunnel/FrankenPHP & Guard `bcmath` | Creados `docker/caddy/Caddyfile.tunnel` (Cloudflare Tunnel + Vercel), `docker/caddy/Caddyfile.production` (VPS Full Strict + On-Demand TLS), `Dockerfile.frankenphp` y guardia de `bcmath` obligatorio en producción en `bootstrap/app.php`. | ✅ |
| 25.11 | Migración de Runtime Local (`artisan serve` → Docker/FrankenPHP) | Levantar la API con Docker (`Dockerfile.frankenphp` o `docker-compose --profile production up -d`) con `bcmath` + `redis` + colas asíncronas, apuntando `cloudflared` → Caddy (`docker/caddy/Caddyfile.tunnel` en `:8080`). | ⏳ Pendiente en Host |
| 25.12 | Contratos OpenAPI → TypeScript + Seeders + Rutina Diaria | Creados `scripts/export_ts_contracts.mjs` (`pnpm run contracts:generate` → `docs/api/senselab-api.types.d.ts`), hardening de `FoundersSeeder`/`UsuarioAdminSeeder`, `scripts/morning_check.sh` y guía `docs/guides/rutina-diaria-ecosistema.md`. | ✅ |

---

## FASE 26 — Sincronización de Módulos Extendidos del ERP (v5.4.0 - Noviembre 2026) ✅ COMPLETADA

**Objetivo:** Consolidar el soporte de endpoints, eventos y auto-contabilizaciones en partida doble para los nuevos subsistemas del ERP Frontend (`app.scisenselab.com`): Nómina CCSS, Compras B2B, Declaraciones Tributarias D-104/D-151 y Conciliación Bancaria SINPE/ACH.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 26.1 | Nómina & RRHH CCSS (`/api/nomina/*`, `/api/empleados`) | Endpoints de colaboradores, cálculo de cargas sociales (10.67% obrero, 26.67% patronal, 37.34% total) y exportación SICERE integrados con el frontend ERP v2.17.0. | ✅ |
| 26.2 | Compras B2B & Kardex (`/api/ordenes-compra`, `/api/inventario/kardex/{productoId}`) | Flujo completo de Órdenes de Compra (`aprobar`, `recibir` parcial/total, `cancelar`, `porProveedor`, `pendientes`), recepción física en `entradas_inventario`, cálculo de costo promedio ponderado en `inventario_productos` y `productos`, pasivos en `cuentas_por_pagar`, asiento contable automático en partida doble y Kardex valorizado. | ✅ |
| 26.3 | Motor de Reportes Fiscales D-104 / D-151 (`/api/reporting/tributario/*`) | Consolidación mensual D-104 (IVA débito vs crédito con desglose por tarifa Ley 9635, notas de crédito y guardado de borrador en `declaraciones_tributarias`), D-151 anual para terceros >= ₡2,500,000 con exportación CSV y resumen tributario anual (`TaxReportingService` + `TaxReportingController`). | ✅ |
| 26.4 | Conciliación Bancaria SINPE / ACH (`/api/conciliaciones/*`) | Migración y modelo `ConciliacionBancaria` (`BelongsToTenant`), parser CSV deduplicado para BNCR/BCR/BAC, algoritmo de coincidencia 1:1 (referencia SINPE/ACH + monto exacto y ventana ±2 días), conciliación manual e historial auditable (`ConciliacionBancariaService` + `ConciliacionBancariaController`). | ✅ |

---

## FASE 27 — Integridad de Inventario, Regla 2 FormRequests, Rollback Multi-DB y PHPStan Level 8 en Cero (v5.4.1 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Erradicar bugs críticos en el procesamiento de inventario, garantizar 100% de reversibilidad en migraciones (MySQL/PostgreSQL/SQLite), extraer validaciones a `FormRequest` dedicados y restaurar el análisis estático global a **0 errores en PHPStan Level 8**.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 27.1 | Fix crítico `EntradaInventarioService` y `SalidaInventarioService` | Corregida referencia a tabla inexistente `inventarios` (`cantidad_actual`) hacia la tabla real `inventario_productos` (`stock_actual`, `costo_promedio`) con `lockForUpdate()`, cálculo de costo promedio ponderado vía `bcmath`, sincronización de `productos.precio_compra` y eventos `InventarioBajoEvent`. Cubierto por `InventarioProcesarStockTest`. | ✅ |
| 27.2 | Reversibilidad 100% Multi-DB en migraciones | Corregido `down()` de `2026_10_29_082500_upgrade_transport_module_to_tiguanacaste_specs.php` para eliminar `horarios_ruta_empresa_id_index` antes de `dropColumn('empresa_id')`. `MigrationRollbackTest` (`full rollback and remigrate`) 100% verde. | ✅ |
| 27.3 | Cumplimiento estricto Regla 2 (11 nuevos `FormRequest`) | Extraídas validaciones inline a `FormRequest` dedicados en `ConciliacionBancariaController` (3), `TaxReportingController` (3), `TenantPortalController` (3), `TenantApiKeyController` (1) y `TenantDomainController` (1). | ✅ |
| 27.4 | PHPStan Level 8 Global: 174 → 0 errores (850/850 archivos) | Eliminados los 104 falsos positivos de `HasCacheableQueries` + 70 errores tipados en `TransportSelfServiceTicketService`, `TransportSeatHoldingService`, `TenantSubscriptionController`, `GoogleAuthController`, `AppleAuthController`, `AuthController`, `PermisoController`, `TenantMigrateAllCommand`, `Reserva`, `ReservaService`, `TotpService`, `MfaService`, modelos de transporte y DTOs AI. | ✅ |

---

## FASE 28 — Observabilidad de Colas, Workers Multi-Cola Docker y Limpieza Automática de Seat-Holds (v5.4.2 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Garantizar operación resiliente de trabajos asíncronos (Hacienda, webhooks, emails, reportes, importaciones y mantenimiento) con visibilidad administrativa, configuración multi-cola en Docker y liberación automática de bloqueos temporales de asientos.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 28.1 | Auditoría PHPUnit 12 metadata | Verificado 0 anotaciones doc-comment (`@test`, `@dataProvider`, `@group`) restantes en `tests/`; actualizado `docs/KNOWN_WARNINGS.md` como resuelto. | ✅ |
| 28.2 | Observabilidad y gestión de colas (`/api/observabilidad/colas*`) | Creados `QueueObservabilityService`, `QueueObservabilityController` (con atributos PHP 8 `#[OA\*]`) y `RetryFailedJobsRequest` para inspeccionar las 7 colas (`hacienda`, `webhooks`, `emails`, `reports`, `imports`, `maintenance`, `default`), listar `failed_jobs` sanitizados, reintentar jobs y eliminar registros fallidos bajo RBAC (`ver-configuracion`/`editar-configuracion`). | ✅ |
| 28.3 | Hardening de servicios `queue` y `scheduler` en `docker-compose.yml` | Agregadas variables completas de DB/Redis y flags multi-cola priorizados (`--queue=hacienda,webhooks,emails,reports,imports,maintenance,default --tries=3 --backoff=10,30,90 --timeout=120 --max-jobs=500 --max-time=3600`); `scheduler` migrado a `php artisan schedule:work`. | ✅ |
| 28.4 | Limpieza programada de bloqueos de asientos | Creado comando Artisan `transport:release-expired-holds` (`ReleaseExpiredSeatHoldsCommand`) y programado cada 5 minutos en `routes/console.php` con `withoutOverlapping()`. Cubierto por `QueueObservabilityTest` (6/6 tests con `MetricsControllerTest`), PHPStan Level 8 (0/854 errores), `route:cache`, Swagger y contratos TS (379 endpoints). | ✅ |

---

## FASE 29 — Auditoría Multi-Tenancy 100%, FormRequests Críticos y Cobertura OpenAPI PHP 8 al 100% (v5.4.3 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Verificar a nivel de esquema real el cumplimiento 100% de la Regla 1 (`BelongsToTenant` + `empresa_id`), eliminar validaciones inline y mocks residuales en módulos críticos (Reglas 2 y 4), y completar la migración al **100% de atributos OpenAPI PHP 8 (`#[OA\*]`)** en los 108 controladores funcionales (Regla 3).

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 29.1 | Auditoría y fix Multi-Tenancy (`cajas` y `HorarioRuta`) | Detectada y corregida brecha crítica en `cajas` (usaba `BelongsToTenant` sin columna `empresa_id`): creada migración reversible Multi-DB `2026_12_05_000001_add_empresa_id_to_cajas_table.php` con backfill desde `sucursales` + `CajaTest` con aislamiento real entre tenants. Agregado `BelongsToTenant` + `empresa_id` a `HorarioRuta` y `HorarioRutaFactory`. 0 inconsistencias restantes en los >100 modelos (excepto `Usuario` por diseño de autenticación). | ✅ |
| 29.2 | Extracción de 9 `FormRequest` críticos + fin de Stripe Mock | Extraídos `StoreGdprDeletionRequest`, `VerifyGdprIdentityRequest`, `RejectGdprDeletionRequest`, `GenerarHaciendaComprobanteRequest`, `FirmarHaciendaComprobanteRequest`, `ReenviarComprobanteRequest`, `AnularComprobanteRequest`, `SaveTenantPaymentMethodRequest` y `UpgradeTenantSubscriptionRequest` (total: 209 `FormRequest`). Eliminado fallback mock en `TenantSubscriptionController::savePaymentMethod()` (ahora responde `503` si Stripe no está configurado). | ✅ |
| 29.3 | Cobertura OpenAPI PHP 8 al **100% (108/108 controladores)** | Migrados los últimos 10 controladores de `@OA\*` docblocks legacy a atributos PHP 8 `#[OA\*]` y corregidos todos los paths reales en `HealthCheckController`, `MetricsController`, `ComplianceDashboardController`, `GdprController`, `HaciendaController`, `PredictionController`, `AnomalyController`, `CabysController`, `ContentController` y `CreditController` + endpoints de billing en `TenantSubscriptionController`. **0 controladores sin `#[OA\*]` y 0 `OpenApi\Annotations` restantes.** | ✅ |
| 29.4 | Verificación integral en Docker (`senselab_php`) | PHPStan Level 8 **0 errores en 863/863 archivos**, 54/54 tests de regresión pasando (incluyendo `MigrationRollbackTest` 4/4 y `CajaTest` 3/3), `route:cache` OK, Swagger y contratos TypeScript regenerados (**381 endpoints**). | ✅ |

---

## FASE 30 — Corrida Completa 1,733+ Tests, Integridad de Rutas IA/ERP, Bugs CxC/CxP y 5 FormRequests Core (v5.4.4 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Ejecutar la suite completa del repositorio en Docker, eliminar falsos fallos FFI en Pact, reparar 21 rutas registradas rotas (IA + ERP core) y corregir bugs reales detectados en el cálculo de saldos de Clientes y Proveedores.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 30.1 | Suite completa en Docker + guardia `ext-ffi` en Pact | Ejecutados **1,733/1,733 tests Unit & Feature en verde (4,953 aserciones, 0 fallos)**. Añadido guard `extension_loaded('ffi')` en `PactTestCase` y `SenselabCoreApiVerificationTest` para skip limpio sin crash cuando `ext-ffi` no está habilitada. | ✅ |
| 30.2 | Reparación rutas IA + 5 `FormRequest` Core | Reparadas las 4 rutas rotas de `routes/api/ai.php` (`OCRController` `scan`/`scanMultiple`/`schema`/`status` con alias compatibles + `ChatbotController::clearHistory`), migrado `security` a `sanctum`, y extraídos 5 `FormRequest`: `VentaTotalPeriodoRequest`, `CancelarOrdenCompraRequest`, `ScanOcrInvoiceRequest`, `ScanMultipleOcrInvoicesRequest` y `AiChatRequest` (total: **214 `FormRequest`**). | ✅ |
| 30.3 | Restauración de 17 métodos ERP críticos + fixes CxC/CxP | Restaurados con Service Layer + PHP 8 `#[OA\*]`: `BusUnidadController::resumenFlota`, `EntradaInventarioController` (`porProveedor`, `porAlmacen`, `resumenPorTipo`, `pendientes`), `SalidaInventarioController` (`cancelar`, `porCliente`, `porAlmacen`, `resumenPorTipo`, `pendientes`), `AsientoContableController` (`mayorizar`, `validar`), `ClienteController` (`saldo`, `buscarPorIdentificacion`), `ProductoController` (`stock`, `buscarPorCodigo`) y `UsuarioController::toggleActivo`. Corregidos bugs reales en `ClienteService::calcularSaldoPendiente()` (relación `cuentas_cobrar` inexistente y columna `monto_total` → `cuentasPorCobrar()` + `monto_original`) y `ProveedorService::calcularSaldoPendiente()` (`monto_total` → `monto_original`). Rutas rotas reducidas **60 → 39**. | ✅ |
| 30.4 | Test de integridad y verificación Docker | Creado `CoreRoutesAndAiIntegrityTest` (3/3 passed). PHPStan Level 8 **0 errores en 868/868 archivos**, `route:cache` OK, Swagger y contratos TypeScript regenerados (**399 endpoints**). | ✅ |

---

## FASE 31 — Cero Rutas Rotas en Toda la API (677/677), 6 Nuevos Services y Fixes de Producción (v5.4.5 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Eliminar las 39 rutas rotas restantes en los 16 controladores secundarios, crear la capa Service Layer faltante (Regla 2), documentar todos los endpoints con atributos OpenAPI PHP 8 (Regla 3) e implantar una prueba global que garantice **0 rutas rotas** en todo el router de Laravel.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 31.1 | Batch A — Finanzas, Contabilidad, CxC/CxP, Proveedores y Ventas (14 endpoints) | Restaurados con Service Layer + `#[OA\*]`: `VentaController::generatePdfReport` (PDF real con DomPDF + `VentaReportePdfRequest`), `CuentaPorCobrarController::porCliente`, `PagoCuentaCobrarController::porCuenta`, `ProveedorController` (`comprasHistorico`, `buscarPorIdentificacion`), `CuentaPorPagarController` (`porProveedor`, `porVencer`), `PagoCuentaPagarController` (`porCuenta`, `porFormaPago`, `resumenPorFecha`), `CuentaContableController` (`porTipo`, `porCodigo`, `porNaturaleza`) y `ComprobanteRecibidoElectronicoController::resumenPorEstado`. | ✅ |
| 31.2 | Batch B — Cajas, Caja Chica y Tipos de Cambio (15 endpoints) | Creados `CajaService`, `CajaChicaService`, `TipoCambioHistorialService` (conversión exacta `bcmath`) y `ConvertirTipoCambioRequest`; extendido `MovimientoCajaChicaService`. Restaurados los 15 endpoints en `CajaController`, `CajaChicaController`, `MovimientoCajaChicaController` y `TipoCambioHistorialController`. | ✅ |
| 31.3 | Batch C — RRHH/Nómina y Catálogos (10 endpoints) | Creados `NominaEmpleadoService`, `EtiquetaService` y `CabysCatalogoService`; extendido `EmpleadoService`. Restaurados los 10 endpoints en `EmpleadoController`, `NominaEmpleadoController`, `EtiquetaController` y `CabyController`. | ✅ |
| 31.4 | Fixes críticos de producción + Test Global **0 rutas rotas** | Corregidos 4 bugs reales: `TipoCambioHistorial::UPDATED_AT = null` (crash al crear registros), `ComprobanteRecibidoElectronicoService::resumenPorEstadoHacienda()` (`estado_validacion` y `monto_total`), shadowing de `/etiquetas/buscar` en `routes/api/catalogos.php` y `TipoCambioHistorialPolicy::viewAny()`. `CoreRoutesAndAiIntegrityTest` valida **677/677 rutas con 0 rutas rotas**; PHPStan Level 8 **0/876 archivos**, `route:cache` OK, Swagger y contratos TS regenerados (**437 endpoints**). | ✅ |

---

## FASE 32 — Migración Masiva a Regla 2 (Service Layer + FormRequests en 9 Controladores) y Fixes de Producción (v5.4.6 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Eliminar transacciones `DB::beginTransaction()` y validaciones `$request->validate()` inline en 9 controladores de alto uso delegando en sus Services y `FormRequest` dedicados (Regla 2), además de blindar `HasCacheableQueries` para cualquier driver de caché.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 32.1 | Refactor Service Layer + `FormRequest` en 5 controladores con transacciones | Eliminados los 16 `DB::beginTransaction()` y 11 `$request->validate()` de `CajaController`, `CajaChicaController`, `TipoCambioHistorialController`, `EtiquetaController` y `NominaEmpleadoController`, moviendo `crear`/`actualizar`/`eliminar`/`cerrar`/`porFecha` a `CajaService`, `CajaChicaService`, `TipoCambioHistorialService`, `EtiquetaService` y `NominaEmpleadoService` + nuevo `TipoCambioPorFechaRequest`. | ✅ |
| 32.2 | Cableado de `FormRequest` en 4 controladores adicionales | Cableados `Store/UpdateEmpleadoRequest`, `Store/UpdatePagoCuentaCobrarRequest`, `Store/UpdatePagoCuentaPagarRequest` y `Store/UpdateMovimientoCajaChicaRequest`. Inline `$request->validate()` reducidos **36 → 17 (-53%)** y `DB::beginTransaction()` en controladores **45 → 29 (-36%)**. | ✅ |
| 32.3 | 4 fixes reales en FormRequests y `HasCacheableQueries` | Corregido `StoreEmpleadoRequest::withValidator()` (signo negativo en `diffInYears` de Carbon 3), `StorePagoCuentaCobrarRequest` y `StorePagoCuentaPagarRequest` (columna inexistente `saldo_pendiente` → `monto_pendiente`/`monto_original - monto_pagado`) y `HasCacheableQueries` (guard `TaggableStore` para no lanzar `BadMethodCallException` en drivers `file`/`database`). | ✅ |
| 32.4 | Verificación integral en Docker (`senselab_php`) | PHPStan Level 8 **0 errores en 877/877 archivos**, **62/62 tests** en verde en 9 suites Feature (152 aserciones), `route:cache` OK, Swagger y contratos TS sincronizados (**437 endpoints**). | ✅ |

---

## FASE 33 — Cumplimiento 100% de las 4 Reglas del Ecosistema: 0 Validaciones Inline y 0 Transacciones DB en Controladores (v5.4.7 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Eliminar los últimos **17 `$request->validate()`** inline y los últimos **29 `DB::beginTransaction()`** en toda la carpeta `app/Http/Controllers/`, completando la arquitectura Service Layer + `FormRequest` al **100% en los 110 controladores** (99 Services, 223 FormRequests) y cerrando la última anotación docblock `@OA\Get` en `CabysController::getCategories()`.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 33.1 | Batch 1 — Cableado de 7 `FormRequest` en 4 controladores | Alineados y cableados `Store/UpdateCodigoActividadEconomicaRequest`, `Store/UpdateDeduccionLegalRequest`, `Store/UpdateLogAccesoSistemaRequest` y `StoreNotificacionRequest` en `CodigoActividadEconomicaController`, `DeduccionLegalController`, `LogAccesoSistemaController` y `NotificacionController` (-7 `$request->validate()` inline). | ✅ |
| 33.2 | Batch 2 — 5 nuevos Services + 6 nuevos `FormRequest` + 3 fixes | Creados `CategoriaProductoService`, `RegimenTributarioService`, `ArchivoService`, `DetalleVentaService` y `DetalleOrdenCompraService`; creados `Store/UpdateArchivoRequest`, `Store/UpdateDetalleVentaRequest`, `Store/UpdateDetalleOrdenCompraRequest`; corregidos `Store/UpdateCategoriaProductoRequest` (eliminado filtro inexistente `empresa_id` en catálogo global) y `UpdateRegimenTributarioRequest` (`activo`). Refactorizados los 5 controladores (-10 `$request->validate()`, -15 `DB::beginTransaction()`). | ✅ |
| 33.3 | Batch 3 — Extracción de las últimas 14 transacciones DB en 6 controladores | Creados `DetalleEntradaInventarioService`, `DetalleSalidaInventarioService`, `EmpresaService`, `MovimientoBancarioService`, `PagoNominaService` y `TiqueteDetalleService` y refactorizados sus 6 controladores (`DetalleEntradaInventarioController`, `DetalleSalidaInventarioController`, `EmpresaController`, `MovimientoBancarioController`, `PagoNominaController`, `TiqueteDetalleController`). Migrado el último docblock `@OA\Get` en `CabysController::getCategories()` a atributo PHP 8 `#[OA\Get]`. | ✅ |
| 33.4 | Auditoría 0/0 y verificación integral en Docker (`senselab_php`) | Verificado **0 `$request->validate()` inline** y **0 `DB::beginTransaction()`/`DB::transaction()`** en `app/Http/Controllers/`. Total: **99 Services** y **223 FormRequests**. PHPStan Level 8 **0 errores en 894/894 archivos**, **49/49 tests Feature** pasando (152 aserciones, incluyendo `CoreRoutesAndAiIntegrityTest` 677/677 rutas con 0 rotas), `route:cache` OK, Swagger y contratos TS regenerados (**34 schemas / 437 endpoints**). | ✅ |

---

## FASE 34 — 8 Nuevas Suites Feature, 7 Fixes Críticos de Producción y Corrida Global 1,767/1,767 Verde (v5.4.8 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Cubrir con pruebas Feature extremo a extremo los 8 módulos refactorizados en Fase 33 que carecían de suite dedicada, corregir todos los bugs reales de esquema/rutas/middleware detectados al ejercitarlos y ejecutar la suite completa del repositorio en Docker.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 34.1 | 8 nuevas suites Feature (+30 tests, +130 aserciones) | Creadas `RegimenTributarioTest`, `ArchivoTest`, `LogAccesoSistemaTest`, `DetalleVentaTest`, `DetalleOrdenCompraTest`, `DetalleEntradaInventarioTest`, `DetalleSalidaInventarioTest` y `TiqueteDetalleTest` (cubriendo CRUD, 401/422, recálculo de totales, liberación/bloqueo de asientos y descargas privadas). Añadido trait `HasFactory` en `RegimenTributario` y `DetalleOrdenCompra`, y completados los permisos RBAC en `TestCase::seedPermisos()`. | ✅ |
| 34.2 | Montaje de 4 grupos de rutas faltantes + fix binding (`677 → 696` rutas) | Montados en `routes/api/` los recursos ya documentados en OpenAPI: `regimenes-tributarios` (`catalogos.php`), `archivos` + `/archivos/{id}/descargar` (`configuracion.php`), `detalle-ventas` (`ventas.php`), `POST`/`PUT`/`PATCH /tiquetes-detalle` (`transporte.php`). Corregido parámetro de implicit binding `logs-acceso-sistema` (`logAccesoSistema`) y soporte de `{ordenCompraId}` en `DetalleOrdenCompraController::index()`. | ✅ |
| 34.3 | Fixes críticos en middleware de descargas e inventario | Corregido crash 500 en **todas las descargas de archivos (`BinaryFileResponse`/`StreamedResponse`)** reemplazando `$response->status()` / `$response->header()` por `$response->getStatusCode()` / `$response->headers->set()` en `RequestMetricsMiddleware` y `LogRequest`. Corregidas columnas reales (`total_linea`, `costo_unitario`) en `DetalleEntradaInventarioService`, `DetalleSalidaInventarioService` y sus `FormRequest`, y la relación eager-load rota `producto.categoriaProducto` → `producto.categoria` en ambos controladores. | ✅ |
| 34.4 | Verificación global completa en Docker (`senselab_php`) | **Suite completa del repositorio: 1,767/1,767 tests pasando (5,301 aserciones, 0 fallos; 35 skipped solo Pact `ext-ffi` y Hacienda Sandbox sin credenciales)**, **696/696 rutas con 0 rotas**, PHPStan Level 8 **0 errores en 894/894 archivos**, `route:cache` OK, Swagger y contratos TypeScript regenerados (**34 schemas / 437 endpoints**). | ✅ |

---

## FASE 35 — Consistencia RBAC al 100% entre Policies, Middleware de Rutas y Seeders de Producción (v5.4.9 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Eliminar cualquier riesgo de `403 Forbidden` inesperado en producción sincronizando el 100% de permisos verificados por Policies y middleware de rutas contra `PermisosSeeder`/`RolesSeeder`, desbloquear `Super Administrador` en las 16 Policies que solo aceptaban `Administrador`, y corregir bugs reales de Carbon 3 / timestamps en Policies financieras.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 35.1 | Alineación de 16 Policies (`BasePolicy` + 15 Policies legacy) | Actualizadas `RegimenTributarioPolicy`, `ArchivoPolicy`, `DetalleVentaPolicy`, `DetalleOrdenCompraPolicy`, `CajaPolicy`, `EtiquetaPolicy`, `TipoCambioHistorialPolicy`, `MovimientoCajaChicaPolicy`, `NominaEmpleadoPolicy`, `PagoCuentaCobrarPolicy`, `PagoCuentaPagarPolicy`, `ConsecutivoFePolicy`, `AuditoriaActividadPolicy`, `NotificacionPolicy`, `SesionUsuarioPolicy` y `BasePolicy::forceDelete()` para aceptar permisos estándar `{accion}-{modulo}` (manteniendo retrocompatibilidad dot-notation) y reconocer tanto `Administrador` como `Super Administrador`. | ✅ |
| 35.2 | Fixes reales en Policies (Carbon 3 y `creado_en`) | Corregido crash de puntero nulo `$model->created_at->isToday()` → `$model->creado_en` en `TipoCambioHistorialPolicy` y `MovimientoCajaChicaPolicy`. Corregido bug de seguridad Carbon 3 (`diffInDays` con signo negativo permitiendo borrar pagos antiguos > 30 días) usando `abs((float) now()->diffInDays(...))` en `PagoCuentaCobrarPolicy` y `PagoCuentaPagarPolicy`. | ✅ |
| 35.3 | Matriz completa RBAC en `PermisosSeeder` y sync en `RolesSeeder` | Expandido `PermisosSeeder` de 76 → **378 permisos idempotentes** (89 módulos CRUD × 4 + 22 permisos especiales/de ruta) cubriendo el **100% de Policies y middleware `permission:`** (0 faltantes). Actualizado `RolesSeeder` para sincronizar idempotentemente todos los permisos activos en `roles_permisos` a `Super Administrador` y `Administrador` (actualizado `SeederIntegrityTest` con idempotencia de `roles_permisos`). | ✅ |
| 35.4 | Blindaje automático `RbacConsistencyTest` y verificación Docker | Creado `tests/Feature/RbacConsistencyTest.php` que audita el 100% de rutas y `BasePolicy` contra `MasterDataSeeder`, verifica sync completo de `Super Administrador`/`Administrador`, denegación a usuarios sin permisos y regresión Carbon 3. Verificado en Docker: **78/78 tests passing (1,525 aserciones)** en las 13 suites RBAC/Seeders/Policies, PHPStan Level 8 **0 errores en 894/894 archivos** y `route:cache` OK. | ✅ |

---

## FASE 36 — Hardening Carbon 3, Corrección de 9 Crashes SQL (`creado_en`/IA/GDPR) y 100% Policies Registradas (v5.4.10 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Auditar todo `app/` en busca de bugs silenciosos de Carbon 3 (`diffInDays` con signo negativo), referencias SQL a `created_at` en tablas que usan `creado_en`, consultas rotas contra el esquema real en servicios IA/GDPR, y completar el registro explícito del 100% de las Policies en `AuthServiceProvider`.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 36.1 | Fixes Carbon 3 (`diffInDays` sin signo) | Corregidos 3 cálculos que devolvían valores negativos en Carbon 3: `Presupuesto::duracionDias()`, `PeriodoNomina::duracionDias()` y `ComplianceDashboardService::getAverageProcessingTime()` (`abs(diffInDays)`). Además corregido crash `Builder::recent()` inexistente en `ComplianceDashboardService::getGdprComplianceReport()` → `orderByDesc('last_execution_at')`. | ✅ |
| 36.2 | Corrección de crashes SQL `created_at` → `creado_en` y esquema IA | Corregidas consultas contra columnas inexistentes en 5 componentes: `MovimientoBancarioController::index()`, `AuditoriaActividadController::exportar()`, `DetalleAsientoController` (`index` con whitelist anti-SQLi + mapeo `created_at`→`creado_en`, `porCuenta`, `libroMayor`), `ChatbotService::getCustomerStats()` (`clientes.creado_en`) y los 5 detectores de `AnomalyDetectionService` (`ventas.fecha_venta`, `monto_total_venta`, `eliminado`, `creado_en`, `detalle_ventas.monto_descuento`/`subtotal_linea`, join `movimientos_caja_chica`↔`caja_chica` y filtros multi-DB compatibles con MySQL/PostgreSQL/SQLite). | ✅ |
| 36.3 | Registro explícito 100% de Policies en `AuthServiceProvider` | Registradas las 24 Policies restantes en `AuthServiceProvider::$policies` (`Archivo`, `AuditoriaActividad`, `Caja`, `ComprobanteElectronicoFe`, `ConfiguracionApi`, `ConsecutivoFe`, `DetalleOrdenCompra`, `DetalleVenta`, `EntidadEtiqueta`, `Etiqueta`, `FeCertificadoDigital`, `FeLineaDetalle`, `MovimientoCajaChica`, `NominaEmpleado`, `Notificacion`, `PagoCuentaCobrar`, `PagoCuentaPagar`, `RegimenTributario`, `Reserva`, `RolPermiso`, `RolUsuario`, `SesionUsuario`, `TipoCambioHistorial`, `UnidadMedida`) → **0 Policies sin registro explícito**. | ✅ |
| 36.4 | Suite de regresión y verificación en Docker (`senselab_php`) | Creado `tests/Feature/ProductionHardeningRegressionTest.php` (+5 tests). Verificados **29/29 tests passing (163 aserciones)** en 5 suites (`ProductionHardeningRegressionTest`, `DetalleAsientoTest`, `MovimientoBancarioTest`, `RbacConsistencyTest`, `SeederIntegrityTest`), `route:cache` OK y PHPStan Level 8 **0 errores en 894/894 archivos**. | ✅ |

---

## FASE 37 — Fixes SQL Multi-DB en 3 Servicios IA y 26 API Resources con Timestamps Reales (v5.4.11 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Eliminar todos los crashes SQL contra columnas/tablas inexistentes en los servicios restantes de IA (`CreditScoringService`, `CabysClassifierService`, `PredictionService` — impulsados por Google Gemini) y corregir los 26 `API Resources` que devolvían `created_at: null` / `updated_at: null` al consultar modelos con `creado_en`/`actualizado_en`.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 37.1 | Fixes SQL multi-DB en `CreditScoringService` | Corregido `ventas.deleted_at` → `eliminado = false`, `cuentas_por_cobrar.saldo` → `monto_pendiente` (cálculo multi-DB de vencimientos y días de mora sin `NOW()`/`DATEDIFF()`), y join `pagos_cuentas_cobrar.cuenta_por_cobrar_id` + `pcc.fecha_pago`. | ✅ |
| 37.2 | Fixes SQL en `CabysClassifierService` y `PredictionService` | En `CabysClassifierService`: corregido `cabys.impuesto` → `impuesto_iva_predeterminado as impuesto` en `searchCabys`, `getCabysInfo`, `searchExactMatch` y `searchByKeywords`. En `PredictionService`: reescrito `getLowStockAlerts()` usando `inventario_productos` + `almacenes` (en lugar de tabla inexistente `inventarios` y eliminando producto cartesiano almacenes×ventas) y `analyzeSalesTrends()` usando `categorias_productos` + `detalle_ventas.subtotal_linea` con agregación multi-DB. | ✅ |
| 37.3 | 26 API Resources con timestamps reales (`creado_en`/`actualizado_en`) | Corregidos los 26 Resources que leían `$this->created_at`/`$this->updated_at` devolviendo `null` (`Archivo`, `AsientoContable`, `AuditoriaActividad`, `BusUnidad`, `ComprobanteRecibidoElectronico`, `Configuracion`, `CuentaBancaria`, `DetalleAsiento`, `DetalleEntradaInventario`, `DetalleOrdenCompra`, `DetallePresupuesto`, `DetalleSalidaInventario`, `DetalleVenta`, `HorarioRuta`, `LogAccesoSistema` [incl. `fecha_acceso`], `MovimientoBancario`, `Notificacion` [incl. `tiempo_transcurrido`], `PagoNomina`, `Pago`, `PlanillaCcss`, `Presupuesto`, `Ruta`, `TasaImpuesto`, `TipoCuenta`, `TiqueteDetalle`, `ZonaGeografica`), manteniendo intactas las claves JSON para frontends. | ✅ |
| 37.4 | Regresión automatizada y verificación en Docker (`senselab_php`) | Extendido `ProductionHardeningRegressionTest` (+2 tests cubriendo los 3 servicios IA y blindando **0 Resources** con `created_at` sobre modelos `creado_en`). Verificados **46/46 tests passing (172 aserciones)** en 10 suites, `route:cache` OK y PHPStan Level 8 **0 errores en 894/894 archivos**. | ✅ |

---

## FASE 38 — Auditoría Total SQL en `app/Services/`, 5 Fixes en `ChatbotService` y Certificación Global 1,778/1,778 Verde (v5.4.12 - Diciembre 2026) ✅ COMPLETADA

**Objetivo:** Auditar exhaustivamente todos los servicios y controladores de `app/` contra `deleted_at`, funciones SQL exclusivas de MySQL (`YEAR()`, `MONTH()`, `DATE_FORMAT()`, `DATEDIFF()`, `IFNULL()`) y consultas raw desalineadas con el esquema real, corregir los hallazgos en `ChatbotService` y certificar la suite completa del repositorio en Docker.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 38.1 | Auditoría global SQL multi-DB en `app/Services/` y `app/Http/Controllers/` | Confirmados **0 referencias a `deleted_at`** y **0 funciones SQL exclusivas de MySQL** (`YEAR`/`MONTH`/`DAY`/`HOUR`/`DATE_FORMAT`/`DATEDIFF`/`TIMESTAMPDIFF`/`CONCAT_WS`/`IFNULL`) en los 99 Services y 110 Controllers. Auditadas todas las expresiones `selectRaw`/`whereRaw`/`DB::raw` del sistema. | ✅ |
| 38.2 | Corrección de 5 crashes SQL en `ChatbotService` (Senselab AI / Google Gemini) | Reescritos `getInventoryStatus()` (`inventario_productos` + `almacenes` con `stock_actual`/`costo_promedio` en lugar de `productos.stock`/`precio_costo`), `getPendingInvoices()` (`monto_pendiente` en lugar de `saldo_pendiente`), `getTopProducts()` (`ventas.estado_venta` y `detalle_ventas.subtotal_linea`), `getTopCustomers()` (`ventas.estado_venta`) y `getLowStockProducts()` (`inventario_productos.stock_actual` agrupado por producto). | ✅ |
| 38.3 | Blindaje de regresión en `ProductionHardeningRegressionTest` | Añadido test `chatbot_service_ejecuta_todos_los_reportes_contra_esquema_real` verificando los 5 reportes del chatbot contra el esquema real (8/8 tests en la suite de hardening). | ✅ |
| 38.4 | Certificación global completa en Docker (`senselab_php`) | **Suite completa del repositorio: 1,778/1,778 tests pasando (5,387 aserciones, 0 fallos; 35 skipped solo Pact `ext-ffi` y Hacienda Sandbox sin credenciales)**, PHPStan Level 8 **0 errores en 894/894 archivos**, **696/696 rutas activas (0 rotas)** y `route:cache` OK. | ✅ |

---

## Bloque v5.5 — Integraciones Públicas de Costa Rica (Hacienda, RECOPE, ARESEP y BCCR)

### FASE 39 — Pack Core de APIs Públicas CR (Hacienda + RECOPE) y Sincronización Diaria de Tipo de Cambio (v5.5.0) ✅ COMPLETADA

**Objetivo:** Integrar los endpoints públicos oficiales de Costa Rica (`api.hacienda.go.cr` y `api.recope.go.cr`) mediante capa Service con caché, timeouts, reintentos, OpenAPI PHP 8 (`#[OA\*]`), contratos TypeScript y comando diario programado para automatizar el tipo de cambio en el ERP.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 39.1 | Configuración y `CostaRicaPublicApiService` | Creados `config/costa_rica_apis.php` y `App\Services\CostaRicaPublicApiService` con timeouts, reintentos y caché configurable para Hacienda `/fe/ae`, `/fe/ex`, `/indicadores/tc`, `/fe/cabys` (con hidratación opcional a `cabys`), `/fe/agropecuario`, `/fe/pesca` y RECOPE `/ventas/precio/consumidor` & `/plantel`. | ✅ |
| 39.2 | Controlador, FormRequests, Rutas y OpenAPI PHP 8 | Creados `CostaRicaPublicApiController` + `ConsultarCabysPublicoRequest`, `ConsultarPreciosCombustibleRequest`, `SyncTipoCambioPublicoRequest` + `routes/api/cr.php` (7 endpoints bajo `/api/cr/*` con `#[OA\*]` y RBAC `ver-catalogos`/`ver-tipos_cambio`/`editar-tipos_cambio`). | ✅ |
| 39.3 | Comando programado `cr:sync-exchange-rate` | Creado `SyncExchangeRateCommand` y programado diariamente a las `06:15` (`America/Costa_Rica`) en `routes/console.php` para poblar `tipos_cambio_historial` (`USD → CRC` y `EUR → CRC`) de forma idempotente multi-DB. | ✅ |
| 39.4 | Tests `Http::fake()`, PHPStan Level 8 y Contratos TS | Creado `tests/Feature/CostaRicaPublicApiTest.php` (+8 tests sin red real). Verificados **23/23 tests passing (196 aserciones)** con `CoreRoutesAndAiIntegrityTest` (**703/703 rutas, 0 rotas**), `RbacConsistencyTest` y `ProductionHardeningRegressionTest`, PHPStan Level 8 **0 errores en 900/900 archivos**, `route:cache` OK, Swagger y contratos TS regenerados (**34 schemas / 444 endpoints**). | ✅ |

---

### FASE 40 — Enriquecimiento Activo del ERP con APIs CR (FE v4.4, Onboarding y Flotilla) (v5.5.1) ✅ COMPLETADA

**Objetivo:** Conectar `CostaRicaPublicApiService` directamente dentro de los flujos de negocio del ERP para reducir errores humanos, rechazos de Hacienda y mejorar el costeo operativo.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 40.1 | Validación oficial de exoneraciones en FE v4.4 | Implementado `ComprobanteElectronicoService::validarExoneracionParaComprobante()` + `ValidarExoneracionFeRequest` + `POST /api/comprobantes/validar-exoneracion` (`ComprobanteElectronicoController::validarExoneracion`, `#[OA\Post]`): verifica en vivo contra Hacienda `/fe/ex` existencia, vigencia, cédula de receptor y códigos CAByS autorizados. | ✅ |
| 40.2 | Autocompletado fiscal de Clientes y Proveedores | Implementado `enriquecerDesdeHacienda()` en `ClienteService` y `ProveedorService` + endpoints `POST /api/clientes/{cliente}/enriquecer-hacienda` y `POST /api/proveedores/{proveedor}/enriquecer-hacienda` (`#[OA\Post]`): consulta `/fe/ae`, retorna régimen, actividades económicas y estado tributario, y aplica cambios atómicamente en `DB::transaction()` cuando `aplicar=true` con detalle `cambios_aplicados`. | ✅ |
| 40.3 | Fallback vivo de CAByS local → Hacienda `/fe/cabys` | Implementado `CabysCatalogoService::obtenerOHidratar()` integrado en `GET /api/cabys/{codigo}` (`CabyController::show`, acepta ID local o código CAByS de 13 dígitos) y fallback automático en `CabysClassifierService::getCabysInfo()` que hidrata la tabla local `cabys` desde Hacienda cuando un código no existe localmente. | ✅ |
| 40.4 | Estimador de costo de combustible por viaje en Transporte | Implementado `RutaService::estimarCostoCombustible()` (cálculo exacto `bcmath` con precios oficiales vigentes RECOPE) + `EstimarCombustibleRutaRequest` + `GET /api/rutas/{id}/estimar-combustible` (`RutaController::estimarCombustible`, `#[OA\Get]`). | ✅ |
| 40.5 | Tests `Http::fake()`, PHPStan Level 8 y Contratos TS | Creado `tests/Feature/CostaRicaErpEnrichmentTest.php` (+4 tests integrales sin red real) y estabilizado `RbacConsistencyTest` (`forma_pago_id` determinístico). Verificados **59/59 tests passing** en las 8 suites relacionadas (`CostaRicaErpEnrichmentTest`, `CostaRicaPublicApiTest`, `CoreRoutesAndAiIntegrityTest`, `RbacConsistencyTest`, `ClienteTest`, `ProveedorTest`, `RutaTest`, `CabysTest`), PHPStan Level 8 **0 errores en 902/902 archivos**, `route:cache` OK, Swagger y contratos TS regenerados (**34 schemas / 449 endpoints**). | ✅ |

---

### FASE 41 — ARESEP Transporte Público y BCCR Histórico Multi-Indicador (v5.5.2) ✅ COMPLETADA

**Objetivo:** Conectar los servicios abiertos de ARESEP para auditoría regulatoria del módulo de Transporte (TIG) y el Web Service del BCCR para series históricas de tipo de cambio, Tasa Básica Pasiva (TBP) e inflación.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 41.1 | Conector OData/WCF ARESEP (`PliegoTarifario.svc` y `Autobus.svc`) | Creado `AresepTransportService`, `ConsultarAresepPliegoRequest`, `AuditarTarifaRutaAresepRequest` y endpoints con OpenAPI PHP 8: `GET /api/cr/aresep/pliego-tarifario`, `GET /api/cr/aresep/paradas` y `GET /api/rutas/{id}/auditar-tarifa-aresep` (comparativa `bcmath` de `Ruta::tarifa_base` contra tarifa máxima oficial ARESEP con estado `conforme` / `excede_tarifa_autorizada`). | ✅ |
| 41.2 | Cliente BCCR (`wsindicadoreseconomicos.asmx`) | Creado `BccrIndicadoresService` (opcional vía `BCCR_TOKEN`/`BCCR_EMAIL` en `config/costa_rica_apis.php` y `.env.example`), `ConsultarBccrIndicadorRequest`, `SyncBccrTipoCambioRequest` y endpoints `GET /api/cr/bccr/indicadores` (soporta códigos numéricos y alias `tc_compra=317`, `tc_venta=318`, `tbp=423`, `tpm=3541`, `ipc=25482`, parseo seguro XML doblemente escapado + resumen estadístico) y `POST /api/cr/bccr/tipo-cambio/sincronizar-historico` (persistencia idempotente multi-DB en `tipos_cambio_historial`). | ✅ |
| 41.3 | Verificación integral y sincronización de contratos | Creado `tests/Feature/AresepAndBccrIntegrationTest.php` (+5 tests `Http::fake()`). Verificados **34/34 tests passing (289 aserciones)** en 6 suites, `route:cache` OK, PHPStan Level 8 **0 errores en 908/908 archivos**, Swagger y contratos TypeScript regenerados (**34 schemas / 454 endpoints**). | ✅ |

---

## Bloque v5.6 — Auditoría, Corrección y Optimización de Código y Documentación Más Antiguos (Legacy Sweep)

**Criterio de selección (verificado por historial `git log`):** archivos y secciones con **9 a 13+ meses sin modificación** (noviembre 2025 – marzo 2026), donde suelen acumularse desalineaciones de esquema, anotaciones heredadas, N+1 silenciosos, código muerto y documentación desactualizada.

### FASE 42 — Modernización de Schemas OpenAPI, API Resources y Código Core Más Antiguo (v5.6.0) ✅ COMPLETADA

**Objetivo:** Auditar, corregir y optimizar los archivos de código de producción más antiguos del repositorio (`app/Http/Schemas/`, `app/Http/Resources/`, `app/Services/`, `app/Models/` y `config/` de nov 2025 – mar 2026) sin romper compatibilidad con los frontends en Vercel.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 42.1 | Auditoría y migración de `app/Http/Schemas/` y `Controller.php` (0 `@OA\` en `app/`) | Migrado el último bloque `@OA\OpenApi`/`@OA\Info`/`@OA\SecurityScheme` del proyecto en `app/Http/Controllers/Controller.php` a atributos PHP 8 (`#[OA\Info]` v5.6.0, `#[OA\Server]`, `#[OA\SecurityScheme]` `sanctum` + `apiKey` B2B). Eliminado `password_hash` expuesto como requerido en `UsuarioSchema.php`. Confirmados **0 `$ref` rotos** en los 34 Schemas. | ✅ |
| 42.2 | Corrección de esquema real y N+1 en los 14 `API Resources` más antiguos | Auditados contra el esquema real MySQL de Docker y corregidos 6 Resources con campos silenciosamente `null`/`0` y N+1: `AlmacenResource` (`inventariosProductos`, `stock_actual`, `costo_promedio`, `es_principal`, `responsable_id`), `ClienteResource` y `ProveedorResource` (`numero_identificacion`, `apellidos`, `plazo_credito_dias`, `limite_credito` conservando aliases retrocompatibles), `OrdenCompraResource` (`fecha_entrega_esperada`, `impuesto_total`, `total_orden`, `subtotal_linea`/`total_linea` + guard `relationLoaded('producto')` anti-N+1), `ProductoResource` (`precio_compra`, `controla_inventario`, `stock_actual`, `codigo_dgt`, `codigo_hacienda` + relación `Producto::inventarios()`) y `CajaResource` (`empresa_id`, `usuario_id`). | ✅ |
| 42.3 | Hardening de `Services` y `Controllers` más antiguos (dic 2025 – mar 2026) | Corregidos bugs reales críticos: `AuditService` (alineado al esquema real `audit_logs`: `action`/`auditable_type`/`auditable_id`, scopes `byAction`/`sensitiveOnly`/`getSummary`, `(clone $query)` en `getStatistics()`, `nombre` del usuario, soporte de listas/mapas de eventos y eliminación de comentario placeholder), `EncryptionService` (precedencia PHP `($config['enabled'] ?? false) && isset(...)`, HMAC determinístico sobre valor plano en `encryptFields`/`getHashForSearch`, `chunkById(100)` en `rotateKey()`), `RateLimitingService` (`:expires_at` para `resetIn()` y manejo null-safe de guest), `SentryService` (`captureException()` dentro de `withScope()`), `AlmacenService` (`where('eliminado', false)` en `listar()` y `desmarcarPrincipales()`), `PeriodoNominaService` (`where('eliminado', 0)` en `resumen()` y limpieza de placeholder). Modernizados `PlanillaCcssController` (nuevo `PlanillaCcssService` + `FormRequest`), `MensajeHaciendaController` (`FormRequest`, 0 `Validator::make`) y `FeCertificadoDigitalController` (+5 atributos `#[OA\*]`). | ✅ |
| 42.4 | Auditoría de `config/` base (nov 2025) y verificación integral | Corregido bug crítico en `config/filesystems.php` añadiendo el disco `'private'` (usado por `FeCertificadoDigitalController::store()` para certificados `.p12`), hardening de `config/mail.php` (`timeout: 15s`, remitente `noreply@scisenselab.com`) y `failover` Redis-first en `config/cache.php`. Creado `tests/Feature/LegacySweepRegressionTest.php` (+5 tests). Verificados **84/84 tests passing (341 aserciones)** en 11 suites, `route:cache` OK, PHPStan Level 8 **0 errores en 909/909 archivos**, Swagger y contratos TS regenerados (**34 schemas / 457 endpoints**). | ✅ |

---

### FASE 43 — Saneamiento y Actualización de Documentación Antigua (`README.md`, `docs/` y Guías) (v5.6.1) ✅ COMPLETADA

**Objetivo:** Auditar y corregir los documentos técnicos más antiguos (desde dic 2025) para eliminar contradicciones, archivar documentación superada y asegurar que toda documentación activa refleje la arquitectura real v5.6+.

| # | Tarea | Detalle | Estado |
|---|---|---|---|
| 43.1 | Auditoría y renovación de `docs/` más antiguos (dic 2025) | Reescritos `docs/api/MODELS_WITH_TRAITS.md` (conteos verificados de los 109 modelos: 57 `BelongsToTenant`, 66 `HasActiveScope`, 65 `HasCustomSoftDeletes`, 64 `HasAuditFields`), `docs/api/README.md` (índice completo + flujo de regeneración OpenAPI/TS) y `docs/README.md` (métricas v5.6.1, eliminación de enlace roto `release_checklist.md`, caracteres corruptos y nota de retiro de CQRS en FASE 13). | ✅ |
| 43.2 | Actualización integral de `README.md` y métricas reales | Sincronizados `README.md` (badge `v5.6.1`, 43/43 fases, integraciones CR v5.5, métricas reales), tabla de conteos en `ROADMAP.md` y bloque de estadísticas en `ESTADO_ACTUAL_PROYECTO.md` con conteos exactos verificados en código y Docker (`110` controllers, `109` modelos, `100` servicios, `230` FormRequests, `82` policies, `119` migraciones, `704` rutas API, `184` archivos de test, `457` endpoints OpenAPI/TS). | ✅ |
| 43.3 | Validación automatizada de enlaces, comandos y contratos | Corregidos los 6 enlaces rotos detectados en `README.md` (`app/Services/Hacienda/Xml/*`, `ConsultarEstadoComprobanteJob`, `ProcesarRespuestaHaciendaJob`, `docs/guides/rutina-diaria-ecosistema.md`, `LICENSE`) alcanzando **0 enlaces rotos** en `README.md`, `docs/README.md` y `docs/api/README.md`. Verificados en Docker: `cr:sync-exchange-rate`, `route:cache`, `l5-swagger:generate`, `pnpm run contracts:generate` (**34 schemas / 457 endpoints**) y PHPStan Level 8 **0 errores en 909/909 archivos**. | ✅ |











