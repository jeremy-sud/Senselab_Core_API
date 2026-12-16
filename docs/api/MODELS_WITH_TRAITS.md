# Modelos Eloquent y Traits Arquitectónicos

**Última actualización:** 15 de Diciembre 2026 — `v6.0.0 GA` (verificado por reflexión PHP `8.4.28` sobre los `110` modelos concretos en `app/Models/*.php`)

## Resumen Verificado (`110` Modelos Eloquent)

| Trait | Modelos con el trait | Propósito |
| --- | :---: | --- |
| `BelongsToTenant` | **63** | Aislamiento automático multi-inquilino por `empresa_id` (Global Scope + asignación automática en creación + protección anti-spoofing) |
| `HasCustomSoftDeletes` | **76** | Borrado lógico estándar del ERP sobre columna booleana `eliminado` (en lugar de `deleted_at`) |
| `HasAuditFields` | **63** | Auditoría automática en `auditoria_actividades` + metadatos de trazabilidad (`creado_por`, `actualizado_por`) |
| `HasActiveScope` | **60** | Scopes y helpers para campo booleano `activo` (`active()`, `inactive()`) |
| `SoftDeletes` *(Laravel)* | **3** | Borrado lógico con `deleted_at` (`ComprobanteElectronicoFe`, `FeCertificadoDigital`, `Reserva`) |
| `HasFactory` | **109** | Cobertura de factories verificada (`109/110`; único modelo sin factory dedicada: catálogo legal `ParametroPlanilla`) |
| `HasPermissionCache` | **2** | Caché granular de permisos RBAC por usuario/rol (`Usuario`, `Rol`) |
| `HasApiTokens` *(Sanctum)* | **1** | Tokens personales Bearer y abilities granulares (`Usuario`) |

> **Regla 1 del Ecosistema (Multi-Tenancy):** Todo modelo Eloquent con datos de cliente debe usar `BelongsToTenant` y disponer de la columna `empresa_id`. En **Fases 44–56 (`v5.7.0 → v5.10.0`)** se incorporaron **+6 modelos críticos** al aislamiento automático: `AuditLog`, `DataRetentionPolicy`, `ExtractoBancarioLinea`, `FeOAuthToken`, `GdprDeletionRequest` y `NominaEmpleado` (pasando de `57 → 63`). Además se eliminaron los traits obsoletos `EncryptsAttributes` y `HasEncryptedAttributes` (sustituidos por `encrypted` cast nativo de Laravel).

---

## Modelos con `BelongsToTenant` (`63` verificados)

`Almacen`, `ApiKey`, `Archivo`, `AsientoBloqueoTemporal`, `AsientoContable`, `AuditLog`, `AuditoriaActividad`, `BusAsiento`, `BusPlantillaAsiento`, `BusUnidad`, `Caja`, `CajaChica`, `Cliente`, `ComprobanteElectronicoFe`, `ComprobanteRecibidoElectronico`, `ConciliacionBancaria`, `Configuracion`, `ConfiguracionApi`, `ConsecutivoFe`, `CuentaBancaria`, `CuentaContable`, `CuentaPorCobrar`, `CuentaPorPagar`, `DataRetentionPolicy`, `DeclaracionTributaria`, `Empleado`, `EntradaInventario`, `Etiqueta`, `ExtractoBancarioLinea`, `FeCertificadoDigital`, `FeOAuthToken`, `GdprDeletionRequest`, `HaciendaComprobante`, `HorarioRuta`, `MensajeHacienda`, `MovimientoBancario`, `MovimientoPresupuesto`, `NominaEmpleado`, `Notificacion`, `OrdenCompra`, `Pago`, `PagoNomina`, `PeriodoNomina`, `PlanillaCcss`, `Presupuesto`, `Producto`, `Proveedor`, `ReporteProgramado`, `Reserva`, `RetencionImpuesto`, `Ruta`, `RutaParada`, `RutaTarifaTramo`, `SalidaInventario`, `Subscription`, `Sucursal`, `TenantDomain`, `TiqueteDetalle`, `UrlShortener`, `Venta`, `Webhook`, `WebhookLog`, `ZonaGeografica`.

---

## Modelos sin `BelongsToTenant` (`47` excepciones justificadas)

| Categoría | Cantidad | Modelos |
| --- | :---: | --- |
| **Raíz de Tenant, Identidad y Acceso** | **8** | `Empresa` *(raíz del tenant)*, `Usuario`, `Rol`, `Permiso`, `RolPermiso`, `RolUsuario`, `SesionUsuario`, `LogAccesoSistema` |
| **Métricas SaaS / Control Plane** | **1** | `TenantUsage` *(reporteo agregado gestionado por el control plane)* |
| **Catálogos Globales Fiscales, Laborales y Geográficos** | **18** | `Cabys`, `Cargo`, `CategoriaProducto`, `CodigoActividadEconomica`, `DeduccionLegal`, `Departamento`, `FormaPago`, `Marca`, `ModeloBus`, `ParametroPlanilla` *(tasas CCSS/Renta/Aguinaldo CR — FASE 56)*, `RegimenTributario`, `TasaImpuesto`, `TipoCambioHistorial`, `TipoCliente`, `TipoComprobanteFe`, `TipoCuenta`, `TipoImpuesto`, `UnidadMedida` |
| **Tablas Hijas / Pivote (aisladas vía FK padre)** | **20** | `DetalleAsiento`, `DetalleEntradaInventario`, `DetalleOrdenCompra`, `DetallePresupuesto`, `DetalleSalidaInventario`, `DetalleVenta`, `EntidadEtiqueta`, `FeCodigoComercial`, `FeDetalleSurtido`, `FeInformacionReferencia`, `FeLineaDescuento`, `FeLineaDetalle`, `FeLineaImpuesto`, `FeMedioPago`, `FeOtroCargo`, `FeSurtidoImpuesto`, `InventarioProducto`, `MovimientoCajaChica`, `PagoCuentaCobrar`, `PagoCuentaPagar` |

> **Verificación automatizada en CI:** `tests/Architecture/AntigravityRulesComplianceTest.php` impide crear modelos multi-inquilino sin `BelongsToTenant` ni introducir regresiones de Regla 1.

---

## Verificación Automatizada por Reflexión

Para revalidar el inventario exacto de traits contra el código fuente actual dentro de Docker:

```bash
docker compose exec -T php php -r '
require "vendor/autoload.php";
$traits = ["BelongsToTenant","HasCustomSoftDeletes","HasAuditFields","HasActiveScope","SoftDeletes","HasFactory","HasPermissionCache","HasApiTokens"];
$counts = array_fill_keys($traits, 0);
$total = 0;
foreach (glob("app/Models/*.php") as $f) {
    $cls = "App\\Models\\" . basename($f, ".php");
    if (!class_exists($cls)) continue;
    $ref = new ReflectionClass($cls);
    if ($ref->isAbstract() || $ref->isInterface() || $ref->isTrait()) continue;
    $total++;
    $used = array_map(fn($t) => basename(str_replace("\\", "/", $t)), array_keys(class_uses_recursive($cls)));
    foreach ($traits as $t) if (in_array($t, $used, true)) $counts[$t]++;
}
echo "Total modelos: $total\n";
foreach ($counts as $k => $v) echo "$k: $v\n";
'
```
