# Runbook Operativo — Cutover FrankenPHP/Octane, Rotación D6, Tags SemVer y Sunset `v7.0.0` (FASE 65)

**Aplica a:** `https://api.scisenselab.com` (`Senselab_Core_API` ≥ `v6.3.0`)  
**Referencias:** [ROADMAP.md](../../ROADMAP.md) · [ADR-002](../architecture/ADR-002-api-versioning-canonical-strategy.md) · [ADR-003](../architecture/ADR-003-runtime-queues-scalability-v6.md) · [CERTIFICACION_V6_GA_GO_NOGO.md](../CERTIFICACION_V6_GA_GO_NOGO.md)

---

## 1. Higiene de Tags SemVer, Alertas GitHub y Ramas Obsoletas (FASE 65.1)

### 1.1 Cierre de Dependabot `#191` y Secret Scanning `#3`
1. **Dependabot `#191` (`axios` moderate):** Fusionar el PR de la rama `feat/v6.3-bloque8-otel-scalability` (que incluye `axios 1.23.0` y `pnpm audit` = `0 CVEs`) hacia `main`. GitHub cerrará la alerta `#191` automáticamente al actualizar la rama por defecto.
2. **Secret Scanning `#3` (`sk_test_BQokikJOvBiI2HlWgH4olfQ2` en `vendor/stripe/stripe-php/README.md:62`):**
   - Verificado: es la llave pública de documentación oficial de Stripe (no es una credencial de Senselab) y `main` ya tiene `0` archivos en `vendor/` + `.github/secret_scanning.yml`.
   - En GitHub UI: *Security → Secret scanning → Alert #3 → Close as → **Used in tests** (o **False positive**)*.
3. **Poda opcional de las 12 ramas remotas obsoletas que contenían `vendor/`:**
   ```bash
   git push origin --delete \
     release/v5.7.0 release/v5.8.0 release/v5.9.0 release/v5.10.0 \
     chore/run-pending-migrations feature/deuda-tecnica-remediacion
   ```

### 1.2 Creación y Publicación de Tags Anotados SemVer
Una vez fusionada la release en `main`, publicar el tag correspondiente para activar el gate de paridad de `.github/workflows/deploy-production.yml`:
```bash
git checkout main && git pull --ff-only origin main
docker compose exec -T php php scripts/check-version-consistency.php
git tag -a v6.3.0 -m "Release v6.3.0 — Bloque 8: OpenTelemetry OTLP/HTTP, Cold Archive S3 y Operational Readiness"
git push origin v6.3.0
```

---

## 2. Cutover Controlado del Host Productivo a FrankenPHP/Octane (FASE 65.2)

### 2.1 Verificación Pre-Vuelo (Sin Downtime)
```bash
docker compose exec -T php php artisan ops:verify-cutover-readiness
docker compose exec -T php php artisan queue:health
docker compose exec -T php php artisan compliance:cold-archive --stats
```
Confirmar salida `READY` (`exit 0`) antes de iniciar la ventana de mantenimiento.

### 2.2 Build y Prueba de Humo en Puerto Paralelo (`:8001`)
```bash
docker build -f Dockerfile.frankenphp -t senselab-core-api:v6.3.0-frankenphp .
docker run -d --name senselab_frankenphp_canary \
  --network senselab_core_api_senselab_network \
  --env-file .env \
  -p 127.0.0.1:8001:8000 \
  senselab-core-api:v6.3.0-frankenphp

# Verificar liveness, versión SemVer, W3C traceparent y aislamiento cross-tenant
for i in $(seq 1 20); do
  curl -fsS -D - -o /dev/null http://127.0.0.1:8001/api/health/live | grep -E "HTTP/|X-API-Version|traceparent"
done
docker rm -f senselab_frankenphp_canary
```

### 2.3 Cutover y Rollback `< 30 s`
1. **Respaldo previo obligatorio:** Ejecutar snapshot MySQL cifrado antes del cambio.
2. **Switch de upstream en Caddy:** Apuntar `api.scisenselab.com` al contenedor FrankenPHP/Octane (`127.0.0.1:8000`) y ejecutar `caddy reload`.
3. **Ventana de observación (72 h):** Monitorear `/api/metrics` (latencia p95, `5xx`, uso de memoria de workers Octane, `queue:health`) y spans OTLP si `OTEL_TRACING_ENABLED=true`.
4. **Rollback inmediato (`< 30 s`) si se detecta degradación:**
   ```bash
   docker stop senselab_frankenphp && docker compose up -d php nginx
   # Verificar restauración inmediata
   curl -fsS http://127.0.0.1:8000/api/health/live
   ```

---

## 3. Rotación Operativa de Secretos D6 (Zero-Downtime)

### 3.1 Rotación de `APP_KEY` con `APP_PREVIOUS_KEYS` (Sin Romper Datos Cifrados)
1. Copiar el valor actual de `APP_KEY` en `.env` dentro de `APP_PREVIOUS_KEYS` (separado por comas si hay llaves previas).
2. Generar una nueva llave AES-256:
   ```bash
   docker compose exec -T php php artisan key:generate --show
   ```
3. Colocar la nueva llave en `APP_KEY`, recargar configuración (`php artisan config:cache` + reinicio suave de workers Octane/Queue). Laravel 12 descifrará transparentemente los valores previos (`Webhook.secret`, `CuentaBancaria`, `FeCertificadoDigital`, `FeOAuthToken`, `ConfiguracionApi`) usando `APP_PREVIOUS_KEYS` y re-cifrará con la nueva `APP_KEY`.
4. Mantener la llave anterior en `APP_PREVIOUS_KEYS` hasta re-cifrar los registros persistidos y validar lectura completa.

### 3.2 Rotación de Credenciales BD, Redis y Cuentas Fundadoras
1. **MySQL & Redis Dual:** Rotar `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD` y `REDIS_QUEUE_PASSWORD` en el gestor de secretos / `.env` y reiniciar los contenedores en ventana controlada.
2. **Cuentas fundadoras / administrativas:** Usar el comando auditable:
   ```bash
   docker compose exec -T php php artisan senselab:admin-reset-password admin@scisenselab.com
   ```

---

## 4. Apagado Definitivo de Alias Deprecados (`2027-03-14` → `v7.0.0` — FASE 65.3)

Nunca eliminar los 14 alias de `SunsetMonitorMiddleware::DEPRECATED_ALIASES` antes del `2027-03-14T23:59:59Z`. Al llegar la fecha:
```bash
# Debe retornar exit code 0 (fecha alcanzada Y 0 hits acumulados en los últimos 30 días)
docker compose exec -T php php artisan api:sunset-readiness --json
```
También consultar `GET /api/observabilidad/deprecations` (`permission:ver-configuracion`) y las métricas Prometheus `senselab_api_deprecated_requests_total`. Solo con `can_remove_aliases: true` retirar las rutas heredadas y liberar `v7.0.0`.
