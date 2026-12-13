#!/usr/bin/env bash
# ==============================================================================
# Senselab Core API — Morning Pre-Flight Check (Solo lectura / sin efectos secundarios)
# ==============================================================================
# Verifica en ~5 segundos el estado del ecosistema antes de comenzar a programar:
#   - Git (rama activa y estado del árbol de trabajo)
#   - Servicios activos (Caddy, PM2 + aislamiento :8000, cloudflared, Docker)
#   - Conectividad E2E: Local (:8000) -> Cloudflare Tunnel -> CORS -> Vercel Frontends
#   - Runtime PHP 8.4 dentro de Docker (bcmath, redis, pdo_mysql)
#   - Migraciones pendientes y jobs fallidos (dentro de senselab_php)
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

# Helper seguro para contar coincidencias sin duplicar "0\n0"
count_matches() {
    local pattern="$1"
    local n
    n="$(grep -E "${pattern}" 2>/dev/null | wc -l | awk '{print $1+0}')"
    printf "%s" "${n:-0}"
}

head "1. GIT & RAMA DE TRABAJO"
BRANCH="$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo 'unknown')"
DIRTY_COUNT="$(git status --porcelain 2>/dev/null | wc -l | tr -d ' ')"
if [ "${BRANCH}" = "main" ] || [ "${BRANCH}" = "master" ]; then
    warn "Estás en rama '${BRANCH}'. Recomendado crear rama feat/* o fix/* antes de editar."
else
    ok "Rama activa: ${BRANCH}"
fi
if [ "${DIRTY_COUNT}" -gt 0 ]; then
    warn "${DIRTY_COUNT} archivo(s) con cambios locales sin commit."
else
    ok "Árbol de trabajo limpio."
fi

head "2. PROCESOS DEL ECOSISTEMA"
pgrep -x caddy >/dev/null 2>&1 && ok "Caddy en ejecución" || fail "Caddy NO está corriendo"
pgrep -x cloudflared >/dev/null 2>&1 && ok "Cloudflare Tunnel (cloudflared) en ejecución" || fail "cloudflared NO detectado como proceso local"

if command -v pm2 >/dev/null 2>&1; then
    PM2_JSON="$(pm2 jlist 2>/dev/null || echo '[]')"
    PM2_ONLINE=0
    API_PM2_ONLINE=0
    API_PM2_STATUS="invalid_json"

    if command -v jq >/dev/null 2>&1; then
        IFS=$'\t' read -r PM2_ONLINE API_PM2_ONLINE API_PM2_STATUS < <(
            printf "%s" "${PM2_JSON}" | jq -r '
                if type == "array" then
                    [
                        ([.[] | select(.name != "senselab-api" and .pm2_env.status == "online")] | length),
                        ([.[] | select(.name == "senselab-api" and (.pm2_env.status == "online" or .pm2_env.status == "launching"))] | length),
                        (([.[] | select(.name == "senselab-api" and (.pm2_env.status == "online" or .pm2_env.status == "launching")) | .pm2_env.status] + [.[] | select(.name == "senselab-api") | .pm2_env.status]) | first // "not_found")
                    ] | @tsv
                else
                    "0\t0\tinvalid_json"
                end
            ' 2>/dev/null || printf "0\t0\tinvalid_json\n"
        )
    elif command -v node >/dev/null 2>&1; then
        IFS=$'\t' read -r PM2_ONLINE API_PM2_ONLINE API_PM2_STATUS < <(
            printf "%s" "${PM2_JSON}" | node -e '
                const fs = require("fs");
                try {
                    const list = JSON.parse(fs.readFileSync(0, "utf8") || "[]");
                    if (!Array.isArray(list)) throw new Error("not array");
                    const auxOnline = list.filter(p => p?.name !== "senselab-api" && p?.pm2_env?.status === "online").length;
                    const apiMatches = list.filter(p => p?.name === "senselab-api");
                    const apiActive = apiMatches.filter(p => ["online", "launching"].includes(p?.pm2_env?.status));
                    const apiOnline = apiActive.length;
                    const apiStatus = apiActive[0]?.pm2_env?.status || apiMatches[0]?.pm2_env?.status || "not_found";
                    process.stdout.write(`${auxOnline}\t${apiOnline}\t${apiStatus}\n`);
                } catch {
                    process.stdout.write("0\t0\tinvalid_json\n");
                }
            ' 2>/dev/null || printf "0\t0\tinvalid_json\n"
        )
    elif command -v python3 >/dev/null 2>&1; then
        IFS=$'\t' read -r PM2_ONLINE API_PM2_ONLINE API_PM2_STATUS < <(
            printf "%s" "${PM2_JSON}" | python3 -c '
import json, sys
try:
    data = json.load(sys.stdin)
    if not isinstance(data, list):
        raise ValueError
    aux_online = sum(1 for p in data if p.get("name") != "senselab-api" and p.get("pm2_env", {}).get("status") == "online")
    api = [p for p in data if p.get("name") == "senselab-api"]
    api_active = [p for p in api if p.get("pm2_env", {}).get("status") in ("online", "launching")]
    api_online = len(api_active)
    api_status = (api_active[0] if api_active else api[0]).get("pm2_env", {}).get("status", "unknown") if api else "not_found"
    print(f"{aux_online}\t{api_online}\t{api_status}")
except Exception:
    print("0\t0\tinvalid_json")
' 2>/dev/null || printf "0\t0\tinvalid_json\n"
        )
    fi

    PM2_ONLINE="${PM2_ONLINE:-0}"
    API_PM2_ONLINE="${API_PM2_ONLINE:-0}"
    API_PM2_STATUS="${API_PM2_STATUS:-invalid_json}"

    if [ "${API_PM2_STATUS}" = "invalid_json" ]; then
        warn "No se pudo parsear la salida JSON de 'pm2 jlist'"
    else
        if [ "${PM2_ONLINE}" -gt 0 ]; then
            ok "PM2: ${PM2_ONLINE} proceso(s) auxiliar(es) online"
        else
            warn "PM2 sin procesos auxiliares online"
        fi

        if [ "${API_PM2_ONLINE}" -gt 0 ]; then
            fail "COLISIÓN EN :8000 → 'senselab-api' está ${API_PM2_STATUS} en PM2 (ejecuta: pm2 stop senselab-api)"
        elif [ "${API_PM2_STATUS}" = "not_found" ]; then
            ok "Aislamiento :8000 OK → 'senselab-api' no registrado en PM2"
        else
            ok "Aislamiento :8000 OK → 'senselab-api' en estado '${API_PM2_STATUS}' en PM2"
        fi
    fi
fi

PHP_CONTAINER_UP=0
if command -v docker >/dev/null 2>&1; then
    DOCKER_UP="$(docker compose ps --status running --services 2>/dev/null | wc -l | tr -d ' ')"
    if [ "${DOCKER_UP}" -ge 4 ]; then
        ok "Docker Senselab: ${DOCKER_UP} contenedor(es) arriba (mysql, redis, php, nginx)"
        PHP_CONTAINER_UP=1
    elif [ "${DOCKER_UP}" -gt 0 ]; then
        warn "Docker Senselab: solo ${DOCKER_UP}/4 contenedores arriba (ejecuta: docker compose up -d --remove-orphans)"
        docker compose ps --status running --services 2>/dev/null | grep -q '^php$' && PHP_CONTAINER_UP=1
    else
        fail "Docker Senselab: 0 contenedores activos (ejecuta: docker compose up -d --remove-orphans)"
    fi
fi

head "3. CONECTIVIDAD E2E (LOCAL → CLOUDFLARE TUNNEL → CORS → VERCEL)"
check_endpoint() {
    local label="$1"
    local url="$2"
    local critical="${3:-warn}"
    local code
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 6 "${url}" 2>/dev/null || echo '000')"
    if [ "${code}" = "200" ]; then
        ok "${label} (${url}) → HTTP 200"
    elif [ "${critical}" = "fail" ]; then
        fail "${label} (${url}) → HTTP ${code}"
    else
        warn "${label} (${url}) → HTTP ${code}"
    fi
}

# 1) API Local (Docker Nginx :8000)
check_endpoint "Local Live  " "http://127.0.0.1:8000/api/health/live"  "fail"
check_endpoint "Local Ready " "http://127.0.0.1:8000/api/health/ready" "fail"

# 2) Túnel Cloudflare hacia API pública
check_endpoint "Túnel Live  " "https://api.scisenselab.com/api/health/live"  "fail"
check_endpoint "Túnel Ready " "https://api.scisenselab.com/api/health/ready" "fail"

# 3) Preflight CORS real (simula navegador en Vercel llamando al túnel)
CORS_HEADER="$(curl -s -I -X OPTIONS "https://api.scisenselab.com/api/health/live" \
    -H "Origin: https://app.scisenselab.com" \
    -H "Access-Control-Request-Method: GET" \
    --max-time 6 2>/dev/null | grep -i '^access-control-allow-origin:' | tr -d '\r' | awk '{print $2}' || true)"

if [ -n "${CORS_HEADER}" ]; then
    ok "CORS Vercel → Túnel activo (Allow-Origin: ${CORS_HEADER})"
else
    warn "CORS sin respuesta Access-Control-Allow-Origin para https://app.scisenselab.com"
fi

# 4) Frontends desplegados en Vercel
check_endpoint "Vercel ERP   " "https://app.scisenselab.com"    "warn"
check_endpoint "Vercel Portal" "https://portal.scisenselab.com" "warn"
check_endpoint "Vercel Web   " "https://scisenselab.com"        "warn"

head "4. EXTENSIONES PHP CRÍTICAS (CONTENEDOR senselab_php)"
if [ "${PHP_CONTAINER_UP}" -eq 1 ]; then
    PHP_VER="$(docker compose exec -T php php -r 'echo PHP_VERSION;' 2>/dev/null || echo 'desconocida')"
    PHP_MODS="$(docker compose exec -T php php -m 2>/dev/null || true)"
    ok "Runtime activo en contenedor: PHP ${PHP_VER}"
    for ext in bcmath redis pdo_mysql openssl; do
        if printf "%s\n" "${PHP_MODS}" | grep -qi "^${ext}$"; then
            ok "PHP ${ext} activa en senselab_php"
        else
            fail "PHP ${ext} NO instalada en senselab_php"
        fi
    done
else
    warn "Contenedor 'php' apagado; omitiendo verificación de runtime Docker."
fi

head "5. MIGRACIONES & COLAS (DENTRO DE DOCKER)"
if [ "${PHP_CONTAINER_UP}" -eq 1 ]; then
    MIG_OUTPUT="$(docker compose exec -T php php artisan migrate:status 2>&1 || true)"
    if printf "%s" "${MIG_OUTPUT}" | grep -qiE "SQLSTATE|Connection refused|could not find driver"; then
        fail "No se pudo conectar a MySQL desde senselab_php para revisar migraciones."
    else
        PENDING_MIGRATIONS="$(printf "%s" "${MIG_OUTPUT}" | count_matches 'Pending')"
        if [ "${PENDING_MIGRATIONS}" -gt 0 ]; then
            warn "${PENDING_MIGRATIONS} migración(es) pendiente(s). Ejecuta: docker compose exec php php artisan migrate"
        else
            ok "Base de datos sincronizada (0 migraciones pendientes)."
        fi
    fi

    FAILED_OUTPUT="$(docker compose exec -T php php artisan queue:failed 2>&1 || true)"
    if printf "%s" "${FAILED_OUTPUT}" | grep -q "No failed jobs"; then
        ok "Colas limpias (0 jobs fallidos)."
    else
        FAILED_JOBS="$(printf "%s" "${FAILED_OUTPUT}" | count_matches '^\| [0-9a-f-]+')"
        warn "${FAILED_JOBS} job(s) fallido(s) en cola. Revisa: docker compose exec php php artisan queue:failed"
    fi
else
    warn "Contenedor 'php' apagado; no se pudieron revisar migraciones ni colas."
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
