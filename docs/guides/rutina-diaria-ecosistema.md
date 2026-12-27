🧭 Rutina Diaria Técnica — Ecosistema Senselab
Guía operativa diaria para desarrollar, mantener y desplegar Senselab Core API como núcleo central del ecosistema (Vercel para frontends + Cloudflare Tunnel + Caddy + Docker Stack en :8000 + PM2).

⚠️ Regla de Oro Antes de Empezar (Aislamiento Vivo vs. Desarrollo)
Cuando tu laptop (dmtt-hplaptop14dq5xxx) sirve api.scisenselab.com a través de Cloudflare Tunnel (cloudflared) mientras los frontends en Vercel la consumen:

Nunca edites código directamente sobre la rama main si el túnel apunta al mismo directorio. Un error de sintaxis temporal o una migración incompleta tumbará app.scisenselab.com y portal.scisenselab.com en vivo.

Separación de puertos y procesos (Opción B activa):

Stack API Vivo (:8000): Atendido exclusivamente por Docker (senselab_nginx + senselab_php + senselab_mysql + senselab_redis). El proceso senselab-api en PM2 debe permanecer stopped para no colisionar con el puerto 127.0.0.1:8000.

Frontends / Auxiliares locales: Gestionados por PM2 (senselab-erp, senselab-landing, senselab-mobile, senselab-portal).

Entorno de Trabajo Diario: Tu workspace en rama feat/... o fix/... corriendo pruebas aisladas con SQLite (docker compose exec php php artisan test) antes de desplegar.

🌅 Fase 1 — Arranque y Pre-Flight Check (2 minutos)
Antes de abrir Antigravity o tocar código:

Bash

# 1. Asegurar que el demonio de Docker esté activo en Lubuntu

sudo systemctl start docker

# 2. Levantar proxy Caddy (enrutamiento local / túnel)

sudo caddy start --config /home/dawnweaber/Workspace/Caddyfile

# 3. Levantar servicios PM2 auxiliares (sin arrancar senselab-api en :8000)

pm2 start /home/dawnweaber/Workspace/ecosystem.config.js
pm2 stop senselab-api

# 4. Levantar stack completo de Senselab Core API con Docker Compose v5 (con espacio, NUNCA docker-compose)

cd /home/dawnweaber/Workspace/Senselab_Core_API
docker compose up -d

# 5. Verificar estado integral de la API y el ecosistema

bash scripts/morning_check.sh

# 6. Abrir Antigravity IDE en el workspace de Senselab

antigravity-ide /home/dawnweaber/Workspace/Senselab_Core_API &
Qué verifica scripts/morning_check.sh cada mañana
Higiene Git: Rama activa (alerta si estás en main) y estado del árbol de trabajo.

Procesos críticos: Caddy, cloudflared, PM2 y contenedores Docker de Senselab (mysql, redis, php, nginx).

Salud local y pública: [http://127.0.0.1:8000/api/health/live](http://127.0.0.1:8000/api/health/live), [http://127.0.0.1:8000/api/health/ready](http://127.0.0.1:8000/api/health/ready) y [https://api.scisenselab.com/api/health/live](https://api.scisenselab.com/api/health/live) (todos deben dar HTTP 200).

Extensiones PHP en Host (informativo): Si usas el stack Docker, bcmath y redis ya viven dentro de senselab_php (puedes ignorar la alerta del PHP del host o validar dentro del contenedor con docker compose exec php php -m).

Base de datos y colas: Migraciones pendientes y trabajos fallidos en cola.

Errores recientes: Últimas entradas ERROR de storage/logs/laravel.log (revisar las marcas de tiempo para distinguir fallos históricos de nuevos).

🔧 Fase 2 — Antes de Tocar Código (1 minuto)
Ejecuta los comandos de Laravel dentro del contenedor php para usar PHP 8.4 con bcmath, redis y conexión directa a senselab_mysql:

Bash
cd /home/dawnweaber/Workspace/Senselab_Core_API

# 1. Sincronizar con remoto y crear rama de trabajo

git fetch origin
git status
git checkout -b feat/nombre-descriptivo

# 2. Verificar migraciones pendientes y limpiar cachés de desarrollo

docker compose exec php php artisan migrate:status
docker compose exec php php artisan optimize:clear
Tip: Si hubo cambios en composer.lock o pnpm-lock.yaml después de un git pull, reconstruye la imagen PHP (docker compose up -d --build php) y corre pnpm install antes de empezar.

💻 Fase 3 — Ciclo de Desarrollo de Features (Orden Obligatorio)
Cada cambio en Senselab Core API debe seguir el flujo de las 4 reglas del ecosistema:

Datos y Multi-Tenancy (Regla 1): Migración reversible (compatible con MySQL/PostgreSQL/SQLite) + Modelo con BelongsToTenant y columna empresa_id.

Validación y Lógica (Regla 2): FormRequest / DTO + Service inyectado en el constructor del controlador (cero DB::transaction o queries directas en controladores).

Contrato OpenAPI (Regla 3): Anotaciones PHP 8 #[OA\Get], #[OA\Post], #[OA\Response] en cada endpoint nuevo o modificado.

Código Real (Regla 4): Cero TODO, mocks ni closures en routes/.

Sincronización con Frontends en Vercel: Cada vez que modifiques o agregues un endpoint, regenera Swagger y los contratos TypeScript:

Bash
docker compose exec php php artisan l5-swagger:generate
pnpm run contracts:generate
Esto actualiza storage/api-docs/api-docs.json y docs/api/senselab-api.types.d.ts para sincronizar con app.scisenselab.com, portal.scisenselab.com, mobile y scisenselab.com.

✅ Fase 4 — Quality Gate Antes de Commit / Push (1-2 minutos)
Nunca subas cambios sin ejecutar este gate dentro del contenedor PHP:

Bash

# 1. Pruebas del módulo afectado (y suite completa antes de merge a main)

docker compose exec php php artisan test --filter=NombreDelTest

# 2. Análisis estático PHPStan Level 8 en archivos tocados

docker compose exec php vendor/bin/phpstan analyse app/Ruta/Archivo.php --memory-limit=1G

# 3. Confirmar que NO rompiste route:cache con ningún closure

docker compose exec php php artisan route:cache && docker compose exec php php artisan route:clear

# 4. Regenerar documentación OpenAPI y contratos TypeScript

docker compose exec php php artisan l5-swagger:generate && pnpm run contracts:generate

# 5. Revisar diff (asegurar cero .env, dd(), dump(), mocks o credenciales)

git status && git diff --stat
🚀 Fase 5 — Despliegue sin Caída y Cierre del Día (2 minutos)
Cuando mezcles tu rama a main y actualices la instancia viva detrás del túnel:

Bash
cd /home/dawnweaber/Workspace/Senselab_Core_API

# 1. Reconstruir y recrear contenedores si cambiaron dependencias o Dockerfile

docker compose up -d --build

# 2. Aplicar migraciones y cachés de producción dentro del contenedor PHP

docker compose exec php php artisan migrate --force
docker compose exec php php artisan config:cache
docker compose exec php php artisan route:cache
docker compose exec php php artisan event:cache

# 3. Si tocaste Caddyfile, validar y recargar sin cortar conexiones

sudo caddy validate --config /home/dawnweaber/Workspace/Caddyfile && sudo caddy reload --config /home/dawnweaber/Workspace/Caddyfile

# 4. Smoke test final (local + Internet a través de Cloudflare Tunnel)

curl -fsS http://127.0.0.1:8000/api/health/ready
curl -fsS https://api.scisenselab.com/api/health/live
Checklist Semanal (Viernes / Mantenimiento Preventivo)
Seguridad de dependencias: docker compose exec php composer audit --locked && pnpm audit

Colas y Webhooks: docker compose exec php php artisan queue:failed (reintentar con queue:retry all si aplica)

Respaldo de Base de Datos: Ejecutar dump desde el contenedor MySQL (docker compose exec mysql mysqldump -u root -p senselab*landlord > backup*$(date +%F).sql) y verificar integridad.

Limpieza Docker & Logs: Revisar espacio de imágenes huérfanas (docker image prune -f) y tamaño de storage/logs/laravel.log.

Revisión PM2 (servicios auxiliares externos): Verificar `pm2 status` si existen servicios externos en el host. *(Nota: **Eón** es únicamente un proyecto IoT independiente de Senselab y no cumple ninguna función en Senselab Core API ni en el ERP; la IA del ERP corre directamente en la API con Google Gemini.)*
