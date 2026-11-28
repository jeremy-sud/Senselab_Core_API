# 🧭 Rutina Diaria Técnica — Ecosistema Senselab

Guía operativa diaria para desarrollar, mantener y desplegar **Senselab Core API** como núcleo central del ecosistema (**Vercel** para frontends + **Cloudflare Tunnel** + **Caddy** + **Docker/PM2**).

---

## ⚠️ Regla de Oro Antes de Empezar (Aislamiento Vivo vs. Desarrollo)

Cuando tu misma máquina sirve `api.scisenselab.com` a través de **Cloudflare Tunnel (`cloudflared`)** mientras los frontends en **Vercel** la consumen:

- **Nunca edites código directamente sobre la rama `main` si el túnel apunta al mismo directorio.** Un error de sintaxis temporal o una migración incompleta tumbará `app.scisenselab.com` y `portal.scisenselab.com` en vivo.
- **Separación recomendada (sin necesidad de VPS):**
  1. **Instancia Viva (Estable):** Contenedor Docker (`docker compose --profile production up -d` o `Dockerfile.frankenphp`) o copia limpia en rama `main` atendiendo al túnel en el puerto `:8000` detrás de Caddy (`docker/caddy/Caddyfile.tunnel` en `:8080`).
  2. **Entorno de Trabajo Diario:** Tu workspace en rama `feat/...` o `fix/...` corriendo pruebas con SQLite (`php artisan test`) o en puerto alterno (`:8001` bajo `api.scisenselab.local`).

---

## 🌅 Fase 1 — Arranque y Pre-Flight Check (2 minutos)

Antes de abrir Antigravity o tocar código:

```bash
# 1. Levantar proxy Caddy (enrutamiento local / túnel)
sudo caddy start --config /home/dawnweaber/Workspace/Caddyfile

# 2. Levantar servicios base (Docker si usas contenedores, o PM2)
# docker compose up -d
pm2 start /home/dawnweaber/Workspace/ecosystem.config.js

# 3. Verificar estado integral de la API y el ecosistema
cd /home/dawnweaber/Workspace/Senselab_Core_API
bash scripts/morning_check.sh

# 4. Abrir herramientas de desarrollo
antigravity &
antigravity-ide &
```

### Qué verifica `scripts/morning_check.sh` cada mañana
1. **Procesos críticos:** Caddy, PM2, `cloudflared` (túnel Cloudflare) y Docker.
2. **Salud local y pública:** `http://127.0.0.1:8000/api/health/live`, `/api/health/ready` y `https://api.scisenselab.com/api/health/live`.
3. **Extensiones PHP:** Verifica que `bcmath` y `redis` estén presentes (alerta si faltan).
4. **Base de datos y colas:** `php artisan migrate:status` (detecta migraciones pendientes) y `php artisan queue:failed` (detecta webhooks o envíos a Hacienda fallidos).
5. **Errores recientes:** Últimas líneas `ERROR` / `CRITICAL` de `storage/logs/laravel.log`.
6. **Higiene Git:** Rama activa y cambios sin commitear.

---

## 🔧 Fase 2 — Antes de Tocar Código (1 minuto)

```bash
# 1. Sincronizar con remoto y crear rama de trabajo
git fetch origin
git status
git checkout -b feat/nombre-descriptivo

# 2. Verificar migraciones pendientes y limpiar cachés locales de desarrollo
php artisan migrate:status
php artisan optimize:clear
```

> **Tip:** Si hubo cambios en `composer.lock` o `pnpm-lock.yaml` después de un `git pull`, corre `composer install` y `pnpm install` antes de empezar.

---

## 💻 Fase 3 — Ciclo de Desarrollo de Features (Orden Obligatorio)

Cada cambio en **Senselab Core API** debe seguir el flujo de las 4 reglas del ecosistema:

1. **Datos y Multi-Tenancy (Regla 1):** Migración reversible (compatible con MySQL/PostgreSQL/SQLite) + Modelo con `BelongsToTenant` y columna `empresa_id`.
2. **Validación y Lógica (Regla 2):** `FormRequest` / `DTO` + `Service` inyectado en el constructor del controlador (cero `DB::transaction` o queries directas en controladores).
3. **Contrato OpenAPI (Regla 3):** Anotaciones PHP 8 `#[OA\Get]`, `#[OA\Post]`, `#[OA\Response]` en cada endpoint nuevo o modificado.
4. **Código Real (Regla 4):** Cero `TODO`, mocks ni closures en `routes/`.
5. **Sincronización con Frontends en Vercel:** Cada vez que modifiques o agregues un endpoint, regenera Swagger y los contratos TypeScript:
   ```bash
   php artisan l5-swagger:generate
   pnpm run contracts:generate
   ```
   Esto actualiza `storage/api-docs/api-docs.json` y `docs/api/senselab-api.types.d.ts` para copiar/enlazar en `app.scisenselab.com`, `portal.scisenselab.com`, `mobile` y `scisenselab.com`.

---

## ✅ Fase 4 — Quality Gate Antes de Commit / Push (1-2 minutos)

Nunca subas cambios sin ejecutar este gate mínimo:

```bash
# 1. Pruebas del módulo afectado (y suite completa antes de merge a main)
php artisan test --filter=NombreDelTest

# 2. Análisis estático PHPStan Level 8 en archivos tocados
vendor/bin/phpstan analyse app/Ruta/Archivo.php --memory-limit=1G

# 3. Confirmar que NO rompiste route:cache con ningún closure
php artisan route:cache && php artisan route:clear

# 4. Regenerar documentación OpenAPI y contratos TypeScript
php artisan l5-swagger:generate && pnpm run contracts:generate

# 5. Revisar diff (asegurar cero .env, dd(), dump(), mocks o credenciales)
git status && git diff --stat
```

---

## 🚀 Fase 5 — Despliegue sin Caída y Cierre del Día (2 minutos)

Cuando mezcles tu rama a `main` y actualices la instancia viva detrás del túnel:

```bash
# 1. Aplicar migraciones y cachés de producción
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan event:cache

# 2. Recargar procesos sin cortes bruscos
# Si usas Docker: docker compose --profile production up -d --build
# Si usas PM2:    pm2 reload senselab-api && pm2 save
# Si tocaste Caddyfile:
sudo caddy validate --config /home/dawnweaber/Workspace/Caddyfile && sudo caddy reload --config /home/dawnweaber/Workspace/Caddyfile

# 3. Smoke test final desde Internet (a través de Cloudflare Tunnel)
curl -fsS https://api.scisenselab.com/api/health/live
```

### Checklist Semanal (Viernes / Mantenimiento Preventivo)
- **Seguridad de dependencias:** `composer audit --locked && pnpm audit`
- **Colas y Webhooks:** `php artisan queue:failed` (reintentar con `php artisan queue:retry all` si aplica)
- **Respaldo de Base de Datos:** Verificar que el backup de MySQL (`make backup-db` o cron) se generó y es legible.
- **Sandbox de Hacienda (si tocaste FE):** `make e2e-hacienda`
- **Limpieza de logs y discos:** Revisar tamaño de `storage/logs/` y `pm2 flush` si los logs crecieron demasiado.

---

## 💾 Plan de Backups y Migración a Otra PC

Todo tu código fuente principal ya está en GitHub, pero **estas rutas NO están en GitHub** y son indispensables para restaurar el ecosistema en una PC nueva sin pérdida de datos:

### Nivel 1 — Crítico (Respaldo diario y SIEMPRE cifrado)
1. **Dump lógico de MySQL (`senselab_landlord` + tenants):** `mysqldump --all-databases --single-transaction --routines --triggers`.
2. **Certificados Hacienda y archivos subidos:** `Senselab_Core_API/storage/app/` (incluye `certificates/**/*.p12`, logos y XMLs).
3. **Orquestación raíz fuera de Git:** `/home/dawnweaber/Workspace/Caddyfile` y `/home/dawnweaber/Workspace/ecosystem.config.js`.
4. **Cloudflare Tunnel:** `/home/dawnweaber/.cloudflared/` y `/home/dawnweaber/.config/systemd/user/cloudflared.service`.
5. **Archivos `.env` (contienen `APP_KEY`, claves Hacienda, Gemini, Stripe y OAuth):**
   - `Senselab_Core_API/.env`, `.env.docker`, `.env.testing`
   - `senselab_erp_frontend/.env`, `.env.production`
   - `SciSenselab.com-PAGE/.env.local`
   - `SDC-ursol(contabilidad)/.env`
   - `whatsapp_bot/.env`
6. **Llaves criptográficas:** `/home/dawnweaber/.ssh/` y `Senselab_Core_API/aws-pem/`.

### Nivel 2 — Conveniente para migración rápida (Respaldo semanal)
- `/home/dawnweaber/.pm2/dump.pm2`
- Entradas `*.scisenselab.local` de `/etc/hosts`
- `/etc/caddy/` y `/home/dawnweaber/.local/share/caddy/`
- Proyectos locales sin repositorio Git (ej. `/home/dawnweaber/Workspace/ArtemisaPetweb(Senselab)`).

### Nivel 3 — Excluir siempre de backups
- `vendor/`, `node_modules/`, `storage/logs/`, `storage/framework/cache/`, `.pm2/logs/` (todo se regenera con `composer install` / `pnpm install`).

