# Documentación de la API (`docs/api/`)

**Última actualización:** Diciembre 2026 — `v5.6.1`

Este directorio centraliza los contratos OpenAPI/TypeScript y las guías técnicas de la capa HTTP de **Senselab Core API** (**704 rutas activas `/api/*`**, **34 schemas OpenAPI**, **457 endpoints documentados con atributos PHP 8 `#[OA\*]`** y **0 bloques `@OA\` legacy**).

## Contratos TypeScript para el Ecosistema Frontend

| Archivo | Propósito |
|---|---|
| [senselab-api.types.d.ts](senselab-api.types.d.ts) | Tipos TypeScript autogenerados desde `storage/api-docs/api-docs.json` para sincronizar `app.scisenselab.com`, `portal.scisenselab.com`, `senselab_mobile` y `scisenselab.com`. |

### Regeneración obligatoria tras cambios de endpoints

```bash
docker compose exec -T php php artisan l5-swagger:generate
pnpm run contracts:generate
```

## Guías y Referencias en `docs/api/`

| Archivo | Descripción |
|---|---|
| [API_DOCUMENTATION.md](API_DOCUMENTATION.md) | Referencia general de endpoints y convenciones REST |
| [API_RESOURCES.md](API_RESOURCES.md) | Estándares de transformación JSON (`app/Http/Resources/`) |
| [CONTROLLERS_COMPLETE_SUMMARY.md](CONTROLLERS_COMPLETE_SUMMARY.md) | Resumen completo de controladores y patrón Service Layer |
| [CONTROLLERS_SUMMARY.md](CONTROLLERS_SUMMARY.md) | Resumen ejecutivo de controladores |
| [FORMREQUESTS_USAGE_GUIDE.md](FORMREQUESTS_USAGE_GUIDE.md) | Guía de validación con `FormRequest` (230 clases) |
| [FORMREQUESTS_CHECKLIST.md](FORMREQUESTS_CHECKLIST.md) | Checklist de validación de entrada |
| [FORMREQUESTS_SUMMARY.md](FORMREQUESTS_SUMMARY.md) | Inventario de `FormRequest` |
| [MODELS_RELATIONS.md](MODELS_RELATIONS.md) | Mapa de relaciones Eloquent |
| [MODELS_WITH_TRAITS.md](MODELS_WITH_TRAITS.md) | Inventario verificado de traits (`BelongsToTenant`, `HasCustomSoftDeletes`, `HasAuditFields`, `HasActiveScope`) |
| [POLICIES_GUIDE.md](POLICIES_GUIDE.md) | Autorización RBAC (82 Policies registradas + 378 permisos en `PermisosSeeder`) |
