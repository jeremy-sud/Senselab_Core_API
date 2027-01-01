# 🔧 Troubleshooting y FAQ (Preguntas Frecuentes)

> Documento complementario al [README principal](../../README.md). Soluciones rápidas a los errores más frecuentes durante instalación, desarrollo, pruebas y operación, junto con las preguntas frecuentes del proyecto.

---

## 📋 Tabla de Contenidos

* [Problemas Comunes (Troubleshooting)](#-problemas-comunes-troubleshooting)
* [Logs Útiles para Debugging](#-logs-útiles-para-debugging)
* [Comandos de Diagnóstico](#-comandos-de-diagnóstico)
* [FAQ (Preguntas Frecuentes)](#-faq-preguntas-frecuentes)

---

## 🔧 Problemas Comunes (Troubleshooting)

### 1. Error `"SQLSTATE[HY000]"`

**Síntoma:** No puede conectar a la base de datos.

**Soluciones:**

```bash
# Verificar credenciales en .env
cat .env | grep DB_

# Verificar que MySQL está corriendo (instalación manual)
sudo systemctl status mysql

# Con Docker
docker compose logs mysql

# Verificar / recargar seeders
docker compose exec -T php php artisan db:seed --class=DatabaseSeeder
```

---

### 2. Error `"Unauthenticated"` (HTTP 401)

**Síntoma:** Token inválido o expirado.

**Soluciones:**

```bash
# Generar nuevo token (usa las credenciales configuradas en tu entorno)
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"tu-usuario@ejemplo.com","password":"TU_PASSWORD"}'

# Verificar token
curl -H "Authorization: Bearer TOKEN" \
  http://localhost:8000/api/me
```

---

### 3. Error `"Permission Denied"` (HTTP 403)

**Síntoma:** El usuario no tiene permiso para la acción solicitada.

**Verificar:**

```bash
# Ver permisos del usuario en Tinker
docker compose exec -T php php artisan tinker
>>> $user = App\Models\Usuario::find(1);
>>> $user->roles()->with('permisos')->get();
```

*(Recuerda ejecutar `PermisosSeeder` y `RolesSeeder` si faltan permisos en tu BD local).*

---

### 4. Cache Inconsistente

**Síntoma:** Datos obsoletos en respuestas.

**Soluciones:**

```bash
# Limpiar cache de Laravel
docker compose exec -T php php artisan cache:clear

# Con Redis
docker compose exec -T redis redis-cli FLUSHDB

# Resembrar permisos si aplica
docker compose exec -T php php artisan db:seed --class=PermisosSeeder
```

---

### 5. Error de Facturación Electrónica

**Síntoma:** Comprobante rechazado por Hacienda.

**Verificar:**

* ✅ Certificado digital `.p12` válido y no expirado
* ✅ Empresa habilitada en Hacienda
* ✅ Ambiente correcto (ATV Sandbox vs Producción)
* ✅ Consecutivo sin duplicados
* ✅ Campos obligatorios completos y códigos CAByS válidos
* ✅ XML válido según los 9 esquemas XSD v4.4 locales

**Ver logs:**

```bash
tail -f storage/logs/hacienda.log
```

---

### 6. Tests Fallando

**Síntoma:** `"SQLSTATE[42S02] Table doesn't exist"` o errores de extensiones PHP (`bcmath` / `redis`).

**Soluciones:**

```bash
# Ejecutar SIEMPRE dentro del contenedor Docker php (el host puede carecer de bcmath/redis)
docker compose exec -T php php artisan test

# Si usas BD de testing dedicada
docker compose exec -T php php artisan migrate:fresh --database=testing
docker compose exec -T php php artisan db:seed --database=testing
```

---

### 7. Problema: `"Driver not found"`

**Síntoma:** Falta una extensión PHP (ej. `pdo_mysql`, `bcmath`, `redis`).

**Soluciones:**

* **Recomendado:** Usa Docker (`docker compose exec -T php ...`), que ya incluye todas las extensiones requeridas en `PHP 8.4`.
* **En instalación manual (Ubuntu/Debian):**

```bash
# Verificar extensiones instaladas
php -m | grep -i pdo

# Instalar extensión faltante
sudo apt-get install php8.4-mysql php8.4-bcmath

# Reiniciar PHP-FPM
sudo systemctl restart php8.4-fpm
```

---

## 📄 Logs Útiles para Debugging

```bash
# Log de aplicación principal
tail -f storage/logs/laravel.log

# Log de Hacienda
tail -f storage/logs/hacienda.log

# Logs de Docker
docker compose logs -f php
docker compose logs -f mysql
docker compose logs -f redis

# Logs del sistema (Linux)
journalctl -xe
```

---

## 🛠️ Comandos de Diagnóstico

```bash
# Estado de salud de colas y aplicación
docker compose exec -T php php artisan queue:health
docker compose exec -T php php artisan about

# Listar rutas registradas
docker compose exec -T php php artisan route:list

# Limpiar cachés
docker compose exec -T php php artisan optimize:clear

# Revisar jobs fallidos en cola
docker compose exec -T php php artisan queue:failed
```

---

## ❓ FAQ (Preguntas Frecuentes)

### ¿Cuál es el costo del ERP?

Senselab Core API es software de código abierto bajo **Apache License 2.0**. Puedes usarlo, modificarlo y distribuirlo, incluso como parte de productos comerciales cerrados, respetando los términos de la licencia. Las marcas y logos de Senselab no están incluidos en esta concesión.

### ¿Necesito soporte técnico?

Sí, ofrecemos:

* ✅ Soporte por email: [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com)
* ✅ Issues en GitHub: [Reportar problema](https://github.com/SenseLab-dev/Senselab_Core_API/issues)
* ✅ Documentación completa: directorio [`docs/`](../README.md)

### ¿Soporta multi-empresa?

Sí, con **arquitectura multi-tenant** basada en `spatie/laravel-multitenancy` (`^4.0`) y el trait `BelongsToTenant` fail-closed:

* Aislamiento lógico por `empresa_id` en esquema compartido (**63 modelos** certificados) + soporte opcional multi-BD en [config/multitenancy.php](../../config/multitenancy.php)
* Identificación por subdominio, dominio propio (`tenant_domains`) o header `X-Empresa-Id`
* Usuarios, configuraciones, consecutivos y certificados digitales independientes por empresa

### ¿Puedo usar PostgreSQL?

Las **129 migraciones** son compatibles y reversibles multi-DB (**MySQL 8.0+**, **PostgreSQL 16** y **SQLite**), verificadas en la matriz CI (`phpunit.mysql.xml` / `phpunit.pgsql.xml`) y con corrida real de rollback/re-migración sobre MySQL 8.0.

### ¿Qué tan madura es la IA?

El módulo de **Inteligencia Artificial (Google Gemini)** cuenta con:

* *(Nota: La IA utilizada es Google Gemini; **Eón** es únicamente un proyecto IoT independiente de Senselab sin función actual en la API ni en el ERP.)*

* ✅ 12 servicios concretos (+ `AIServiceInterface`), 7 controladores (`API/AI` + `Api/V1/AI`) y 38 endpoints
* ✅ Integración con Google Gemini y fallback OpenAI
* ✅ Endurecimiento de privacidad (`AiPiiRedactor`), cuotas atómicas por empresa (`AiQuotaGuardService`) y limpieza de estado Octane (`resetEmpresa()`)

### ¿Cuál es el estado actual para producción?

La versión **`v6.1.0`** cuenta con **`0 CVEs`** en dependencias (`composer audit --locked` y `pnpm audit`), **`2,014` tests pasando (`0` failed / `0` deprecaciones)** en SQLite + matriz MySQL 8.0 / PostgreSQL 16, **PHPStan Nivel 8 Puro (`0` errores, `0` comodines, `0` baseline)**, **`100%` `strict_types=1`**, **Mutation Testing `86.73% MSI`**, runtime **FrankenPHP + Laravel Octane**, manifiestos **Kubernetes endurecidos**, **SSOT de versionado SemVer (`VERSION` + `AppVersion` + `X-API-Version`)** y las fases `44–60` completadas (ver [ROADMAP.md](../../ROADMAP.md) y [CERTIFICACION\_V6\_GA\_GO\_NOGO.md](../CERTIFICACION_V6_GA_GO_NOGO.md)).

### ¿Cuánto tiempo toma instalar?

* **Docker**: 3–5 minutos
* **Manual**: 15–30 minutos (según experiencia)

### ¿Debo pagar a proveedores de IA?

**Es optativo:**

* **Google Gemini**: Gratuito en desarrollo (capa free suficiente)
* **OpenAI**: Pago (fallback, `~$0.0005–$0.002/request`)

### ¿Cuál es el ciclo de versiones?

* **Versión menor**: Cada mes (`+features`)
* **Patch**: Según sea necesario (correcciones de bugs y seguridad)
* **Mayor**: Anual (arquitectura/framework)

### ¿Hay plan de migración de otros ERPs?

Ofrecemos:

* 📘 Guías de migración
* 🔧 Scripts de importación
* 📊 Mapeo de datos
* Contacto: [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com)

### ¿Puedo usar esto como template?

**Sí**, es adecuado como:

* ✅ Template base para nuevos proyectos
* ✅ Referencia para aprender arquitectura Laravel Service Layer
* ✅ Boilerplate personalizable
* ✅ Guía de buenas prácticas multi-tenant, RBAC y testing
