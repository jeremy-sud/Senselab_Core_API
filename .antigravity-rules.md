# Senselab Core API - Reglas de Desarrollo para Antigravity

Este archivo contiene las directrices, flujos de trabajo y reglas obligatorias para que el asistente de Inteligencia Artificial (**Antigravity**) opere de manera profesional y consistente en este repositorio.

---

## 🛡️ Entorno Vivo & Aislamiento de Ramas (Crítico)

-   **Producción en vivo:** Este workspace sirve `https://api.scisenselab.com` a través de Docker (`:8000` → `senselab_nginx`, `senselab_php`, `senselab_mysql`, `senselab_redis`) + Caddy + Cloudflare Tunnel, consumido por los frontends en Vercel (`app.scisenselab.com`, `portal.scisenselab.com`, `scisenselab.com`) y la app móvil.
-   **Prohibido editar directamente en `main`:** Antes de modificar archivos, verifica la rama activa (`git branch --show-current`). Si estás en `main`, crea primero una rama `feat/<nombre>` o `fix/<nombre>`.
-   **Runtime exclusivo en Docker:** El PHP del host carece de extensiones críticas (`bcmath`, `redis`). Todo comando de PHP, Artisan, Composer o PHPStan **debe** ejecutarse dentro del contenedor `php` mediante `docker compose exec -T php ...`. No intentes instalar extensiones PHP en el host ni arrancar `senselab-api` en PM2 (puerto `:8000` reservado para Docker).

---

## 🔄 Flujos de Trabajo (Workflows)

### 1. Flujo de Refactorización y Planificación (Planning Mode)

-   **Requisito:** Para cambios estructurales de base de datos, lógica compleja de negocio o refactorizaciones, siempre se debe generar un plan de implementación (`implementation_plan.md`) y esperar la aprobación explícita del usuario.
-   **Refinamiento:** Usar `/grill-me` si hay dudas de diseño para alinear decisiones técnicas mediante una entrevista interactiva.
-   **Tareas Autónomas:** Usar `/goal` para sesiones largas o complejas que requieran que el agente resuelva la tarea sin detenerse hasta finalizar.

### 2. Flujo de Pruebas y Quality Gate (Dentro de Docker)

Cada vez que se realicen cambios de código, rutas o base de datos, ejecuta las validaciones dentro del contenedor `php`:

-   **Suite de pruebas (SQLite `:memory:`):**
    `docker compose exec -T php php artisan test` (o `--filter=NombreDelTest` durante iteración rápida).
-   **Análisis estático (PHPStan Level 8):**
    `docker compose exec -T php vendor/bin/phpstan analyse <archivos_tocados> --memory-limit=1G`
-   **Compatibilidad de caché de rutas (sin closures):**
    `docker compose exec -T php php artisan route:cache && docker compose exec -T php php artisan route:clear`
-   **Sincronización de contratos con Vercel (si se crearon o modificaron endpoints):**
    `docker compose exec -T php php artisan l5-swagger:generate && pnpm run contracts:generate`
-   **Para qué:** Prevenir regresiones en los 800+ tests, asegurar tipado estricto y mantener sincronizados `storage/api-docs/api-docs.json` y `docs/api/senselab-api.types.d.ts` con los frontends en Vercel.

---

## 📜 Reglas de Código Obligatorias

### Regla 1: Aislamiento Multi-Inquilino (Multi-Tenancy)

-   **Directriz:** Todos los modelos Eloquent de Laravel que manejen datos del cliente deben usar el trait `BelongsToTenant` y tener la columna `empresa_id`. Las migraciones deben ser reversibles (`down()`) y compatibles con MySQL, PostgreSQL y SQLite (usado en tests).
-   **Para qué:** Evita la filtración de datos cruzados en consultas SQL (Data Leakage) entre empresas del ERP y garantiza que los tests en SQLite pasen sin errores de sintaxis específica de motor.
-   **Excepción:** Modelos globales del sistema como `RegimenTributario` o `Departamento`.

### Regla 2: Patrón Service Layer (Capa de Servicios)

-   **Directriz:** Los controladores de Laravel no deben contener lógica de negocio ni manipulación directa de la base de datos.
    -   **Incorrecto:** Escribir `DB::transaction(...)` o consultas complejas de Eloquent en el método `store()` de un controlador.
    -   **Correcto:** Validar con un `FormRequest` (o DTO), inyectar un servicio en el constructor (ej. `private EmpleadoService $service`) y delegar la lógica.
-   **Para qué:** Facilita la creación de tests unitarios, desacopla la API HTTP de la lógica interna y reduce el tamaño de los controladores.

### Regla 3: Documentación OpenAPI/Swagger Activa

-   **Directriz:** Cada endpoint nuevo o modificado en los controladores de Laravel debe tener sus PHP 8 Attributes correspondientes (`#[OA\Get]`, `#[OA\Post]`, `#[OA\Response]`, etc.) actualizados, seguido de la regeneración de Swagger y contratos TypeScript.
-   **Para qué:** Senselab mantiene ~97% de cobertura en Swagger y alimenta automáticamente los tipos de los frontends en Vercel; omitir este paso rompe la integración con el cliente.

### Regla 4: Zero Placeholders (Código Real de Producción)

-   **Directriz:** Prohibir el uso de códigos `TODO`, respuestas simuladas (mockups), `dd()`/`dump()` o atajos de prueba en archivos principales, a menos que sea explícitamente dentro de archivos de test (`tests/`).
-   **Para qué:** Asegura que cualquier commit generado por el asistente esté listo para ser desplegado en producción de inmediato.
