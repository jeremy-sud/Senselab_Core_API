#!/usr/bin/env bash
# ==============================================================================
# Senselab Core API — Morning Pre-Flight Check (Solo lectura / sin efectos secundarios)
# ==============================================================================
# Verifica en ~5 segundos el estado del ecosistema antes de comenzar a programar:
#   - Git (rama activa y estado del árbol de trabajo)
#   - Servicios activos (Caddy, PM2, cloudflared, Docker)
#   - Salud local y pública de la API (/api/health/live y /api/health/ready)
#   - Extensiones PHP críticas (bcmath, redis)
#   - Migraciones pendientes y jobs fallidos
#   - Últimos errores en storage/logs/laravel.log
# ==============================================================================

set -u

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
API_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${API_DIR}" || exit 1

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
CYAN='\033[0;36m'
NC='\033[0m'

ok()   { printf "${GREEN}✓${NC} %s\n" "$1"; }
warn() { printf "${YELLOW}⚠${NC} %s\n" "$1"; }
fail() { printf "${RED}✗${NC} %s\n" "$1"; }
head() { printf "\n${CYAN}=== %s ===${NC}\n" "$1"; }

head "1. GIT & RAMA DE TRABAJO"
BRANCH="$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo 'unknown')"
DIRTY_COUNT="$(git status --porcelain 2>/dev/null | wc -l | tr -d ' ')"
if [ "${BRANCH}" = "main" ]; then
    warn "Estás en rama 'main'. Recomendado crear rama feat/* o fix/* antes de editar."
else
    ok "Rama activa: ${BRANCH}"
fi
if [ "${DIRTY_COUNT}" -gt 0 ]; then
    warn "${DIRTY_COUNT} archivo(s) con cambios locales sin commit."
else
    ok "Árbol de trabajo limpio."
fi

head "2. PROCESOS DEL ECOSISTEMA"
pgrep -x caddy >/dev/null 2>&1 && ok "Caddy en ejecución" || warn "Caddy NO está corriendo"
pgrep -x cloudflared >/dev/null 2>&1 && ok "Cloudflare Tunnel (cloudflared) en ejecución" || warn "cloudflared NO detectado como proceso local"
if command -v pm2 >/dev/null 2>&1; then
    PM2_ONLINE="$(pm2 jlist 2>/dev/null | grep -c '"status":"online"' || echo 0)"
    if [ "${PM2_ONLINE}" -gt 0 ]; then
        ok "PM2: ${PM2_ONLINE} proceso(s) online"
    else
        warn "PM2 sin procesos online"
    fi
fi
if command -v docker >/dev/null 2>&1; then
    DOCKER_UP="$(docker ps --format '{{.Names}}' 2>/dev/null | grep -c '^senselab_' || echo 0)"
    if [ "${DOCKER_UP}" -gt 0 ]; then
        ok "Docker Senselab: ${DOCKER_UP} contenedor(es) arriba"
    else
        warn "Docker Senselab: 0 contenedores activos (usando runtime host)"
    fi
fi

head "3. SALUD DE LA API (LOCAL Y TÚNEL PÚBLICO)"
LOCAL_LIVE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 http://127.0.0.1:8000/api/health/live 2>/dev/null || echo '000')"
LOCAL_READY="$(curl -s -o /dev/null -w '%{http_code}' --max-time 4 http://127.0.0.1:8000/api/health/ready 2>/dev/null || echo '000')"
PUBLIC_LIVE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 https://api.scisenselab.com/api/health/live 2>/dev/null || echo '000')"

[ "${LOCAL_LIVE}" = "200" ]  && ok "Local /api/health/live → HTTP 200"   || fail "Local /api/health/live → HTTP ${LOCAL_LIVE}"
[ "${LOCAL_READY}" = "200" ] && ok "Local /api/health/ready → HTTP 200"  || warn "Local /api/health/ready → HTTP ${LOCAL_READY}"
[ "${PUBLIC_LIVE}" = "200" ] && ok "Público https://api.scisenselab.com/api/health/live → HTTP 200" || warn "Público https://api.scisenselab.com/api/health/live → HTTP ${PUBLIC_LIVE}"

head "4. EXTENSIONES PHP CRÍTICAS (HOST)"
php -m | grep -qi '^bcmath$' && ok "PHP bcmath instalada" || warn "PHP bcmath NO instalada en host (obligatoria en producción; usar Docker o apt install php8.4-bcmath)"
php -m | grep -qi '^redis$'  && ok "PHP redis instalada"  || warn "PHP redis NO instalada en host (usar Docker o apt install php8.4-redis)"

head "5. MIGRACIONES & COLAS"
PENDING_MIGRATIONS="$(php artisan migrate:status 2>/dev/null | grep -c 'Pending' || echo 0)"
if [ "${PENDING_MIGRATIONS}" -gt 0 ]; then
    warn "${PENDING_MIGRATIONS} migración(es) pendiente(s). Ejecuta: php artisan migrate"
else
    ok "Sin migraciones pendientes detectadas (o BD local no conectada)."
fi

head "6. ÚLTIMOS ERRORES EN LARAVEL.LOG"
LOG_FILE="${API_DIR}/storage/logs/laravel.log"
if [ -f "${LOG_FILE}" ]; then
    RECENT_ERRORS="$(grep -E '\.(ERROR|CRITICAL|EMERGENCY):' "${LOG_FILE}" | tail -n 5 || true)"
    if [ -n "${RECENT_ERRORS}" ]; then
        warn "Últimos errores en storage/logs/laravel.log:"
        printf "%s\n" "${RECENT_ERRORS}"
    else
        ok "Sin errores recientes en storage/logs/laravel.log"
    fi
else
    ok "storage/logs/laravel.log aún no existe."
fi

printf "\n${GREEN}Pre-Flight Check finalizado.${NC}\n"
