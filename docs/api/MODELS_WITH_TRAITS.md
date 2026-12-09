# Modelos Eloquent y Traits Arquitectónicos

**Última actualización:** Diciembre 2026 — `v5.6.1` (verificado directamente sobre `app/Models/*.php`)

## Resumen Verificado (109 Modelos Eloquent)

| Trait | Modelos con el trait | Propósito |
|---|---|---|
| `BelongsToTenant` | **57** | Aislamiento automático multi-inquilino por `empresa_id` (Global Scope + asignación automática en creación) |
| `HasActiveScope` | **66** | Scopes y helpers para campo booleano `activo` |
| `HasCustomSoftDeletes` | **65** | Borrado lógico estándar sobre columna `eliminado` (en lugar de `deleted_at`) |
| `HasAuditFields` | **64** | Auditoría automática en `auditoria_actividades` |

> **Regla 1 del Ecosistema (Multi-Tenancy):** Todo modelo Eloquent con datos de cliente debe usar `BelongsToTenant` y disponer de la columna `empresa_id`. Las excepciones autorizadas son exclusivamente catálogos globales fiscales/geográficos (`Cabys`, `RegimenTributario`, `FormaPago`, `TipoCuenta`, `TipoImpuesto`, `TasaImpuesto`, `UnidadMedida`, `TipoComprobanteFe`, `TipoCambioHistorial`, `Rol`, `Permiso`, `Departamento`, etc.) y tablas de detalle hijas cuyo aislamiento depende de la relación padre.

---

## Modelos con `BelongsToTenant` (57 verificados)

`Almacen`, `ApiKey`, `Archivo`, `AsientoBloqueoTemporal`, `AsientoContable`, `AuditoriaActividad`, `BusAsiento`, `BusPlantillaAsiento`, `BusUnidad`, `Caja`, `CajaChica`, `Cliente`, `ComprobanteElectronicoFe`, `ComprobanteRecibidoElectronico`, `ConciliacionBancaria`, `Configuracion`, `ConfiguracionApi`, `ConsecutivoFe`, `CuentaBancaria`, `CuentaContable`, `CuentaPorCobrar`, `CuentaPorPagar`, `DeclaracionTributaria`, `Empleado`, `EntradaInventario`, `Etiqueta`, `FeCertificadoDigital`, `HaciendaComprobante`, `HorarioRuta`, `MensajeHacienda`, `MovimientoBancario`, `MovimientoPresupuesto`, `Notificacion`, `OrdenCompra`, `Pago`, `PagoNomina`, `PeriodoNomina`, `PlanillaCcss`, `Presupuesto`, `Producto`, `Proveedor`, `ReporteProgramado`, `Reserva`, `RetencionImpuesto`, `Ruta`, `RutaParada`, `RutaTarifaTramo`, `SalidaInventario`, `Subscription`, `Sucursal`, `TenantDomain`, `TiqueteDetalle`, `UrlShortener`, `Venta`, `Webhook`, `WebhookLog`, `ZonaGeografica`.

---

## Verificación Automatizada

Para revalidar el listado de traits contra el código fuente actual en Docker:

```bash
docker compose exec -T php php -r '
foreach (["BelongsToTenant","HasCustomSoftDeletes","HasAuditFields","HasActiveScope"] as $t) {
    $n = count(array_filter(glob("app/Models/*.php"), fn($f) => preg_match("/\buse\b[^;]*\b$t\b/", file_get_contents($f))));
    echo "$t: $n\n";
}
'
```
