#!/bin/bash

#############################################
# Script Seguro de Configuración de GEMINI_API_KEY (FASE 46 Hardened)
# Senselab Core API — IA en Producción
# Uso: bash scripts/deploy_gemini_key.sh <SERVER_IP> [SSH_USER] [PEM_KEY_PATH]
#############################################

set -euo pipefail

# ── Parámetros ──────────────────────────────────────────────────────────────
SERVER_IP="${1:-}"
SSH_USER="${2:-ubuntu}"
PEM_KEY="${3:-${SSH_PEM_KEY_PATH:-}}"
REMOTE_PATH="${REMOTE_APP_PATH:-/home/ec2-user/Workspace/Senselab_Core_API}"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LOCAL_ENV="${SCRIPT_DIR}/../.env"

GEMINI_KEY="${GEMINI_API_KEY:-}"
if [[ -z "$GEMINI_KEY" && -f "$LOCAL_ENV" ]]; then
    GEMINI_KEY=$(grep -E '^GEMINI_API_KEY=' "$LOCAL_ENV" | head -n 1 | cut -d= -f2- | tr -d '"' | tr -d "'")
fi

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

if [[ -z "$SERVER_IP" ]]; then
  echo -e "${RED}ERROR: Debes proporcionar la IP o hostname del servidor.${NC}"
  echo -e "Uso: bash scripts/deploy_gemini_key.sh <SERVER_IP> [SSH_USER] [PEM_KEY_PATH]"
  exit 1
fi

if [[ -z "$GEMINI_KEY" ]]; then
  echo -e "${RED}ERROR: Define GEMINI_API_KEY en el entorno o en .env local.${NC}"
  exit 1
fi

if [[ -z "$PEM_KEY" || ! -f "$PEM_KEY" ]]; then
  echo -e "${RED}ERROR: Proporciona una llave SSH válida vía 3er argumento o SSH_PEM_KEY_PATH.${NC}"
  exit 1
fi

chmod 600 "$PEM_KEY"

# Exigir verificación estricta de huella SSH (prevención MITM; agregar host previamente a ~/.ssh/known_hosts)
SSH_ARGS=(-i "$PEM_KEY" -o StrictHostKeyChecking=yes -o BatchMode=yes)

echo -e "${GREEN}============================================${NC}"
echo -e "${GREEN}  Senselab AI — Configurar GEMINI_API_KEY${NC}"
echo -e "${GREEN}  Servidor: ${SSH_USER}@${SERVER_IP}${NC}"
echo -e "${GREEN}============================================${NC}\n"

# ── Paso 1: Verificar conectividad SSH ───────────────────────────────────────
echo -e "${YELLOW}[1/4] Verificando conexión SSH (StrictHostKeyChecking=yes)...${NC}"
if ! ssh "${SSH_ARGS[@]}" "${SSH_USER}@${SERVER_IP}" "echo 'SSH OK'" > /dev/null 2>&1; then
  echo -e "${RED}ERROR: No se pudo conectar por SSH. Verifica llave PEM y entrada en ~/.ssh/known_hosts.${NC}"
  exit 1
fi
echo -e "${GREEN}✔ Conexión SSH verificada.${NC}\n"

# ── Paso 2: Transferir GEMINI_API_KEY de forma segura vía stdin (sin sed ni echo del valor) ──
echo -e "${YELLOW}[2/4] Actualizando GEMINI_API_KEY en el .env remoto sin exponerla en argv/logs...${NC}"

printf '%s' "$GEMINI_KEY" | ssh "${SSH_ARGS[@]}" "${SSH_USER}@${SERVER_IP}" "REMOTE_ENV='${REMOTE_PATH}/.env' python3 - << 'PYEOF'
import os, sys, tempfile

env_path = os.environ['REMOTE_ENV']
new_key = sys.stdin.read().strip()

if not new_key or '\n' in new_key or '\r' in new_key:
    sys.stderr.write('ERROR: GEMINI_API_KEY inválida.\n')
    sys.exit(1)

if not os.path.isfile(env_path):
    sys.stderr.write(f'ERROR: No se encontró {env_path}\n')
    sys.exit(1)

with open(env_path, 'r', encoding='utf-8') as f:
    lines = f.readlines()

updated = False
out_lines = []
for line in lines:
    if line.startswith('GEMINI_API_KEY='):
        out_lines.append(f'GEMINI_API_KEY={new_key}\n')
        updated = True
    else:
        out_lines.append(line)

if not updated:
    if out_lines and not out_lines[-1].endswith('\n'):
        out_lines.append('\n')
    out_lines.append('\n# Servicios de Inteligencia Artificial (Google Gemini)\n')
    out_lines.append(f'GEMINI_API_KEY={new_key}\n')

dir_name = os.path.dirname(env_path)
fd, tmp_path = tempfile.mkstemp(dir=dir_name, prefix='.env.tmp.')
try:
    with os.fdopen(fd, 'w', encoding='utf-8') as tmp_file:
        tmp_file.writelines(out_lines)
    os.chmod(tmp_path, 0o600)
    os.replace(tmp_path, env_path)
finally:
    if os.path.exists(tmp_path):
        os.unlink(tmp_path)

print('OK: GEMINI_API_KEY actualizada de forma atómica (valor redactado).')
PYEOF"

echo -e "${GREEN}✔ Variable de entorno actualizada de forma segura.${NC}\n"

# ── Paso 3: Recargar configuración de Laravel ───────────────────────────────
echo -e "${YELLOW}[3/4] Recargando configuración de Laravel...${NC}"

ssh "${SSH_ARGS[@]}" "${SSH_USER}@${SERVER_IP}" "cd '${REMOTE_PATH}' && bash -s" << 'REMOTE_COMMANDS'
  set -euo pipefail
  if docker ps --format '{{.Names}}' 2>/dev/null | grep -qE 'senselab|app|php'; then
    APP_CONTAINER=$(docker ps --format '{{.Names}}' | grep -E 'senselab.*app|senselab.*php|_php_|_app_' | head -1 || true)
    if [[ -z "$APP_CONTAINER" ]]; then
      APP_CONTAINER=$(docker ps --format '{{.Names}}' | grep -iE 'php|app' | head -1 || true)
    fi
    if [[ -z "$APP_CONTAINER" ]]; then
      echo "ERROR: No se encontró ningún contenedor PHP/App activo."
      exit 1
    fi
    docker exec "$APP_CONTAINER" php artisan config:clear
    docker exec "$APP_CONTAINER" php artisan cache:clear
    docker exec "$APP_CONTAINER" php artisan config:cache
    IS_CONFIGURED=$(docker exec "$APP_CONTAINER" php artisan tinker --execute="echo app(App\Services\AI\GeminiService::class)->isConfigured() ? 'SI' : 'NO';" 2>/dev/null || echo "ERROR")
    echo "¿Gemini configurado en el contenedor? $IS_CONFIGURED"
  else
    php artisan config:clear
    php artisan cache:clear
    php artisan config:cache
    IS_CONFIGURED=$(php artisan tinker --execute="echo app(App\Services\AI\GeminiService::class)->isConfigured() ? 'SI' : 'NO';" 2>/dev/null || echo "ERROR")
    echo "¿Gemini configurado? $IS_CONFIGURED"
  fi
REMOTE_COMMANDS

echo -e "${GREEN}✔ Configuración de Laravel recargada.${NC}\n"

# ── Paso 4: Verificar endpoint de IA en producción ──────────────────────────
echo -e "${YELLOW}[4/4] Verificando endpoint de IA en producción...${NC}"
AI_STATUS_URL="https://api.scisenselab.com/api/v1/ai/status"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$AI_STATUS_URL" 2>/dev/null || echo "000")

if [[ "$HTTP_CODE" == "200" || "$HTTP_CODE" == "401" || "$HTTP_CODE" == "403" ]]; then
  echo -e "${GREEN}✔ Endpoint de IA operativo (HTTP ${HTTP_CODE}).${NC}"
else
  echo -e "${YELLOW}⚠ El endpoint respondió con HTTP ${HTTP_CODE}.${NC}"
fi
