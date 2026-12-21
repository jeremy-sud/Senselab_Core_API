# 🚀 Testing, CI/CD, Despliegue, Performance, Seguridad y Monitoreo

> Documento complementario al [README principal](../../README.md). Centraliza las referencias operativas del proyecto: ejecución de tests, workflows CI/CD, despliegue (Docker y tradicional), optimización/benchmarks, medidas de seguridad y logging/monitoreo.

---

## 📋 Tabla de Contenidos

* [Testing](#-testing)
* [CI/CD Pipeline y Quality Gates](#-cicd-pipeline-y-quality-gates)
* [Despliegue](#-despliegue)
* [Performance y Escalabilidad](#-performance-y-escalabilidad)
* [Seguridad](#-seguridad)
* [Logging y Monitoreo](#-logging-y-monitoreo)

---

## 🧪 Testing

El proyecto cuenta con una suite completa de **`2,014` tests pasando (`8,427` aserciones, `0` fallos, `0` deprecaciones)** verificada en el contenedor Docker `senselab_php` (`PHP 8.4.28`), complementada con matriz real sobre **MySQL 8.0** y **PostgreSQL 16**, más Mutation Testing con Infection (`86.73% MSI`).

*(Nota: los `35` tests marcados como skipped corresponden a contratos Pact sin `ext-ffi` y tests E2E sandbox de Hacienda sin credenciales).*

### Base de Datos de Testing

Por defecto `phpunit.xml` utiliza SQLite en memoria para velocidad local, mientras que `phpunit.mysql.xml` y `phpunit.pgsql.xml` ejecutan la suite contra **MySQL 8.0** y **PostgreSQL 16** reales en CI y verificación local (`make test-mysql` / `make test-pgsql`):

```env
DB_CONNECTION=testing
```

### Ejecutar Tests

```bash
# Todos los tests (recomendado vía Docker con ext-bcmath)
make test
# o directamente en el contenedor:
docker compose exec -T php php artisan test

# Tests específicos
docker compose exec -T php php artisan test --filter=FacturacionElectronicaE2ETest
docker compose exec -T php php artisan test --filter=ProductoTest
docker compose exec -T php php artisan test --filter=AuthTest

# Con cobertura
make test-coverage
# o
docker compose exec -T php vendor/bin/phpunit --coverage-html coverage

# Tests en modo CI
make ci-test
```

### Estructura de Tests

```text
tests/
├── TestCase.php                                    # Base con helpers (PermisosSeeder)
├── Feature/                                        # Tests de integración (134 archivos)
├── Unit/                                           # Tests unitarios (79 archivos)
├── Architecture/                                   # Guardianes arquitectónicos (1 archivo)
├── Contract/                                       # Contract tests Pact PHP (7 archivos)
└── Load/                                           # Tests de carga k6 (5 archivos)
```

> 📖 Guía extendida: [TESTING\_GUIDE.md](TESTING_GUIDE.md)

---

## 🔄 CI/CD Pipeline y Quality Gates

El proyecto utiliza **GitHub Actions** con **9 workflows** automatizados en `.github/workflows/`:

* `ci-cd.yml` — Pipeline principal con MySQL 8.0 real (`phpunit.mysql.xml`)
* `tests.yml` — Matriz automatizada PHPUnit (SQLite + MySQL 8.0 + PostgreSQL 16 + `--fail-on-deprecation`)
* `phpstan.yml` — Análisis estático PHPStan Nivel 8 Puro (`0` baseline)
* `code-analysis.yml` — Calidad de código SonarQube y formateo PSR-12 con Laravel Pint (`pint --test`)
* `contract-tests.yml` — Contratos Pact PHP
* `mutation-testing.yml` — Mutation testing con Infection PHP (`--min-msi=75 --min-covered-msi=85`)
* `e2e-hacienda.yml` — Pruebas E2E Hacienda Sandbox
* `deploy-staging.yml` — Despliegue a staging
* `deploy-production.yml` — Despliegue a producción

### Quality Gates Verificados (`v6.1.0`)

| Métrica | Umbral | Actual (`v6.1.0`) |
| --- | --- | --- |
| Tests Passing (`PHPUnit`) | 100% | ✅ `2,014` passing (`0` failed / `0` deprecations en SQLite) + matriz MySQL 8.0 / PG 16 |
| PHPStan Nivel 8 | Puro (`0` errores) | ✅ `[OK] No errors` (`898/898` archivos, `0` comodines, `0` baseline, `100%` `strict_types=1`) |
| Laravel Pint PSR-12 | `0` issues | ✅ `0` issues en `1,486` archivos |
| Mutation Testing (`Infection`) | `>= 75%` MSI | ✅ **`86.73% MSI / Covered MSI`** (`647/746`) |
| Consistencia SemVer SSOT | 100% | ✅ `VERSION` (`6.1.0`) ↔ `AppVersion` / OpenAPI / TS / Docker / K8s (`make version-check`) |
| `composer audit --locked` | 0 CVEs | ✅ **0 vulnerabilidades / 0 abandonados** |
| `pnpm audit` | 0 CVEs | ✅ **0 vulnerabilidades** |
| `route:cache` | OK | ✅ `779` rutas (`773` `/api/*`, `0` closures) |
| OpenAPI / Contratos TS | Sync | ✅ `455` paths / `680` ops / `34` schemas (`0` fantasma, `OpenApiRouterParityTest`) |
| Multi-Tenant Isolation | 100% | ✅ **63/63 modelos `BelongsToTenant`** certificados |

### Comandos Locales de Calidad

```bash
# Auditoría de seguridad en dependencias
composer audit --locked
pnpm audit

# Análisis estático, formato, paridad SemVer y pruebas en Docker
docker compose exec -T php php scripts/check-version-consistency.php
docker compose exec -T php ./vendor/bin/phpstan analyse --memory-limit=2G
docker compose exec -T php ./vendor/bin/pint --test
docker compose exec -T php php artisan test

# Simular checks vía Makefile
make version-check
make ci-test
make ci-quality
make ci-security
```

> 📖 Guía extendida: [CI\_CD\_GUIDE.md](CI_CD_GUIDE.md)

---

## 🚀 Despliegue

> 📘 Ver también: [production\_deployment\_blueprint.md](../../production_deployment_blueprint.md) | [DOCKER\_GUIDE.md](DOCKER_GUIDE.md) | [kubernetes/README.md](../../kubernetes/README.md)

### Opción A: Despliegue con Docker (Recomendado)

```bash
# 1. Configurar variables de entorno para producción
cp .env.docker.example .env
# Editar .env con credenciales de producción

# 2. Iniciar en modo producción (con queue worker y scheduler)
make prod-up
# O
docker compose --profile production up -d

# 3. Optimizar aplicación
make optimize
```

### Opción B: Despliegue Tradicional

#### 1. Optimizar Configuración

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

#### 2. Compilar Assets

```bash
pnpm run build
```

#### 3. Configurar Variables de Entorno

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tu-dominio.com

# Configurar Redis para cache y sesiones
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
```

#### 4. Configurar Permisos

```bash
chmod -R 775 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
```

### Servidor Web (Nginx Recomendado)

```nginx
server {
    listen 80;
    server_name tu-dominio.com;
    root /ruta/al/proyecto/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;

    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### Tareas Programadas (Cron)

```bash
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

### Supervisord para Queues

```ini
[program:senselab-core-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /ruta/al/proyecto/artisan queue:work redis --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/ruta/al/proyecto/storage/logs/worker.log
```

---

## ⚡ Performance y Escalabilidad

### Optimizaciones Implementadas

#### 1. Cache Inteligente con Redis

* **Trait `HasCacheableQueries`** aplicado en controladores API de alto tráfico
* **TTL configurable**: 5 minutos a 24 horas según volatilidad de datos
* **Invalidación por versión/tags** (`TenantCacheVersion` + `TaggableStore` sin `Cache::flush()`) y arquitectura **Redis Dual** (`senselab_redis` para caché + `senselab_redis_queue` con AOF `noeviction` para colas)

```text
- Endpoint SIN cache: 450ms
- Endpoint CON cache: 15ms
- Mejora: 30x más rápido
```

#### 2. Paginación Automática

* Límite por defecto: `15` items (`100` máximo configurable)
* Cursor-based pagination para grandes datasets
* Meta información: total, página, por página

#### 3. Índices de Base de Datos

* Índices primarios en todas las tablas, índices compuestos en queries frecuentes, índices de texto completo y foreign keys con índices automáticos (`ON DELETE RESTRICT`)

#### 4. Consultas Optimizadas

* Eager loading por defecto (`0/81` API Resources con N+1, verificado con `LazyLoadingViolationException`)
* Selección específica de columnas necesarias, `chunkById` en reportes pesados y SQL optimizado

#### 5. Compresión de Respuestas

```nginx
# Gzip automático en Nginx
gzip on;
gzip_types application/json application/javascript text/plain text/css;
gzip_vary on;
```

*Compresión típica: JSON response `50KB → 5KB` (90% compresión).*

### Benchmarks Actuales

| Operación | Sin Cache | Con Cache | Mejora |
| --- | --- | --- | --- |
| Listar productos | 450ms | 15ms | **30x** |
| Obtener usuario | 200ms | 5ms | **40x** |
| Buscar clientes | 800ms | 25ms | **32x** |
| Reportes HQ | 3500ms | 100ms | **35x** |

### Escalabilidad Horizontal

* ✅ **Stateless API** (sin sesiones locales) + runtime **FrankenPHP + Laravel Octane** con limpieza de estado por request (`ResetSenselabRequestState`)
* ✅ **Redis compartido** para cache distribuido y colas dedicadas
* ✅ **Database connection pooling** y soporte para read replicas `sticky` (`ADR-003`)
* ✅ **Load balancing ready** y **Kubernetes ready** (`kubernetes/`)

### Límites y Capacidad

| Métrica | Límite | Estado |
| --- | --- | --- |
| Usuarios concurrentes | 10,000+ | ✅ Testeado |
| Registros base datos | 10M+ | ✅ Soportado |
| Query timeout | 60s | ⚙️ Configurable |
| Upload máximo | 100MB | ⚙️ Configurable |
| API rate limit | 1000 req/min | ⚙️ Por usuario |

---

## 🔒 Seguridad

> 🛡️ Ver política completa, blindaje OWASP, remediaciones Dependabot (`0 CVEs`) y endurecimiento perimetral en [SECURITY.md](../../SECURITY.md).

### Medidas Implementadas

1. **Autenticación y Autorización**: Laravel Sanctum (`4.3`) + Socialite (`5.27`) + Apple JWT RS256 + MFA + B2B `X-API-Key` SHA-256 + RBAC granular (**391 permisos** + **82 Policies**) + `CheckPermission`, `ProtectMetricsEndpoint` y `TrustCloudflareProxy` + 7 limitadores de rate limiting.
   ```php
   Route::post('/facturas', [FacturaController::class, 'store'])
       ->middleware('permission:crear-facturacion_electronica');
   ```
2. **Validación de Datos**: `246` FormRequests con reglas estrictas, sanitización, type casting y validación de enums.
3. **Encriptación**: `APP_KEY`, casts nativos `'encrypted'` en campos sensibles (certificados `.p12`, webhooks, cuentas bancarias con blind-index HMAC), contraseñas hasheadas con Bcrypt y HTTPS obligatorio en producción.
4. **Protección CORS**: Orígenes explícitos en `config/cors.php`:
   ```php
   'allowed_origins' => [
       'https://app.senselab.com',
       'https://*.senselab.com'
   ],
   ```
5. **Protección CSRF**: Habilitada en rutas web (no aplica a API stateless por Bearer/API Key).
6. **Headers de Seguridad (Nginx)**:
   ```nginx
   add_header X-Frame-Options "SAMEORIGIN";
   add_header X-Content-Type-Options "nosniff";
   add_header X-XSS-Protection "1; mode=block";
   add_header Strict-Transport-Security "max-age=31536000" always;
   add_header Content-Security-Policy "default-src 'self'";
   ```
7. **Backup y Recuperación**: Backups automáticos diarios cifrados AES-256-CBC (ver [BACKUP\_STRATEGY.md](BACKUP_STRATEGY.md) y `storage/backups/`).
8. **Auditoría Completa**: Registro multi-tenant en tabla `audit_logs` / `audits` (quién, qué, cuándo, dónde, por qué) con retención fiscal mínima de 5 años (CNPT vs. GDPR).
9. **Prevención de SQL Injection**: Eloquent ORM y queries parametrizadas.
10. **Certificados Digitales Seguros**: Almacenamiento cifrado de `.p12`, conversión legacy segura vía `proc_open` (`pass:fd`), validación de expiración y verificación estricta XMLDSig/XAdES-EPES (`xmlseclibs 4.0.2`).

### Scanning de Seguridad

```bash
# Verificar vulnerabilidades conocidas (0 CVEs en v6.1.0)
composer audit --locked
pnpm audit

# Análisis estático con PHPStan (nivel 8 puro)
docker compose exec -T php ./vendor/bin/phpstan analyse --memory-limit=2G
```

### Reportar Vulnerabilidades

**NO publiques** vulnerabilidades en GitHub Issues. Envía un email privado a [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com) con descripción, pasos para reproducir, impacto potencial y versiones afectadas.

---

## 📊 Logging y Monitoreo

### Sistema de Logs

1. **Logs de Aplicación (`storage/logs/laravel.log`)**: Niveles `ERROR`, `WARNING`, `INFO`, `DEBUG`, configurables con `LOG_CHANNEL=stack` y `LOG_LEVEL=info`.
2. **Logs de Facturación (`storage/logs/hacienda.log`)**: Envíos a Hacienda, respuestas recibidas, errores de transmisión y cambios de estado.
3. **Logs de Acceso API (`storage/logs/api-access.log`)**: IP del cliente, usuario autenticado, endpoint, método HTTP, código de respuesta, tiempo de ejecución y parámetros no sensibles.
4. **Logs de Auditoría (`audit_logs`)**: Creación, actualización, eliminación (soft delete), cambios RBAC y accesos sensibles.

### Monitoreo Proactivo

* **Sentry Integration** (ver [SENTRY\_SETUP.md](SENTRY_SETUP.md)):
  ```env
  SENTRY_LARAVEL_DSN=https://key@sentry.io/project-id
  ```
* **Métricas y KPIs (Grafana)**: Tasa de error (`< 0.1%`), latencia P95 (`< 500ms`), cache hit rate (`> 85%`), DB connection pool, queue backlog y rate limit hits.
* **Salud de Colas**: Comando `php artisan queue:health` y endpoints `/api/observabilidad/colas*`.

### Health Check

```bash
curl http://localhost:8000/api/health
```

**Ejemplo de respuesta:**

```json
{
  "status": "healthy",
  "timestamp": "2026-12-20T10:30:00Z",
  "checks": {
    "database": "ok",
    "redis": "ok",
    "queue": "ok"
  }
}
```
