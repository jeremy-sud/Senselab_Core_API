# Senselab Core API 🚀

<div align="center">
  <img src="docs/images/senselab-brand-logo.jpg" alt="Senselab — build with sense" width="620" style="border-radius: 12px;">
</div>

<p align="center">
  <strong>Backend ERP Multi-Tenant para Costa Rica construido con Laravel 12 y PHP 8.4</strong><br>
  <em>"build with sense — No hacemos cualquier cosa. Hacemos cosas con sentido." — Senselab 🇨🇷</em>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/version-6.6.0-brightgreen" alt="v6.6.0">
  <img src="https://img.shields.io/badge/Laravel-12.77%20%2B%20Octane-red" alt="Laravel 12.77 + Octane">
  <img src="https://img.shields.io/badge/PHP-8.4%20(strict__types)-blue" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Tests-2116%20Passing-success" alt="2116 Passing">
  <img src="https://img.shields.io/badge/OpenAPI-113%2F113%20Schemas-brightgreen" alt="113/113 OpenAPI Schemas">
  <img src="https://img.shields.io/badge/PHPStan-Level%208%20Pure-brightgreen" alt="PHPStan Level 8 Pure">
  <img src="https://img.shields.io/badge/Security-0%20CVEs-brightgreen" alt="0 CVEs">
  <img src="https://img.shields.io/badge/License-Apache--2.0-blue" alt="Apache-2.0">
</p>

---

## 💡 ¿Qué es Senselab Core API?

**Senselab Core API** es el backend ERP empresarial desarrollado por **Senselab** para empresas en Costa Rica. Centraliza facturación electrónica (Hacienda v4.4), inventario multi-almacén, ventas, compras B2B, contabilidad, planilla CCSS/LISR, transporte público, integraciones oficiales CR (Hacienda, RECOPE, ARESEP, BCCR) e inteligencia artificial impulsada por **Google Gemini**, todo bajo una arquitectura **multi-tenant** segura. *(Nota: **Eón** es únicamente un proyecto IoT independiente de Senselab y no cumple ninguna función actual en la API ni en el ERP.)*

> 📊 ¿Quieres ver métricas verificadas, badges completos, stack y requisitos? Consulta [Visión General y Requisitos](docs/PROJECT_OVERVIEW.md) o [Estado Actual del Proyecto](ESTADO_ACTUAL_PROYECTO.md).

---

## 🧭 ¿Nuevo en el proyecto? Empieza aquí

Si acabas de unirte al equipo, sigue estos 4 pasos en orden:

1. **Levanta el proyecto con Docker** usando el [Inicio Rápido](#-inicio-rápido-en-5-minutos-docker) y abre Swagger UI en `http://localhost:8000/api/documentation`.
2. **Lee las 4 reglas obligatorias del código** en [AGENTS.md](AGENTS.md) *(Multi-Tenancy, Service Layer, OpenAPI PHP 8 y Zero Placeholders)*.
3. **Aprende la arquitectura y el vocabulario** con el [📘 Curso Completo: De Cero a Experto](docs/curso_completo_senselab_core_api.md) y el [📗 Glosario](docs/GLOSARIO_COMPLETO_SENSELAB_CORE_API.md).
4. **Revisa estándares y flujo de PRs** en [Mejores Prácticas y Contribución](docs/guides/BEST_PRACTICES_AND_COMMUNITY.md) antes de subir tu primer cambio.

---

## 🚀 Inicio Rápido en 5 Minutos (Docker)

> **Recomendado:** Ejecuta PHP, Artisan, Composer y PHPStan siempre dentro del contenedor Docker (`senselab_php`), que ya trae `PHP 8.4`, `bcmath` y `redis`.

```bash
# 1. Clonar el repositorio
git clone https://github.com/SenseLab-dev/Senselab_Core_API.git
cd Senselab_Core_API

# 2. Instalación automática completa (contenedores, .env, migraciones, seeders y Swagger)
chmod +x docker/docker-start.sh
./docker/docker-start.sh
# Alternativa con Makefile: make install
```

### URLs y Acceso Local (Solo Desarrollo)

| Servicio | URL | Acceso / Credenciales locales |
| --- | --- | --- |
| **API** | `http://localhost:8000` | Configura `ADMIN_SEEDER_PASSWORD` en `.env` antes de correr los seeders locales (o usa `php artisan senselab:admin-reset-password`) |
| **Swagger UI** | `http://localhost:8000/api/documentation` | Login en `POST /api/login` → botón **Authorize** (`Bearer {token}`) |
| **PHPMyAdmin** | `http://localhost:8080` | `DB_USERNAME` / `DB_PASSWORD` de tu `.env` local |
| **Mailhog** | `http://localhost:8025` | — |

### Prueba rápida en terminal

```bash
# Obtener token Bearer (usa las credenciales configuradas en tu entorno local)
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"tu-usuario@ejemplo.com","password":"TU_PASSWORD"}'

# Consultar un endpoint protegido (recuerda enviar X-Empresa-Id en localhost)
curl -X GET http://localhost:8000/api/productos \
  -H "Authorization: Bearer TU_TOKEN_AQUI" \
  -H "X-Empresa-Id: 1" \
  -H "Accept: application/json"
```

> 📘 ¿Prefieres instalación manual, detalles de seeders o referencia de headers/permisos? Ver [Instalación, Configuración y API Quickstart](docs/guides/SETUP_AND_API_QUICKSTART.md), [Guía Docker](docs/guides/DOCKER_GUIDE.md) y [Cómo Probar la API](docs/guides/COMO_PROBAR_API.md).

---

## 📦 Módulos Principales

| Módulo | Qué incluye | Documentación |
| --- | --- | --- |
| **Multi-Tenancy y Seguridad** | Aislamiento por `empresa_id` (`63` modelos), Sanctum, SSO, MFA, `X-API-Key` B2B, RBAC (`391` permisos / `82` policies) | [Multi-Tenancy](docs/guides/MULTI_TENANCY.md) · [Seguridad](SECURITY.md) |
| **Facturación Electrónica CR** | Hacienda DGT v4.4, 9 XSD locales, `MensajeReceptor` (`05/06/07`), firma XAdES-EPES (`.p12`), replay de contingencia y sync CAByS | [Setup FE](docs/hacienda/FACTURACION_ELECTRONICA_SETUP.md) · [API FE](docs/hacienda/FACTURACION_ELECTRONICA_API.md) |
| **Inventario y Compras B2B** | Multi-almacén, kardex, costo promedio `bcmath`, órdenes de compra y cuentas por pagar | [Arquitectura y Módulos](docs/architecture/OVERVIEW.md) |
| **Ventas y Cuentas por Cobrar** | Facturación, clientes, CxC, reportes PDF y enriquecimiento fiscal | [Arquitectura y Módulos](docs/architecture/OVERVIEW.md) |
| **Contabilidad y Fiscal** | Plan de cuentas, asientos inmutables, caja chica, conciliación SINPE/ACH y reportes D-104/D-151 | [Arquitectura y Módulos](docs/architecture/OVERVIEW.md) |
| **RRHH y Planilla CR** | Empleados, nómina CCSS/INS/LISR en `bcmath`, aguinaldo/cesantía y exportación SICERE | [Arquitectura y Módulos](docs/architecture/OVERVIEW.md) |
| **Transporte y Reservas** | Flota, rutas, horarios, tiquetes, estimador RECOPE y auditoría tarifaria ARESEP | [Arquitectura y Módulos](docs/architecture/OVERVIEW.md) |
| **APIs Públicas CR** | Integraciones con Hacienda, RECOPE, ARESEP y BCCR con Circuit Breaker | [Visión General](docs/PROJECT_OVERVIEW.md) |
| **Inteligencia Artificial (Google Gemini)** | OCR de facturas, Chatbot ERP, predicción de stock, anomalías, CAByS y credit scoring (Google Gemini, con fallback opcional OpenAI) | [IA Quickstart](docs/guides/AI_QUICKSTART.md) · [Referencia IA](docs/IA_FUNCIONALIDADES.md) |
| **Webhooks y Compliance** | Webhooks HMAC-SHA256, auditoría multi-tenant, GDPR vs. CNPT (5 años) y salud de colas | [Webhooks](docs/guides/webhook-integration.md) · [Seguridad](SECURITY.md) |

---

## 🛠️ Comandos Diarios Esenciales

```bash
# Levantar / detener entorno Docker
make up                                                           # o: docker compose up -d
make down

# Ejecutar tests (SQLite en memoria dentro de Docker)
docker compose exec -T php php artisan test                       # o: make test
docker compose exec -T php php artisan test --filter=ProductoTest

# Quality gates: análisis estático, formato PSR-12 y caché de rutas
docker compose exec -T php vendor/bin/phpstan analyse --memory-limit=2G
docker compose exec -T php vendor/bin/pint --test
docker compose exec -T php php artisan route:cache && docker compose exec -T php php artisan route:clear

# Si modificaste endpoints: regenerar Swagger y contratos TypeScript
docker compose exec -T php php artisan l5-swagger:generate && pnpm run contracts:generate
```

---

## 📚 Mapa de Documentación

Toda la documentación detallada está organizada por tema en [`docs/`](docs/README.md):

### 1. Inicio, Arquitectura y Referencia API

* **[Visión General, Características, Stack y Requisitos](docs/PROJECT_OVERVIEW.md)** — Misión, métricas verificadas, stack completo, extensiones PHP, hardware y versiones soportadas.
* **[Arquitectura, Módulos y Estructura del Proyecto](docs/architecture/OVERVIEW.md)** — Service Layer, convenciones de BD, detalle de los 10 módulos, árbol de carpetas y [8 diagramas Mermaid](docs/diagrams/README.md).
* **[Instalación Detallada, Configuración y API Quickstart](docs/guides/SETUP_AND_API_QUICKSTART.md)** — Docker, instalación manual, seeders, Multi-Tenancy, Hacienda, ejemplos cURL, RBAC y Swagger UI.
* **[Índice de API y Contratos TypeScript](docs/api/README.md)** — Documentación de [endpoints](docs/api/API_DOCUMENTATION.md), [modelos](docs/api/MODELS_RELATIONS.md), [policies](docs/api/POLICIES_GUIDE.md), [FormRequests](docs/api/FORMREQUESTS_SUMMARY.md) y tipos autogenerados ([senselab-api.types.d.ts](docs/api/senselab-api.types.d.ts)).
* **[Curso Completo (De Cero a Experto)](docs/curso_completo_senselab_core_api.md)** y **[Glosario de Terminología](docs/GLOSARIO_COMPLETO_SENSELAB_CORE_API.md)** — Formación autodidacta integral.

### 2. Operación, Calidad y Solución de Problemas

* **[Testing, CI/CD, Despliegue, Performance, Seguridad y Monitoreo](docs/guides/DEPLOYMENT_AND_OPERATIONS.md)** — Suite PHPUnit/Pact/k6/Infection, 9 workflows CI, despliegue Docker/Nginx/Cron/Supervisor, benchmarks Redis, seguridad y logs/Sentry.
* **[Troubleshooting y FAQ](docs/guides/TROUBLESHOOTING_AND_FAQ.md)** — Soluciones a los errores más frecuentes, logs de depuración y preguntas frecuentes.
* **[Guía de Seguridad](SECURITY.md)** · **[Blueprint de Producción](production_deployment_blueprint.md)** · **[Kubernetes](kubernetes/README.md)** · **[Rutina Diaria del Ecosistema](docs/guides/rutina-diaria-ecosistema.md)**.

### 3. Gobernanza, Evolución y Comunidad

* **[Mejores Prácticas, Contribución, Soporte y Equipo](docs/guides/BEST_PRACTICES_AND_COMMUNITY.md)** — Estándares PSR-12, Conventional Commits, checklist de PR, licencia/planes comerciales, canales de soporte y equipo.
* **[AGENTS.md](AGENTS.md)** — Reglas obligatorias de ingeniería del repositorio.
* **[ROADMAP.md](ROADMAP.md)** · **[CHANGELOG.md](CHANGELOG.md)** · **[ESTADO\_ACTUAL\_PROYECTO.md](ESTADO_ACTUAL_PROYECTO.md)** · **[Certificación v6.0 GA](docs/CERTIFICACION_V6_GA_GO_NOGO.md)** · **[Índice de Auditorías](docs/INDICE_AUDITORIAS.md)** · **[Valoración y Pricing](docs/VALORACION_COMERCIAL_Y_PRICING.md)** · **[Índice GitBook (SUMMARY.md)](SUMMARY.md)**.

---

## 📄 Licencia y Contacto

Distribuido bajo **Apache License 2.0** (consulta [LICENSE](LICENSE); las marcas y logos de Senselab no se licencian bajo Apache 2.0).

* **Web:** [scisenselab.com](https://scisenselab.com) · **Email / Seguridad:** [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com)
* **Comunidad:** [GitHub Issues](https://github.com/SenseLab-dev/Senselab_Core_API/issues) · [GitHub Discussions](https://github.com/SenseLab-dev/Senselab_Core_API/discussions)
* **Soporte, planes comerciales y equipo:** [Mejores Prácticas, Soporte y Equipo](docs/guides/BEST_PRACTICES_AND_COMMUNITY.md)
