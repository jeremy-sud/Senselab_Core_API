# Documentación de la API (`docs/api/`)

**Última actualización:** 15 de Diciembre 2026 — `v6.0.0 GA`

Este directorio centraliza los contratos OpenAPI/TypeScript y las guías técnicas de la capa HTTP de **Senselab Core API** (**773 rutas `/api/*`**, `779` totales, **34 schemas OpenAPI**, **455 paths / 680 operaciones** generados con `darkaonline/l5-swagger 10.1.0` y atributos PHP 8 `#[OA\*]`, **0 bloques `@OA\` legacy**, **0 ghost operations** verificadas por `OpenApiRouterParityTest`, cabecera `X-API-Version` y tipo `SenselabApiVersion` sincronizados con `VERSION`).

## Contratos TypeScript para el Ecosistema Frontend

| Archivo | Propósito |
|---|---|
| [senselab-api.types.d.ts](senselab-api.types.d.ts) | Tipos TypeScript autogenerados desde `storage/api-docs/api-docs.json` para sincronizar `app.scisenselab.com`, `portal.scisenselab.com`, `senselab_mobile` y `scisenselab.com`. |

### Regeneración obligatoria tras cambios de endpoints

```bash
docker compose exec -T php php artisan l5-swagger:generate
pnpm run contracts:generate
docker compose exec -T php php scripts/check-version-consistency.php
docker compose exec -T php php artisan test tests/Feature/Contracts/OpenApiRouterParityTest.php
```

## Guías y Referencias en `docs/api/`

| Archivo | Descripción |
|---|---|
| [API_DOCUMENTATION.md](API_DOCUMENTATION.md) | Referencia general de endpoints y convenciones REST (ver [ADR-002](../architecture/ADR-002-api-versioning-canonical-strategy.md)) |
| [API_RESOURCES.md](API_RESOURCES.md) | Estándares de transformación JSON (`app/Http/Resources/`, `81` clases) |
| [CONTROLLERS_COMPLETE_SUMMARY.md](CONTROLLERS_COMPLETE_SUMMARY.md) | Resumen completo de controladores (`111` archivos: `94` `API/`, `6` `Api/`, `1` `Testing/`, `10` raíz) y patrón Service Layer |
| [CONTROLLERS_SUMMARY.md](CONTROLLERS_SUMMARY.md) | Resumen ejecutivo de controladores |
| [FORMREQUESTS_USAGE_GUIDE.md](FORMREQUESTS_USAGE_GUIDE.md) | Guía de validación con `FormRequest` (`246` clases) |
| [FORMREQUESTS_CHECKLIST.md](FORMREQUESTS_CHECKLIST.md) | Checklist de validación de entrada |
| [FORMREQUESTS_SUMMARY.md](FORMREQUESTS_SUMMARY.md) | Inventario de `FormRequest` |
| [MODELS_RELATIONS.md](MODELS_RELATIONS.md) | Mapa de relaciones Eloquent (`110` modelos) |
| [MODELS_WITH_TRAITS.md](MODELS_WITH_TRAITS.md) | Inventario verificado por reflexión de traits (`63` `BelongsToTenant`, `76` `HasCustomSoftDeletes`, `63` `HasAuditFields`, `60` `HasActiveScope`, `3` `SoftDeletes`) |
| [POLICIES_GUIDE.md](POLICIES_GUIDE.md) | Autorización RBAC (`82` Policies: `81` + `BasePolicy` · `391` permisos canónicos en `PermisosSeeder`) |
