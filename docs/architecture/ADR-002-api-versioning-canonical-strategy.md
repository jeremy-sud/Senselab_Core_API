# ADR-002: Estrategia Canónica de Versionado API y Ciclo de Vida de Alias (`v5.9.0 / v6.0.0`)

- **Estado:** Aceptada (`2026-12-14` — FASE 52, Decisión D5)
- **Contexto:** La auditoría forense (`docs/AUDITORIA_MAESTRA_INTEGRAL_2026-12-09.md`, hallazgo `API-04`) comprobó que el supuesto versionado `/api/v2`, header `application/vnd.senselab.v2+json` y GraphQL Lighthouse de las Fases legacy 18 y 22 nunca existieron en el código fuente, coexistiendo en cambio prefijos inconsistentes (`/api/*`, `/api/v1/*`, `/api/v5/*` y el accidental `/api/auth/v5/*`).

## Decisión

1. **Contrato canónico unificado bajo `/api/*`:**
   - Los recursos ERP principales mantienen `/api/{recurso}` como URI canónica estable.
   - Los módulos de integración específicos preservan sus prefijos consolidados (`/api/v1/hacienda/*`, `/api/v1/transport/*`, `/api/v5/tenant/*`, `/api/v5/user/profile`, `/api/v5/billing/*`, `/api/cr/*`, `/api/ai/*`).
   - Se retira definitivamente la promesa no implementada de `/api/v2`, negociación por media-type `vnd.senselab` y GraphQL.
2. **Eliminación de rutas accidentales:**
   - `/api/auth/v5/user/profile` y `/api/auth/v5/billing/subscription/upgrade` (efecto secundario de incluir `auth.php` bajo `Route::prefix('auth')`) se eliminan moviendo los endpoints `v5` a `routes/api/tenant.php`.
3. **Deprecación formal con RFC 8594 / RFC 9745 (`SunsetMonitorMiddleware`):**
   - Todos los alias históricos (`/api/auth/*`, `/api/user`, `/api/ai/ocr/invoice|batch|capabilities`, `/api/v5/tenant/usage-limits|billing|change-plan`, `/api/v4/*`) emiten cabeceras `Deprecation`, `Sunset: Sun, 14 Mar 2027 23:59:59 GMT` (ventana de 90 días) y `Link: <sucesor>; rel="successor-version"`.
4. **Contrato OpenAPI 3.0 y TypeScript 0-Ghost:**
   - `storage/api-docs/api-docs.json` (generado vía `l5-swagger:generate`) y `docs/api/senselab-api.types.d.ts` son la única fuente de verdad, validada automáticamente en CI mediante `tests/Feature/Contracts/OpenApiRouterParityTest.php`.
   - Se elimina el archivo estático obsoleto `public/docs/api-docs.json` (`v1.0.0`).
