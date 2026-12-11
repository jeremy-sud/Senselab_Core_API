# Documentación de la API (`docs/api/`)

**Última actualización:** 11 de Diciembre 2026 — `v5.6.2`

Este directorio centraliza los contratos OpenAPI/TypeScript y las guías técnicas de la capa HTTP de **Senselab Core API** (**703 rutas `/api/*`**, `710` totales, **34 schemas OpenAPI**, **457 paths / 684 operaciones** generados con `darkaonline/l5-swagger 10.1.0` y atributos PHP 8 `#[OA\*]`, **0 bloques `@OA\` legacy**).

## Contratos TypeScript para el Ecosistema Frontend

| Archivo | Propósito |
|---|---|
| [senselab-api.types.d.ts](senselab-api.types.d.ts) | Tipos TypeScript autogenerados desde `storage/api-docs/api-docs.json` para sincronizar `app.scisenselab.com`, `portal.scisenselab.com`, `senselab_mobile` y `scisenselab.com`. |

### Regeneración obligatoria tras cambios de endpoints

```bash
docker exec senselab_php php artisan l5-swagger:generate
pnpm run contracts:generate
```

## Guías y Referencias en `docs/api/`

| Archivo | Descripción |
|---|---|
| [API_DOCUMENTATION.md](API_DOCUMENTATION.md) | Referencia general de endpoints y convenciones REST |
| [API_RESOURCES.md](API_RESOURCES.md) | Estándares de transformación JSON (`app/Http/Resources/`, `81` clases) |
| [CONTROLLERS_COMPLETE_SUMMARY.md](CONTROLLERS_COMPLETE_SUMMARY.md) | Resumen completo de controladores (`112` archivos / `111` concretos) y patrón Service Layer |
| [CONTROLLERS_SUMMARY.md](CONTROLLERS_SUMMARY.md) | Resumen ejecutivo de controladores |
| [FORMREQUESTS_USAGE_GUIDE.md](FORMREQUESTS_USAGE_GUIDE.md) | Guía de validación con `FormRequest` (`232` clases) |
| [FORMREQUESTS_CHECKLIST.md](FORMREQUESTS_CHECKLIST.md) | Checklist de validación de entrada |
| [FORMREQUESTS_SUMMARY.md](FORMREQUESTS_SUMMARY.md) | Inventario de `FormRequest` |
| [MODELS_RELATIONS.md](MODELS_RELATIONS.md) | Mapa de relaciones Eloquent (`109` modelos) |
| [MODELS_WITH_TRAITS.md](MODELS_WITH_TRAITS.md) | Inventario verificado de traits (`57` `BelongsToTenant`, `66` `HasActiveScope`, `65` `HasCustomSoftDeletes`, `64` `HasAuditFields`) |
| [POLICIES_GUIDE.md](POLICIES_GUIDE.md) | Autorización RBAC (`82` Policies registradas + `378` permisos en `PermisosSeeder`) |
