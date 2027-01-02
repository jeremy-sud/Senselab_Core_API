# Makefile para Senselab Core API
# Comandos útiles para gestionar contenedores Docker

.PHONY: help build up down restart logs logs-php logs-nginx logs-mysql ps shell shell-mysql shell-redis \
        composer-install composer-update composer-dump artisan migrate migrate-fresh seed fresh \
        test test-mysql test-mysql-isolated test-pgsql test-local test-filter test-coverage ci-test ci-quality ci-security \
        audit-code audit-full phpstan phpstan-baseline-check version-check version-bump contracts cs-check cs-fix \
        mutation-test mutation-test-quick mutation-test-filter mutation-test-services mutation-test-rules \
        contract-test contract-test-consumer contract-test-provider \
        e2e-hacienda e2e-hacienda-verbose e2e-hacienda-filter \
        cache-clear optimize swagger dev dev-down install clean \
        prod-up prod-down backup-db status deploy-staging deploy-prod rollback

# Colores para output
GREEN  := \033[0;32m
YELLOW := \033[0;33m
RED    := \033[0;31m
NC     := \033[0m # No Color

help: ## Mostrar esta ayuda
	@echo "$(GREEN)Senselab Core API - Comandos Docker$(NC)"
	@echo ""
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "$(YELLOW)%-20s$(NC) %s\n", $$1, $$2}'

# === CI/CD ===

ci-test: ## Ejecutar tests como en CI (Docker con MySQL)
	@echo "$(GREEN)Ejecutando tests (modo CI)...$(NC)"
	docker compose exec -T php vendor/bin/phpunit --configuration=phpunit.mysql.xml --stop-on-failure --fail-on-deprecation

ci-quality: ## Verificar calidad de código (PHPStan Level 8 honesto + Version SSOT + Pint PSR-12)
	@echo "$(GREEN)Verificando calidad de código...$(NC)"
	@make version-check
	@make phpstan
	@make phpstan-baseline-check
	@make cs-check

version-check: ## Verificar consistencia SemVer (VERSION SSOT vs código/OpenAPI/Docker/K8s)
	@echo "$(GREEN)Verificando consistencia de versionado SemVer...$(NC)"
	docker compose exec -T php php scripts/check-version-consistency.php

version-bump: ## Actualizar versión SemVer en todo el repo (usar: make version-bump VERSION=6.0.1)
	@if [ -z "$(VERSION)" ]; then echo "$(RED)Uso: make version-bump VERSION=6.0.1$(NC)"; exit 1; fi
	docker compose exec -T php php scripts/bump-version.php $(VERSION)
	@make swagger
	@make contracts
	@make version-check

phpstan: ## Ejecutar análisis estático PHPStan Nivel 8 (sin supresiones comodín)
	@echo "$(GREEN)Ejecutando PHPStan Nivel 8...$(NC)"
	docker compose exec -T php ./vendor/bin/phpstan analyse --configuration=phpstan.neon --memory-limit=2G --no-progress

phpstan-baseline-check: ## Verificar techo de deuda PHPStan y cero comodines en phpstan.neon
	@echo "$(GREEN)Verificando integridad de phpstan.neon y techo de baseline...$(NC)"
	docker compose exec -T php php scripts/check-phpstan-baseline.php

cs-check: ## Verificar formato PSR-12 con Laravel Pint (dry-run)
	@echo "$(GREEN)Verificando estilo de código con Laravel Pint...$(NC)"
	docker compose exec -T php ./vendor/bin/pint --test --dirty

cs-fix: ## Corregir formato PSR-12 con Laravel Pint
	@echo "$(GREEN)Formateando código con Laravel Pint...$(NC)"
	docker compose exec -T php ./vendor/bin/pint --dirty

ci-security: ## Verificar seguridad
	@echo "$(GREEN)Verificando seguridad...$(NC)"
	composer audit --locked --format=plain

audit-code: ## Ejecutar escáner unificado de sintaxis, seguridad, MySQL estricto y arquitectura
	@echo "$(GREEN)Ejecutando escáner unificado de código...$(NC)"
	docker compose exec -T php php scripts/audit-codebase.php

audit-full: ## Ejecutar auditoría completa (escáner + PHPStan L8 + Pint + SSOT + route:cache + CVE audit)
	@echo "$(GREEN)Ejecutando auditoría completa...$(NC)"
	docker compose exec -T php php scripts/audit-codebase.php --full
	composer audit --locked --format=plain
	pnpm audit

deploy-staging: ## Deploy a staging
	@echo "$(GREEN)Desplegando a staging...$(NC)"
	./scripts/deploy.sh staging

deploy-prod: ## Deploy a producción
	@echo "$(YELLOW)Desplegando a producción...$(NC)"
	./scripts/deploy.sh production

rollback: ## Rollback a versión anterior
	@echo "$(RED)Iniciando rollback...$(NC)"
	./scripts/rollback.sh production

# === DOCKER ===

build: ## Construir contenedores
	@echo "$(GREEN)Construyendo contenedores...$(NC)"
	docker-compose build

up: ## Iniciar contenedores
	@echo "$(GREEN)Iniciando contenedores...$(NC)"
	docker-compose up -d
	@echo "$(GREEN)✓ API disponible en: http://localhost:8000$(NC)"
	@echo "$(GREEN)✓ Swagger: http://localhost:8000/api/documentation$(NC)"
	@echo "$(YELLOW)ℹ PHPMyAdmin: docker-compose --profile tools up -d (puerto 8080)$(NC)"

down: ## Detener contenedores
	@echo "$(YELLOW)Deteniendo contenedores...$(NC)"
	docker-compose down

restart: ## Reiniciar contenedores
	@make down
	@make up

logs: ## Ver logs de todos los contenedores
	docker-compose logs -f

logs-php: ## Ver logs de PHP
	docker-compose logs -f php

logs-nginx: ## Ver logs de Nginx
	docker-compose logs -f nginx

logs-mysql: ## Ver logs de MySQL
	docker-compose logs -f mysql

ps: ## Ver estado de contenedores
	docker-compose ps

# === SHELL ===

shell: ## Acceder a shell de PHP
	docker-compose exec php sh

shell-mysql: ## Acceder a shell de MySQL
	docker-compose exec mysql mysql -u senselab_user -p api_db

shell-redis: ## Acceder a shell de Redis
	docker-compose exec redis redis-cli

# === COMPOSER ===

composer-install: ## Instalar dependencias de Composer
	docker-compose exec php composer install

composer-update: ## Actualizar dependencias de Composer
	docker-compose exec php composer update

composer-dump: ## Generar autoload
	docker-compose exec php composer dump-autoload -o

# === ARTISAN ===

artisan: ## Ejecutar comando artisan (usar: make artisan CMD="route:list")
	docker-compose exec php php artisan $(CMD)

migrate: ## Ejecutar migraciones
	@echo "$(GREEN)Ejecutando migraciones...$(NC)"
	docker-compose exec php php artisan migrate

migrate-fresh: ## Resetear base de datos y ejecutar migraciones
	@echo "$(RED)¡ADVERTENCIA! Esto eliminará todos los datos$(NC)"
	@read -p "¿Continuar? [y/N]: " confirm && [ "$$confirm" = "y" ]
	docker-compose exec php php artisan migrate:fresh

seed: ## Ejecutar seeders
	@echo "$(GREEN)Ejecutando seeders...$(NC)"
	docker-compose exec php php artisan db:seed

fresh: ## Resetear BD, migrar y seedear
	@echo "$(RED)¡ADVERTENCIA! Esto eliminará todos los datos$(NC)"
	@read -p "¿Continuar? [y/N]: " confirm && [ "$$confirm" = "y" ]
	docker-compose exec php php artisan migrate:fresh --seed

# === TESTING ===

test: ## Ejecutar tests en Docker con SQLite (rápido)
	docker compose exec -T php php artisan test --fail-on-deprecation

test-mysql: ## Ejecutar tests en Docker contra MySQL 8.0 real (BD aislada api_db_testing)
	docker compose exec -T php ./vendor/bin/phpunit --configuration=phpunit.mysql.xml --fail-on-deprecation

test-mysql-isolated: ## Ejecutar verificación MySQL 8.0 aislada contra senselab_landlord_testing en Docker
	docker compose exec -T -e DB_CONNECTION=mysql -e DB_HOST=mysql -e DB_PORT=3306 -e DB_DATABASE=senselab_landlord_testing php ./vendor/bin/phpunit --fail-on-deprecation

test-pgsql: ## Ejecutar tests contra PostgreSQL 16 real
	docker compose exec -T php ./vendor/bin/phpunit --configuration=phpunit.pgsql.xml --fail-on-deprecation

test-local: ## Ejecutar tests localmente con SQLite (sin Docker)
	php artisan test

test-filter: ## Ejecutar tests filtrados (usar: make test-filter FILTER="AuthTest")
	docker-compose exec php php artisan test --filter=$(FILTER)

test-coverage: ## Ejecutar tests con cobertura
	docker-compose exec php php artisan test --coverage

# === MUTATION TESTING ===

mutation-test: ## Ejecutar mutation testing completo (requiere pcov)
	@echo "$(GREEN)Ejecutando mutation testing...$(NC)"
	docker compose exec -T php vendor/bin/infection --threads=4 --show-mutations --min-msi=75 --min-covered-msi=85

mutation-test-quick: ## Mutation testing solo en cambios git (diff)
	@echo "$(GREEN)Ejecutando mutation testing incremental...$(NC)"
	docker compose exec -T php vendor/bin/infection --threads=4 --git-diff-lines --git-diff-base=main --min-msi=75 --min-covered-msi=85 --show-mutations --ignore-msi-with-no-mutations

mutation-test-filter: ## Mutation testing filtrado (usar: make mutation-test-filter FILTER="ClaveNumerica")
	@echo "$(GREEN)Ejecutando mutation testing para $(FILTER)...$(NC)"
	vendor/bin/infection --threads=4 --filter="$(FILTER)" --show-mutations --min-msi=0 --min-covered-msi=0

mutation-test-services: ## Mutation testing solo de Services
	@echo "$(GREEN)Ejecutando mutation testing de servicios...$(NC)"
	vendor/bin/infection --threads=4 --filter="app/Services" --show-mutations --min-msi=50 --min-covered-msi=70

mutation-test-rules: ## Mutation testing solo de Rules (CrTelefono, CrIdentificacion)
	@echo "$(GREEN)Ejecutando mutation testing de reglas de validación...$(NC)"
	vendor/bin/infection --threads=4 --filter="app/Rules" --show-mutations --min-msi=80 --min-covered-msi=90

# === CONTRACT TESTING ===

contract-test: ## Ejecutar todos los contract tests (consumer + verificación)
	@echo "$(GREEN)Ejecutando contract tests...$(NC)"
	php vendor/bin/phpunit --testsuite Contract-Consumer --no-coverage

contract-test-consumer: ## Ejecutar solo consumer contract tests (genera pacts)
	@echo "$(GREEN)Ejecutando consumer contract tests...$(NC)"
	php vendor/bin/phpunit --testsuite Contract-Consumer --no-coverage

contract-test-provider: ## Verificar contratos contra el provider real
	@echo "$(GREEN)Ejecutando provider contract verification...$(NC)"
	php vendor/bin/phpunit --testsuite Contract-Provider --no-coverage

# === E2E HACIENDA SANDBOX ===

e2e-hacienda: ## Ejecutar tests E2E contra sandbox real de Hacienda (requiere credenciales)
	@echo "$(GREEN)Ejecutando E2E tests contra Hacienda Sandbox...$(NC)"
	@echo "$(YELLOW)Requiere: HACIENDA_SANDBOX_USERNAME, HACIENDA_SANDBOX_PASSWORD, HACIENDA_SANDBOX_CERT_PIN$(NC)"
	php vendor/bin/phpunit --group=e2e-sandbox --no-coverage

e2e-hacienda-verbose: ## E2E Hacienda con output detallado
	@echo "$(GREEN)Ejecutando E2E tests contra Hacienda Sandbox (verbose)...$(NC)"
	php vendor/bin/phpunit --group=e2e-sandbox --no-coverage -v

e2e-hacienda-filter: ## E2E Hacienda filtrado (usar: make e2e-hacienda-filter FILTER="flujo_completo")
	@echo "$(GREEN)Ejecutando E2E Hacienda para $(FILTER)...$(NC)"
	php vendor/bin/phpunit --group=e2e-sandbox --filter="$(FILTER)" --no-coverage -v

# === CACHE ===

cache-clear: ## Limpiar todos los cachés
	@echo "$(GREEN)Limpiando cachés...$(NC)"
	docker-compose exec php php artisan cache:clear
	docker-compose exec php php artisan config:clear
	docker-compose exec php php artisan route:clear
	docker-compose exec php php artisan view:clear

optimize: ## Optimizar aplicación (producción)
	@echo "$(GREEN)Optimizando aplicación...$(NC)"
	docker-compose exec php php artisan config:cache
	docker-compose exec php php artisan route:cache
	docker-compose exec php php artisan view:cache
	docker-compose exec php composer dump-autoload -o

# === SWAGGER & CONTRATOS TS ===

swagger: ## Regenerar documentación Swagger (OpenAPI 3.0)
	@echo "$(GREEN)Regenerando Swagger...$(NC)"
	docker compose exec -T php php artisan l5-swagger:generate

contracts: ## Regenerar contratos TypeScript desde OpenAPI
	@echo "$(GREEN)Regenerando contratos TypeScript...$(NC)"
	pnpm run contracts:generate

# === DESARROLLO ===

dev: ## Iniciar entorno completo de desarrollo
	@echo "$(GREEN)Iniciando entorno de desarrollo...$(NC)"
	docker-compose -f docker-compose.yml -f docker-compose.dev.yml --profile tools --profile development up -d
	@echo "$(GREEN)✓ API: http://localhost:8000$(NC)"
	@echo "$(GREEN)✓ Swagger: http://localhost:8000/api/documentation$(NC)"
	@echo "$(GREEN)✓ PHPMyAdmin: http://localhost:8080$(NC)"
	@echo "$(GREEN)✓ Mailhog: http://localhost:8025$(NC)"

dev-down: ## Detener entorno de desarrollo
	docker-compose -f docker-compose.yml -f docker-compose.dev.yml --profile tools --profile development down

# === INSTALACIÓN INICIAL ===

install: ## Instalación inicial completa
	@echo "$(GREEN)Instalación inicial de Senselab Core API$(NC)"
	@make build
	@make up
	@echo "$(YELLOW)Esperando que MySQL esté listo...$(NC)"
	@for i in $$(seq 1 20); do \
	    docker-compose exec -T mysql mysqladmin ping -h localhost -u root -p$$(grep DB_ROOT_PASSWORD .env | cut -d= -f2) --silent 2>/dev/null && break; \
	    echo "MySQL no listo ($${i}/20), esperando..."; \
	    sleep 3; \
	 done
	@make composer-install
	@echo "$(GREEN)Generando APP_KEY...$(NC)"
	@docker-compose exec php php artisan key:generate
	@make migrate
	@make seed
	@make swagger
	@echo "$(GREEN)✓ ¡Instalación completada!$(NC)"
	@echo "$(GREEN)✓ API: http://localhost:8000$(NC)"
	@echo "$(GREEN)✓ Swagger: http://localhost:8000/api/documentation$(NC)"
	@echo "$(GREEN)✓ Credenciales: admin@senselab.com / admin123$(NC)"

# === LIMPIEZA ===

clean: ## Limpiar contenedores y volúmenes
	@echo "$(RED)¡ADVERTENCIA! Esto eliminará contenedores y volúmenes$(NC)"
	@read -p "¿Continuar? [y/N]: " confirm && [ "$$confirm" = "y" ]
	docker-compose down -v
	@echo "$(GREEN)✓ Limpieza completada$(NC)"

# === PRODUCCIÓN ===

prod-up: ## Iniciar en modo producción
	@echo "$(GREEN)Iniciando en modo producción...$(NC)"
	docker-compose --profile production up -d
	@make optimize

prod-down: ## Detener modo producción
	docker-compose --profile production down

# === BACKUP ===

backup-db: ## Backup de base de datos
	@echo "$(GREEN)Creando backup de base de datos...$(NC)"
	docker-compose exec mysql sh -c 'exec mysqldump -u senselab_user -p"$$MYSQL_PASSWORD" api_db' > backup_$(shell date +%Y%m%d_%H%M%S).sql
	@echo "$(GREEN)✓ Backup creado$(NC)"

# === INFO ===

status: ## Ver estado completo del sistema
	@echo "$(GREEN)Estado de Senselab Core API$(NC)"
	@echo ""
	@echo "$(YELLOW)Contenedores:$(NC)"
	@docker-compose ps
	@echo ""
	@echo "$(YELLOW)URLs disponibles:$(NC)"
	@echo "API:        http://localhost:8000"
	@echo "Swagger:    http://localhost:8000/api/documentation"
	@echo "PHPMyAdmin: http://localhost:8080"
	@echo "Mailhog:    http://localhost:8025"
