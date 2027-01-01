# 🔧 Instalación, Configuración y Referencia Rápida de la API

> Documento complementario al [README principal](../../README.md). Contiene las instrucciones detalladas de instalación (Docker y manual), seeders, credenciales locales, configuración multi-tenant/Hacienda, ejemplos cURL, referencia de autenticación/permisos y uso de Swagger UI.

---

## 📋 Tabla de Contenidos

* [Instalación con Docker (Recomendada)](#-instalación-con-docker-recomendada)
* [Instalación Manual (Tradicional)](#-instalación-manual-tradicional)
* [Credenciales de Prueba (Desarrollo Local)](#-credenciales-de-prueba-desarrollo-local)
* [Configuración Clave](#-configuración-clave)
* [Cómo Probar la API](#-cómo-probar-la-api)
* [Referencia Rápida de la API](#-referencia-rápida-de-la-api)
* [Documentación Swagger / OpenAPI](#-documentación-swagger--openapi)

---

## 🐳 Instalación con Docker (Recomendada)

> **📘 Guías relacionadas:** [Guía de Instalación Completa](INSTALLATION_GUIDE.md) | [Guía Docker Completa](DOCKER_GUIDE.md) | [Docker Quickstart](DOCKER_QUICKSTART.md)

La forma más rápida y confiable de iniciar el proyecto en cualquier sistema operativo (especialmente porque incluye `PHP 8.4` con `bcmath` y `redis`).

### Instalación Automática

```bash
# 1. Clonar repositorio
git clone https://github.com/SenseLab-dev/Senselab_Core_API.git
cd Senselab_Core_API

# 2. Dar permisos al script
chmod +x docker/docker-start.sh

# 3. Ejecutar instalación completa (todo automático)
./docker/docker-start.sh
```

El script automáticamente:

* ✅ Verifica Docker y Docker Compose
* ✅ Construye contenedores optimizados
* ✅ Crea archivo `.env`
* ✅ Instala dependencias de Composer
* ✅ Genera `APP_KEY`
* ✅ Ejecuta migraciones y seeders
* ✅ Genera documentación Swagger
* ✅ Configura permisos

### Usando Makefile

```bash
# Ver todos los comandos disponibles
make help

# Instalación completa en un comando
make install

# Comandos útiles
make up              # Iniciar contenedores
make down            # Detener contenedores
make logs            # Ver logs
make shell           # Acceder a shell de PHP
make test            # Ejecutar tests
make swagger         # Regenerar Swagger
```

### Servicios Disponibles en Local

| Servicio | URL | Credenciales |
| --- | --- | --- |
| API | `http://localhost:8000` | — |
| Swagger UI | `http://localhost:8000/api/documentation` | — |
| PHPMyAdmin | `http://localhost:8080` | `senselab_user` / `senselab_password` |
| Mailhog | `http://localhost:8025` | — |

---

## 💻 Instalación Manual (Tradicional)

### 1. Clonar el Repositorio

```bash
git clone https://github.com/SenseLab-dev/Senselab_Core_API.git
cd Senselab_Core_API
```

### 2. Instalar Dependencias

```bash
# Dependencias de PHP
composer install

# Dependencias de Node.js (usamos pnpm por seguridad)
pnpm install
```

### 3. Configurar Variables de Entorno

```bash
# Copiar archivo de ejemplo
cp .env.example .env

# Generar key de aplicación
php artisan key:generate
```

### 4. Configurar Base de Datos

Edita el archivo `.env` con tus credenciales:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=api_db
DB_USERNAME=senselab_user
DB_PASSWORD=senselab_password
```

### 5. Ejecutar Migraciones y Seeders

```bash
# Ejecutar migraciones
php artisan migrate

# Publicar migraciones de Sanctum
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
php artisan migrate

# Ejecutar seeders maestros (producción) o completos (desarrollo)
php artisan db:seed --class=MasterDataSeeder
# o todo junto (fresh install con datos demo en desarrollo)
php artisan migrate:fresh --seed
```

**Seeders principales incluidos (`75` seeders totales):**

* `MasterDataSeeder` — Datos maestros idempotentes seguros para producción
* `RegimenesTributariosSeeder`, `FormasPagoSeeder`, `TiposCuentasSeeder`, `UnidadesMedidaSeeder`, `TiposImpuestoSeeder`, `ParametrosPlanillaCrSeeder` — Catálogos base y regulatorios de Costa Rica
* `PermisosSeeder` — **391 permisos idempotentes** canónicos (`{acción}-{módulo}`)
* `RolesSeeder` — **8 roles** (`Super Administrador`, `Administrador`, `Gerente`, `Contador`, `Vendedor`, `Comprador`, `Bodeguero`, `Usuario`) con asignación automática de permisos
* `EmpresaDemoSeeder` & `UsuarioAdminSeeder` — Empresa demo y cuentas administrativas de desarrollo

### 6. Compilar Assets y Regenerar Contratos

```bash
# Desarrollo
pnpm run dev

# Producción (requiere dependencias opcionales nativas de Rollup si .npmrc usa optional=false)
pnpm run build

# Regenerar documentación OpenAPI y contratos TypeScript
php artisan l5-swagger:generate
pnpm run contracts:generate
```

### 7. Iniciar Servidor de Desarrollo

```bash
php artisan serve
```

El sistema estará disponible en `http://localhost:8000`.

---

## 🔑 Credenciales de Prueba (Desarrollo Local)

Antes de ejecutar los seeders de desarrollo (`php artisan db:seed`), define tus contraseñas locales en `.env` (nunca reutilices contraseñas de producción):

```env
ADMIN_SEEDER_PASSWORD=tu_password_local_seguro
ADMIN_PASSWORD=tu_password_local_seguro
FOUNDER2_PASSWORD=tu_password_local_seguro
```

Si necesitas rotar o asignar la contraseña de un usuario administrador en tu instancia local o productiva, utiliza el comando seguro:

```bash
docker compose exec -T php php artisan senselab:admin-reset-password tu-usuario@ejemplo.com
```

Estas cuentas poseen rol `Super Administrador` con acceso completo a los **391 permisos** del sistema (`PermisosSeeder`). **Nunca utilices credenciales demo en producción.**

---

## ⚙️ Configuración Clave

### Configuración de Multi-Tenancy

El sistema utiliza `spatie/laravel-multitenancy` (`^4.0`) configurado en [config/multitenancy.php](../../config/multitenancy.php) junto con el trait `BelongsToTenant` fail-closed en **63 modelos** Eloquent.

#### Identificación del tenant

* **Headers soportados**: `X-Empresa-Id` (principal), `X-Tenant-Id`, `X-Tenant`, `X-Senselab-Tenant-Id` cuando se consume desde `localhost` u orígenes sin subdominio dedicado.
* **Subdominios y dominios propios**: `HeaderSubdomainTenantFinder` también resuelve empresas desde `https://{subdominio}.api.scisenselab.com` (vía `TENANT_BASE_DOMAIN`) o dominios verificados en `tenant_domains`.
* **Modo de persistencia actual**: Base de datos compartida aislada por columna `empresa_id` + Global Scope (`BelongsToTenant`). Las tasks opcionales de `SwitchTenantDatabaseTask` / `PrefixCacheTask` están declaradas en [config/multitenancy.php](../../config/multitenancy.php) para despliegues con bases de datos separadas.

> 📘 Ver guía completa: [MULTI\_TENANCY.md](MULTI_TENANCY.md)

### Configuración de Facturación Electrónica (Hacienda CR)

Para habilitar la facturación electrónica, configura las variables de [config/hacienda.php](../../config/hacienda.php) en `.env`:

```env
HACIENDA_ENVIRONMENT=sandbox
HACIENDA_SANDBOX_USERNAME=tu_usuario_atv
HACIENDA_SANDBOX_PASSWORD=tu_password_atv
```

Cada empresa debe cargar su certificado de firma digital `.p12` en el sistema (`fe_certificados_digitales`).

> 📘 Ver guía completa: [FACTURACION\_ELECTRONICA\_SETUP.md](../hacienda/FACTURACION_ELECTRONICA_SETUP.md)

---

## 🧪 Cómo Probar la API

### Opción 1: Swagger UI (Recomendada) ⭐

La forma más fácil de explorar y probar todos los endpoints desde el navegador:

```text
http://localhost:8000/api/documentation
```

### Opción 2: Postman / Thunder Client / Insomnia / REST Client

Puedes usar tu cliente HTTP favorito o los ejemplos listos en [docs/examples.http](../examples.http).

### Opción 3: cURL (Terminal)

```bash
# 1. Login (obtener token)
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "tu-usuario@ejemplo.com",
    "password": "TU_PASSWORD"
  }'

# 2. Usar el token
curl -X GET http://localhost:8000/api/productos \
  -H "Authorization: Bearer TU_TOKEN_AQUI" \
  -H "X-Empresa-Id: 1" \
  -H "Accept: application/json"
```

> 📖 Guía completa con todas las opciones: [COMO\_PROBAR\_API.md](COMO_PROBAR_API.md)

---

## 🔌 Referencia Rápida de la API

### Autenticación (Laravel Sanctum)

#### Login

```http
POST /api/login
Content-Type: application/json

{
  "email": "tu-usuario@ejemplo.com",
  "password": "TU_PASSWORD"
}
```

**Respuesta:**

```json
{
  "user": {
    "id": 1,
    "nombre": "Administrador",
    "email": "tu-usuario@ejemplo.com"
  },
  "token": "1|abc123def456...",
  "permisos": [
    "ver-empresas",
    "crear-empresas",
    "editar-empresas",
    "eliminar-empresas"
  ]
}
```

#### Logout

```http
POST /api/logout
Authorization: Bearer {token}
```

#### Usuario Actual

```http
GET /api/me
Authorization: Bearer {token}
```

*La respuesta incluye el usuario autenticado con todos sus permisos y roles.*

### Headers Requeridos

Todos los endpoints protegidos (excepto `/api/login` y rutas públicas) requieren:

```http
Authorization: Bearer {token}
Content-Type: application/json
Accept: application/json
X-Empresa-Id: {id}
```

> Usa el header `X-Empresa-Id` (o un subdominio dedicado) para indicar a qué empresa pertenece la solicitud. Si consumes la API desde `https://{subdominio}.api.scisenselab.com`, el header es opcional.

### Protección por Permisos (RBAC)

Los endpoints están protegidos por el middleware `CheckPermission` (`permission:`) + Policies RBAC (`82` registradas en `AuthServiceProvider`):

```php
// Requiere permiso específico
Route::get('/empresas', [EmpresaController::class, 'index'])
    ->middleware('permission:ver-empresas');

// Requiere permiso de creación
Route::post('/ventas', [VentaController::class, 'store'])
    ->middleware('permission:crear-ventas');
```

**Permisos disponibles (`391` canónicos en `PermisosSeeder`):**

* `ver-{módulo}` — Consultar/listar registros
* `crear-{módulo}` — Crear registros
* `editar-{módulo}` — Modificar registros
* `eliminar-{módulo}` — Eliminar registros
* **Permisos especiales** para operaciones específicas (reportes, facturación electrónica, observabilidad, compliance, portal B2B, etc.)

### Registro

El registro estándar de usuarios en ERP es controlado por administradores; los flujos de onboarding/SSO del ecosistema se gestionan en `routes/api/auth.php` y `routes/api/tenant.php`.

### Endpoints Principales (CRUD de Ejemplo)

Ver documentación completa en [API\_DOCUMENTATION.md](../api/API_DOCUMENTATION.md) e [Índice de API y Contratos TS](../api/README.md).

#### Almacenes

```http
GET    /api/almacenes           # Listar almacenes
POST   /api/almacenes           # Crear almacén
GET    /api/almacenes/{id}      # Ver almacén
PUT    /api/almacenes/{id}      # Actualizar almacén
DELETE /api/almacenes/{id}      # Eliminar almacén
```

#### Productos

```http
GET    /api/productos           # Listar productos
POST   /api/productos           # Crear producto
GET    /api/productos/{id}      # Ver producto
PUT    /api/productos/{id}      # Actualizar producto
DELETE /api/productos/{id}      # Eliminar producto
```

#### Ventas

```http
GET    /api/ventas              # Listar ventas
POST   /api/ventas              # Crear venta
GET    /api/ventas/{id}         # Ver venta
PUT    /api/ventas/{id}         # Actualizar venta
DELETE /api/ventas/{id}         # Eliminar venta
```

#### Clientes

```http
GET    /api/clientes            # Listar clientes
POST   /api/clientes            # Crear cliente
GET    /api/clientes/{id}       # Ver cliente
PUT    /api/clientes/{id}       # Actualizar cliente
DELETE /api/clientes/{id}       # Eliminar cliente
```

---

## 📚 Documentación Swagger / OpenAPI

El proyecto incluye **documentación interactiva Swagger/OpenAPI** (`455` paths / `680` operaciones / `34` schemas, `0` operaciones fantasma).

### Acceder a Swagger UI

Una vez iniciado el servidor, accede a:

```text
http://localhost:8000/api/documentation
```

*(En `APP_ENV=production`, Swagger exige autenticación `auth:sanctum` automáticamente.)*

### Características

* ✅ **Documentación interactiva**: Prueba endpoints directamente desde el navegador
* ✅ **Autenticación Bearer**: Configura tu token una vez y úsalo en todas las peticiones
* ✅ **Schemas completos**: Modelos de datos documentados (Usuario, Producto, Rol, Permiso, etc.)
* ✅ **Ejemplos de request/response**: Datos de ejemplo para cada endpoint
* ✅ **Filtros y parámetros**: Documenta todos los query params disponibles

### Usar Autenticación en Swagger

1. Haz login en `POST /api/login` con credenciales válidas
2. Copia el token de la respuesta
3. Haz clic en el botón **"Authorize"** (🔓)
4. Ingresa: `Bearer {tu-token}`
5. Ahora puedes probar todos los endpoints protegidos

### Regenerar Documentación y Contratos TypeScript

Si modificas los atributos OpenAPI (`#[OA\*]`) en los controladores:

```bash
docker compose exec -T php php artisan l5-swagger:generate
pnpm run contracts:generate
```
