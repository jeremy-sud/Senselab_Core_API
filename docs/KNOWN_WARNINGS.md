# 📋 Warnings Conocidos y Aceptados


---

## 🚨 Incidente de Seguridad — 23 abril 2026

**Clave API de Gemini expuesta en historial git**

- La clave anterior fue encontrada en 3 commits del historial git.
- Acción tomada: **Revocada y reemplazada** por una nueva clave segura configurada únicamente a través de la variable de entorno `GEMINI_API_KEY` en el archivo `.env` (el cual no está comiteado en Git).
- Recomendación: Si el repo fue público, considerar la clave anterior como comprometida y monitorear uso indebido.

**Contraseñas hardcodeadas en seeders (✅ Remediado en v5.3.2)**

- Los seeders `FoundersSeeder` y `UsuarioAdminSeeder` ahora exigen obligatoriamente `ADMIN_PASSWORD`, `FOUNDER2_PASSWORD` y `ADMIN_SEEDER_PASSWORD` en `APP_ENV=production` (lanzando `RuntimeException` si faltan) y ya no imprimen contraseñas en texto plano por stdout. El valor de respaldo solo aplica en entornos no productivos (`local`/`testing`).

---

**Última actualización:** 30 de diciembre de 2026  
**Versión del proyecto:** `v6.3.0` (`sonar.projectVersion=6.3.0`, Bloque 8 técnico `FASE 64` + Tooling/Gates `FASE 65` completados)  
**Tests pasando:** ✅ **`2,061` passed (`8,792` assertions, `33` skipped, `0` failed, `0` deprecations)** en SQLite (`--fail-on-deprecation`) + **`109/109` (`1,112` assertions)** en MySQL 8.0 real  
**PHPStan:** ✅ **Level 8 Puro** (`0` baseline — `phpstan-baseline.neon` eliminado, `0` comodines, `reportUnmatchedIgnoredErrors: true`) — **`[OK] No errors`** en **`932/932` archivos (`100%` `declare(strict_types=1)`)**  
**Formateador:** ✅ **Laravel Pint** (`pint.json`, PSR-12, `0` issues en **`1,531` archivos**)  
**Mutation Testing:** ✅ **Infection PHP `0.32.7` + PCOV** — **`86.73% MSI` / `86.73% Covered MSI`** (`647/746`, `100%` cobertura en 8 módulos críticos)  
**Supply Chain:** ✅ **`0` CVEs** (`composer audit --locked` + `pnpm audit`) + `.github/secret_scanning.yml`  
**Impacto en funcionalidad:** ❌ Ninguno

---

## 📖 Propósito de este Documento

Este documento registra todos los warnings de análisis estático que son **conocidos, revisados y aceptados** por el equipo de desarrollo. Estos warnings NO representan errores de funcionalidad y el código opera correctamente.

### ¿Por qué existen estos warnings?

Los analizadores de código estático como SonarQube aplican reglas genéricas que a veces generan "falsos positivos" en contextos específicos:

- **Anotaciones OpenAPI/Swagger**: Requieren strings literales repetidos por diseño
- **Rutas de Laravel**: El patrón REST CRUD repite paths para diferentes métodos HTTP
- **Convenciones de framework**: Laravel tiene patrones que difieren de aplicaciones genéricas

---

## 🔍 Categorías de Warnings

### 1. S1192 - String Literals Duplicated (~550 warnings)

**Regla SonarQube:** `php:S1192`  
**Descripción:** Define a constant instead of duplicating this literal X times.

#### 1.1 Anotaciones OpenAPI en Controllers

| Tipo de String | Ejemplo | Motivo de Aceptación |
|----------------|---------|---------------------|
| Tags de API | `'Empresas'`, `'Ventas'` | Requerido por Swagger para agrupar endpoints |
| Schemas | `'#/components/schemas/Empresa'` | Referencias a modelos OpenAPI |
| Respuestas HTTP | `'Error del servidor'`, `'No autenticado'` | Mensajes estándar de respuesta |
| Descriptions | `'ID de la empresa'`, `'Venta no encontrada'` | Documentación de parámetros |
| Paths | `'/api/ventas/{id}'` | Definición de rutas para OpenAPI |

**Archivos afectados:**
- `app/Http/Controllers/API/EmpresaController.php` (~7 warnings)
- `app/Http/Controllers/API/VentaController.php` (~7 warnings)
- `app/Http/Controllers/API/ClienteController.php` (~5 warnings)
- `app/Http/Controllers/API/ProductoController.php` (~5 warnings)
- `app/Http/Controllers/API/EntradaInventarioController.php` (~5 warnings)
- `app/Http/Controllers/API/MovimientoBancarioController.php` (~3 warnings)
- `app/Http/Controllers/API/OrdenCompraController.php` (~2 warnings)
- ... y ~75 controllers más

**Total estimado:** ~400 warnings en Controllers

#### 1.2 Rutas en `routes/api/`

| Tipo de String | Ejemplo | Motivo de Aceptación |
|----------------|---------|---------------------|
| Paths con parámetros | `'/empresas/{empresa}'` | Convención REST (GET, PUT, DELETE usan mismo path) |
| Paths de recursos | `'/productos/{producto}'` | Patrón estándar Laravel Resource Routes |

**Archivos afectados:** **19 archivos** en `routes/api/` (particionados por módulo; `773` rutas `/api/*`, `779` totales)

**Total estimado:** ~80 warnings en `routes/`

---

### 2. S138 - Function Too Long (YA NO APLICA ✅)

**Regla SonarQube:** `php:S138`  
**Estado anterior:** 1 warning en `routes/api.php` (775 líneas).  
**Estado actual:** ✅ **Resuelto** — Las rutas fueron particionadas en **19 archivos** independientes bajo `routes/api/`. El archivo `routes/api.php` principal ahora tiene **113 líneas** y `php artisan route:cache` compila con `0` closures.

La regla de supresión S138 permanece en `sonar-project.properties` como precaución.

---

### 3. PHPUnit Metadata Deprecation Warnings (YA NO APLICA ✅)

**Tipo:** Deprecation Warning de PHPUnit 12  
**Estado anterior:** ~367 warnings por anotaciones `@test` en doc-comments en 41 clases de test.  
**Estado actual:** ✅ **Resuelto y verificado (`v6.0.0 GA`)** — `php artisan test --fail-on-deprecation` exige `0` deprecations en toda la suite (`1,976+` tests en verde); todas las pruebas utilizan atributos PHP 8 (`#[Test]`) o prefijo `test_*`.

### 4. PHPStan Level 8 Puro — `phpstan-baseline.neon` Erradicado (YA NO APLICA ✅ — FASE 60)

**Tipo:** Deuda de tipado estricto registrada históricamente en `phpstan-baseline.neon`  
**Estado anterior:** `3,190` entradas en FASE 55 → `3,034` en `v6.0.0 GA` → `595` en FASES 58–59.  
**Estado actual (`v6.1.0` — FASE 60):** ✅ **Erradicado por completo (`0` errores, `phpstan-baseline.neon` eliminado del repositorio)** — `0` supresiones comodín, `0` `ignoreErrors:`, `reportUnmatchedIgnoredErrors: true`, `declare(strict_types=1);` al **`100%` (`898/898` archivos en `app/`)** y gate permanente `MAX_ALLOWED_BASELINE_ERRORS = 0` en `scripts/check-phpstan-baseline.php` y `AntigravityRulesComplianceTest`.

---

## ⚙️ Configuración de Supresión

### SonarQube Server (`sonar-project.properties`)

```properties
# Reglas ignoradas por contexto específico
sonar.issue.ignore.multicriteria=e1,e2,e3,e4,e5,e6

# S1192 en Controllers (OpenAPI annotations)
sonar.issue.ignore.multicriteria.e4.ruleKey=php:S1192
sonar.issue.ignore.multicriteria.e4.resourceKey=**/Controllers/**

# S1192 en routes (Laravel convention)
sonar.issue.ignore.multicriteria.e5.ruleKey=php:S1192
sonar.issue.ignore.multicriteria.e5.resourceKey=**/routes/**

# S138 en routes (large route files)
sonar.issue.ignore.multicriteria.e6.ruleKey=php:S138
sonar.issue.ignore.multicriteria.e6.resourceKey=**/routes/**
```

### SonarLint Local (`.sonarlint/settings.json`)

```json
{
  "rules": {
    "php:S1192": { "level": "off" },
    "php:S138": { "level": "off" }
  }
}
```

---

## 📊 Resumen Ejecutivo

| Categoría | Cantidad | Severidad | Estado |
|-----------|----------|-----------|--------|
| S1192 en Controllers (OpenAPI) | ~400 | ⚪ Info | Suprimido en SonarQube (`6.3.0`) |
| S1192 en routes (REST paths) | ~80 | ⚪ Info | Suprimido en SonarQube (`6.3.0`) |
| S138 en `routes/api.php` | 0 | ✅ | **Resuelto** (`19` archivos modulares, `113` líneas en `routes/api.php`) |
| PHPUnit Metadata / Deprecations | 0 | ✅ | **Resuelto** (`--fail-on-deprecation` = `0`) |
| PHPStan Level 8 Puro | 0 errores | ✅ | **Erradicado** · `0` baseline (`phpstan-baseline.neon` eliminado) · `0` comodines · `932/932` (`100%` `strict_types=1`) |
| Laravel Pint PSR-12 | 0 issues | ✅ | `pint --test` PASS en `1,531` archivos y exigido en CI |
| Mutation Testing (`Infection`) | 86.73% MSI | ✅ | `647/746` killed (`100%` cobertura en núcleo crítico, gate `--min-msi=75 --min-covered-msi=85`) |

---

## ✅ Verificación de Estado del Código (en Docker)

```bash
# Tests automatizados (SQLite en memoria, sin deprecations)
docker compose exec -T php php artisan test --fail-on-deprecation
# Resultado: 2,014 passed, 35 skipped, 0 failed (8,427 assertions, 0 deprecations) ✅

# PHPStan Level 8 Puro + gate cero baseline/comodines
docker compose exec -T php vendor/bin/phpstan analyse --configuration=phpstan.neon --memory-limit=2G
docker compose exec -T php php scripts/check-phpstan-baseline.php
# Resultado: [OK] No errors (898 archivos, deuda = 0 / 0 max, sin phpstan-baseline.neon) ✅

# Formato de código global (Laravel Pint PSR-12)
docker compose exec -T php vendor/bin/pint --test app/ tests/ database/ config/ routes/ scripts/
# Resultado: PASS (1,486 archivos, 0 style issues) ✅
```

---

## 📅 Historial de Revisiones

| Fecha | Revisado Por | Notas |
|-------|--------------|-------|
| 2026-12-30 | Senselab Core API | Cierre **`v6.3.0`** (Bloque 8: `FASE 64` + Tooling/Gates `FASE 65`): OpenTelemetry SDK `1.21.0` + OTLP/HTTP `1.8.0` real (`traceparent` W3C, Octane safe), `ColdArchiveService` + `compliance:cold-archive`/`cold-restore` (CNPT 5 años + SHA-256) + k6 `load-read-write-split.js`, `ops:verify-cutover-readiness`, `api:sunset-readiness`, `.github/secret_scanning.yml`, `0` CVEs, PHPStan L8 puro en `932/932` archivos y Pint PASS en `1,531` archivos |
| 2026-12-29 | Senselab Core API | Cierre **`v6.2.0`** (FASES 61–63 / Bloque 7): descomposición modular de los 10 God Services (`0` > 750 LOC) + `DataRetentionPolicy` (`198 LOC`), unificación `Api/V1` → `API`, telemetría Pre-Sunset `ADR-002` (Prometheus + `/api/observabilidad/deprecations`), retiro reversible de `hacienda_comprobantes`, Pact Provider CI (`ext-ffi`) + k6 smoke staging, `0` CVEs (`egulias/email-validator 4.0.7`, `league/commonmark 2.12.1`, `masterminds/html5 2.15.1`, `axios ^1.22.0`), PHPStan L8 puro en `926/926` archivos y Pint PASS en `1,521` archivos |
| 2026-12-20 | Senselab Core API | Cierre **`v6.1.0`** (FASE 60 / Bloque 6): erradicación total de `phpstan-baseline.neon` (`595 → 0`, Level 8 puro en `898/898` archivos), retiro de 2 traits muertos, `BcMath` helper, Mutation Testing `86.73% MSI / Covered MSI` (`647/746`), `0` CVEs (`symfony/* 7.4.27`, `guzzle 7.19.1`, `vite 7.3.8`) y Pint PASS en `1,486` archivos |
| 2026-12-16 | Senselab Core API | Actualización `v6.0.0 GA` (FASES 58–59): PHPStan baseline `3,034 → 595` (`-80.4%`), `declare(strict_types=1)` al `100%` (`899/899` en `app/`), Pint PSR-12 global `0` issues (`1,481` archivos), `110/110` modelos con factory y workflows CI reparados |
| 2026-12-15 | Senselab Core API | Actualización `v5.10.0` — FASES 44–56: PHPStan L8 Honesto (`0` comodines, `897` archivos, `baseline = 3,190`), `1,970` tests (`--fail-on-deprecation`) + `123/123` MySQL 8.0, `19` archivos `routes/api/`, Pint PSR-12 |
| 2026-12-05 | Senselab Core API | Actualización v5.4.2 — FASE 28: PHPUnit 12 metadata 0 warnings, PHPStan Level 8 0/854 archivos |
| 2026-03-24 | Jeremy Arias Solano | Actualización v3.3.0 — 997 tests, mismos warnings aceptados |
| 2026-03 | Jeremy Arias Solano | Reescritura completa — v2.8.0, rutas particionadas, PHPStan Level 8 |
| 2025-12-05 | GitHub Copilot | Creación inicial del documento |

---

## 🔄 Política de Actualización

Este documento debe actualizarse cuando:

1. Se agreguen nuevos controllers con anotaciones OpenAPI
2. Se modifique significativamente el archivo de rutas
3. Se actualice a una versión mayor de PHPUnit
4. Se agreguen nuevas reglas de supresión en SonarQube
5. Se resuelva algún warning listado aquí

---

**Nota:** Los warnings aquí documentados NO son bugs ni vulnerabilidades de seguridad. Son sugerencias de mejora de código que, en el contexto específico de este proyecto (Laravel API con Swagger), representan falsos positivos o decisiones de diseño aceptadas. Pero si en algún momento se decide refactorizar para eliminar estos warnings, se debe actualizar este documento y la configuración de supresión correspondiente.