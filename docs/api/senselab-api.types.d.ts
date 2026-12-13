/**
 * ============================================================================
 * AUTO-GENERATED FILE — DO NOT EDIT MANUALLY
 * Source: storage/api-docs/api-docs.json (Senselab Core API — Open Source ERP System v5.6.0)
 * Schemas: 34 | Paths: 459
 * Regenerate with: php artisan l5-swagger:generate && pnpm run contracts:generate
 * ============================================================================
 */

export interface SenselabApiResponse<T = unknown> {
  success: boolean;
  code?: number;
  message?: string;
  data?: T;
  errors?: Record<string, string[]>;
  meta?: Record<string, unknown>;
  trace_id?: string;
}

export interface SenselabPaginationMeta {
  current_page: number;
  total_pages: number;
  per_page: number;
  total: number;
}

export interface SenselabPaginatedResponse<T = unknown> {
  data: T[];
  pagination: SenselabPaginationMeta;
}

// ============================================================================
// OPENAPI COMPONENT SCHEMAS
// ============================================================================

export interface Almacen {
  id?: number;
  empresa_id: number;
  sucursal_id?: number | null;
  nombre: string;
  codigo?: string | null;
  descripcion?: string | null;
  ubicacion?: string | null;
  responsable_id?: number | null;
  es_principal?: boolean;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface AsientoContable {
  id?: number;
  empresa_id: number;
  numero_asiento: string;
  fecha_asiento: string;
  tipo_asiento: "Manual" | "Automático";
  origen?: string | null;
  documento_origen_id?: number | null;
  concepto: string;
  total_debe?: number;
  total_haber?: number;
  estado?: "Borrador" | "Confirmado" | "Anulado";
  usuario_id: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  detalles?: Array<DetalleAsiento>;
}

export interface Caby {
  id?: number;
  codigo: string;
  descripcion: string;
  impuesto_iva_predeterminado?: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Cargo {
  id?: number;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface CategoriaProducto {
  id?: number;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Cliente {
  id?: number;
  empresa_id: number;
  tipo_identificacion: string;
  numero_identificacion: string;
  nombre: string;
  apellidos: string;
  nombre_comercial?: string | null;
  email?: string | null;
  telefono?: string | null;
  direccion?: string | null;
  provincia?: string | null;
  canton?: string | null;
  distrito?: string | null;
  limite_credito?: number;
  plazo_credito_dias?: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Configuracion {
  id?: number;
  empresa_id: number;
  clave: string;
  valor?: string | null;
  descripcion?: string | null;
  tipo_dato: string;
  creado_en?: string;
  actualizado_en?: string;
}

export interface CuentaContable {
  id?: number;
  empresa_id: number;
  nombre: string;
  descripcion?: string | null;
  codigo: string;
  tipo_cuenta_id?: number | null;
  cuenta_padre_id?: number | null;
  permite_movimientos?: boolean;
  saldo_actual?: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  tipoCuenta?: TipoCuenta | (null) | null;
  cuentaPadre?: CuentaContable | (null) | null;
  subCuentas?: Array<CuentaContable>;
}

export interface CuentaPorCobrar {
  id?: number;
  empresa_id: number;
  cliente_id: number;
  venta_id?: number | null;
  numero_documento: string;
  fecha_emision: string;
  fecha_vencimiento: string;
  monto_original: number;
  monto_pendiente: number;
  monto_pagado?: number;
  estado?: "Pendiente" | "Pagada Parcial" | "Pagada" | "Vencida" | "Anulada";
  moneda?: string;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  cliente?: Cliente | (null) | null;
}

export interface CuentaPorPagar {
  id?: number;
  empresa_id: number;
  proveedor_id: number;
  orden_compra_id?: number | null;
  numero_documento: string;
  fecha_emision: string;
  fecha_vencimiento: string;
  monto_original: number;
  monto_pendiente: number;
  monto_pagado?: number;
  estado?: "Pendiente" | "Pagada Parcial" | "Pagada" | "Vencida" | "Anulada";
  moneda?: string;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  proveedor?: Proveedor | (null) | null;
}

export interface DetalleAsiento {
  id?: number;
  asiento_contable_id: number;
  cuenta_contable_id: number;
  tipo_movimiento: "Debe" | "Haber";
  monto: number;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  cuentaContable?: CuentaContable | (null) | null;
}

export interface DetalleEntradaInventario {
  id?: number;
  entrada_inventario_id: number;
  producto_id: number;
  numero_linea: number;
  cantidad: number;
  costo_unitario: number;
  subtotal: number;
  porcentaje_impuesto?: number;
  monto_impuesto?: number;
  total_linea: number;
  lote?: string | null;
  fecha_vencimiento?: string | null;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  producto?: Producto | (null) | null;
}

export interface DetalleSalidaInventario {
  id?: number;
  salida_inventario_id: number;
  producto_id: number;
  numero_linea: number;
  cantidad: number;
  costo_unitario: number;
  total_linea: number;
  lote?: string | null;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  producto?: Producto | (null) | null;
}

export interface DetalleVenta {
  id?: number;
  venta_id: number;
  producto_id: number;
  numero_linea?: number;
  cantidad: number;
  precio_unitario: number;
  subtotal_bruto?: number;
  porcentaje_descuento?: number;
  monto_descuento?: number;
  subtotal_con_descuento?: number;
  tipo_impuesto_id?: number | null;
  tasa_impuesto?: number;
  monto_impuesto?: number;
  total_linea?: number;
  detalle_adicional?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  producto?: Producto | (null) | null;
}

export interface Empleado {
  id?: number;
  empresa_id: number;
  nombre: string;
  primer_apellido: string;
  segundo_apellido?: string | null;
  tipo_documento: string;
  numero_documento: string;
  email?: string | null;
  telefono?: string | null;
  direccion?: string | null;
  fecha_nacimiento?: string | null;
  fecha_ingreso?: string | null;
  cargo_id?: number | null;
  salario?: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  cargo?: Cargo | (null) | null;
}

export interface Empresa {
  id?: number;
  nombre: string;
  nombre_comercial?: string | null;
  razon_social?: string | null;
  num_identificacion_dgt: string;
  tipo_identificacion?: string | null;
  actividad_economica_principal?: string | null;
  direccion?: string | null;
  provincia?: string | null;
  canton?: string | null;
  distrito?: string | null;
  telefono?: string | null;
  email?: string | null;
  prefijo_orden_compra?: string | null;
  moneda_defecto?: string;
  regimen_tributario_id?: number | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface EntradaInventario {
  id?: number;
  empresa_id: number;
  almacen_id?: number | null;
  fecha_entrada: string;
  tipo_entrada?: ("Compra" | "Ajuste Positivo" | "Transferencia" | "Devolución Cliente" | "Producción") | null;
  orden_compra_id?: number | null;
  proveedor_id?: number | null;
  documento_referencia?: string | null;
  estado: "Pendiente" | "Procesada" | "Cancelada";
  monto_total: number;
  observaciones?: string | null;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  almacen?: Almacen | (null) | null;
  proveedor?: Proveedor | (null) | null;
  ordenCompra?: OrdenCompra | (null) | null;
  detalles?: Array<DetalleEntradaInventario>;
}

export interface FormaPago {
  id?: number;
  codigo_dgt: string;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface InventarioProducto {
  id?: number;
  almacen_id: number;
  producto_id: number;
  stock_actual: number;
  costo_promedio: number;
  stock_minimo?: number;
  stock_maximo?: number;
  ubicacion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  producto?: Producto | (null) | null;
}

export interface Marca {
  id?: number;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface OrdenCompra {
  id?: number;
  empresa_id: number;
  proveedor_id: number;
  usuario_id: number;
  numero_orden: string;
  fecha_orden: string;
  fecha_entrega_esperada?: string | null;
  moneda?: string;
  subtotal?: number;
  impuesto_total?: number;
  total_orden: number;
  estado?: string;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  proveedor?: Proveedor | (null) | null;
}

export interface Pago {
  id?: number;
  cuenta_por_cobrar_id: number;
  forma_pago_id: number;
  fecha_pago: string;
  monto_pago: number;
  numero_referencia?: string | null;
  moneda?: string;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Permiso {
  id?: number;
  nombre: string;
  slug: string;
  descripcion?: string | null;
  modulo?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Producto {
  id?: number;
  empresa_id: number;
  categoria_id?: number | null;
  codigo: string;
  codigo_barras: string;
  nombre: string;
  descripcion?: string | null;
  unidad_medida_id?: number | null;
  marca_id?: number | null;
  proveedor_id?: number | null;
  tipo_impuesto_id?: number | null;
  cabys_id?: number | null;
  precio_compra?: number;
  precio_venta?: number;
  stock_minimo?: number;
  stock_maximo?: number;
  tipo_producto: "Producto" | "Servicio";
  vende?: boolean;
  compra?: boolean;
  controla_inventario?: boolean;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  categoria?: CategoriaProducto | (null) | null;
  unidadMedida?: UnidadMedida | (null) | null;
  marca?: Marca | (null) | null;
}

export interface Proveedor {
  id?: number;
  empresa_id: number;
  tipo_identificacion: string;
  numero_identificacion: string;
  nombre: string;
  nombre_comercial?: string | null;
  email?: string | null;
  telefono?: string | null;
  direccion?: string | null;
  provincia?: string | null;
  canton?: string | null;
  distrito?: string | null;
  limite_credito?: number;
  plazo_credito_dias?: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Rol {
  id?: number;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  permisos?: Array<Permiso>;
}

export interface SalidaInventario {
  id?: number;
  empresa_id: number;
  almacen_id?: number | null;
  fecha_salida: string;
  tipo_salida?: ("Venta" | "Ajuste Negativo" | "Devolución Proveedor" | "Transferencia" | "Consumo Interno") | null;
  venta_id?: number | null;
  cliente_id?: number | null;
  proveedor_id?: number | null;
  documento_referencia?: string | null;
  estado: "Pendiente" | "Procesada" | "Cancelada";
  monto_total: number;
  observaciones?: string | null;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  almacen?: Almacen | (null) | null;
  cliente?: Cliente | (null) | null;
  proveedor?: Proveedor | (null) | null;
  venta?: Venta | (null) | null;
  detalles?: Array<DetalleSalidaInventario>;
}

export interface Sucursal {
  id?: number;
  empresa_id: number;
  nombre: string;
  direccion?: string | null;
  telefono?: string | null;
  email?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface TasaImpuesto {
  id?: number;
  tipo_impuesto_id: number;
  tasa_porcentaje: number;
  fecha_inicio_vigencia: string;
  fecha_fin_vigencia?: string | null;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  tipoImpuesto?: TipoImpuesto | (null) | null;
}

export interface TipoCuenta {
  id?: number;
  nombre: string;
  descripcion?: string | null;
  naturaleza: "Deudora" | "Acreedora";
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface TipoImpuesto {
  id?: number;
  codigo_hacienda: string;
  nombre: string;
  descripcion?: string | null;
  comentario: string;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface UnidadMedida {
  id?: number;
  codigo_dgt: string;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Usuario {
  id?: number;
  nombre: string;
  apellidos?: string | null;
  cargo_id?: number | null;
  email: string;
  empresa_id: number;
  telefono?: string | null;
  direccion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Venta {
  id?: number;
  empresa_id: number;
  sucursal_id: number;
  cliente_id?: number | null;
  usuario_id: number;
  fecha_venta: string;
  fecha_vencimiento?: string | null;
  tipo_comprobante?: string | null;
  numero_comprobante?: string | null;
  clave_numerica_hacienda?: string | null;
  moneda?: string;
  subtotal_bruto_total?: number;
  monto_descuento_total?: number;
  subtotal_neto_total?: number;
  monto_impuesto_total?: number;
  monto_total_venta: number;
  estado_venta: string;
  condicion_pago?: string | null;
  plazo_credito_dias?: number;
  estado_hacienda?: string;
  forma_pago_id: number;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  cliente?: Cliente | (null) | null;
  detalles?: Array<DetalleVenta>;
}

// ============================================================================
// OPENAPI ENDPOINT CATALOG
// ============================================================================

export interface SenselabApiPaths {
  "/api/": { GET: { operationId: "getEcosystemWelcome" } };
  "/api/ai/anomalies/accounting": { POST: { operationId: "detectAccountingAnomalies" } };
  "/api/ai/anomalies/audit": { POST: { operationId: "runFullAudit" } };
  "/api/ai/anomalies/cash-flow": { POST: { operationId: "detectCashFlowAnomalies" } };
  "/api/ai/anomalies/sales": { POST: { operationId: "detectSalesAnomalies" } };
  "/api/ai/cabys/batch": { POST: { operationId: "batchClassifyCabys" } };
  "/api/ai/cabys/categories": { GET: { operationId: "getCabysCategories" } };
  "/api/ai/cabys/classify": { POST: { operationId: "classifyProduct" } };
  "/api/ai/cabys/search": { GET: { operationId: "searchCabys" } };
  "/api/ai/cabys/suggest/{productoId}": { GET: { operationId: "suggestCabysForProduct" } };
  "/api/ai/cabys/validate/{code}": { GET: { operationId: "validateCabysCode" } };
  "/api/ai/chat": { POST: { operationId: "92158e7ae03de3da493d2c26b7dfa9bc" } };
  "/api/ai/chat/history": { DELETE: { operationId: "clearAiChatHistory" } };
  "/api/ai/chat/quick-stats": { GET: { operationId: "dfa8655d98fb5227bc57c301373f0a07" } };
  "/api/ai/chat/status": { GET: { operationId: "3ab85a5571559b1facb007ceb46d207d" } };
  "/api/ai/chat/suggestions": { GET: { operationId: "50575fe88c3901b7098f13d46f416427" } };
  "/api/ai/content/custom": { POST: { operationId: "generateCustomContent" } };
  "/api/ai/content/invoice-email": { POST: { operationId: "generateInvoiceEmail" } };
  "/api/ai/content/payment-reminder": { POST: { operationId: "generatePaymentReminder" } };
  "/api/ai/content/report": { POST: { operationId: "generateAIReport" } };
  "/api/ai/content/thank-you": { POST: { operationId: "generateThankYouEmail" } };
  "/api/ai/credit/analysis/{clienteId}": { GET: { operationId: "getDetailedCreditAnalysis" } };
  "/api/ai/credit/batch": { POST: { operationId: "batchCalculateCreditScore" } };
  "/api/ai/credit/evaluate": { POST: { operationId: "evaluateCreditTransaction" } };
  "/api/ai/credit/limit/{clienteId}": { GET: { operationId: "recommendCreditLimit" } };
  "/api/ai/credit/ranking": { GET: { operationId: "getCreditRanking" } };
  "/api/ai/credit/score/{clienteId}": { GET: { operationId: "calculateCreditScore" } };
  "/api/ai/ocr/scan": { POST: { operationId: "59e2123922b83c85ef62f019bbdce662" } };
  "/api/ai/ocr/scan-multiple": { POST: { operationId: "9034b03d09a26b950afa6e9b20ba7456" } };
  "/api/ai/ocr/schema": { GET: { operationId: "c363abd4c766d7f5e5048e555e5ac40f" } };
  "/api/ai/ocr/status": { GET: { operationId: "45d895a435f1d4805b29988086ab04e2" } };
  "/api/ai/predictions/alerts": { GET: { operationId: "getLowStockAlerts" } };
  "/api/ai/predictions/dashboard": { GET: { operationId: "getPredictionsDashboard" } };
  "/api/ai/predictions/product/{productoId}": { GET: { operationId: "predictProductDemand" } };
  "/api/ai/predictions/recommendations": { GET: { operationId: "getPurchaseRecommendations" } };
  "/api/ai/predictions/revenue": { GET: { operationId: "predictRevenue" } };
  "/api/ai/predictions/trends": { GET: { operationId: "getSalesTrends" } };
  "/api/almacenes": { GET: { operationId: "f61f06f5147ce97df7be3af71d61d424" }; POST: { operationId: "bf31688475550ccb73ed2d6a0dc10d7a" } };
  "/api/almacenes/{id}": { GET: { operationId: "b6d65b441eea90e6cdaea93eafa89bbb" }; PUT: { operationId: "7c23829b74611e952cd084d4a308da5f" }; DELETE: { operationId: "c72c27c6c60f10adba5dfc1edba3755b" } };
  "/api/apple/callback": { POST: { operationId: "handleAppleOAuthCallback" } };
  "/api/apple/redirect": { GET: { operationId: "redirectToAppleOAuth" } };
  "/api/archivos": { GET: { operationId: "15e567e29677c552f66f0c7b7e1f75a0" }; POST: { operationId: "27f03b67840b9b99eada07691289ece5" } };
  "/api/archivos/{id}": { GET: { operationId: "7643d0705ac6dfba177b76420904cd1e" }; PUT: { operationId: "60d881df3abf5081041fd0049821f779" }; DELETE: { operationId: "994d157f55ddbf8942dcc6edb8d3c6c6" } };
  "/api/archivos/{id}/descargar": { GET: { operationId: "263bf4b0f2c8c778ba52c4d527b7a629" } };
  "/api/asientos-contables": { GET: { operationId: "c65b86c548f5c55016df908868270857" }; POST: { operationId: "edec710cc87b90d3aaa518bd65fc3fc0" } };
  "/api/asientos-contables/{id}": { GET: { operationId: "b38faf7b1ac26345cd58a0d88c4b5003" }; PUT: { operationId: "5d5aba3ee04143babd6960d9f49ade93" }; DELETE: { operationId: "ba5a61eaba3d7fce2fc83e5c1e06424d" } };
  "/api/asientos-contables/{id}/mayorizar": { POST: { operationId: "mayorizarAsientoContable" } };
  "/api/asientos-contables/{id}/reversar": { POST: { operationId: "reversarAsientoContable" } };
  "/api/asientos-contables/{id}/validar": { GET: { operationId: "validarAsientoContable" } };
  "/api/auditoria-actividades": { GET: { operationId: "3e57ad08726fdc27d48aa1e1cc510fd6" } };
  "/api/auditoria-actividades/estadisticas": { GET: { operationId: "ad6717808ae07b1ae29f9a95916cea24" } };
  "/api/auditoria-actividades/exportar": { GET: { operationId: "25ba0441b0713c546c019f232640afc6" } };
  "/api/auditoria-actividades/{id}": { GET: { operationId: "5d74e80e4fe562ecd819f3499e2ff43c" } };
  "/api/auth/oauth/exchange": { POST: { operationId: "exchangeOAuthCode" } };
  "/api/buses-unidades": { GET: { operationId: "fc83874f9fdbc0e8337c51c5263a258b" }; POST: { operationId: "0a96852d8292d74aa9f4e6e8aff30080" } };
  "/api/buses-unidades/disponibles": { GET: { operationId: "8b39120420df92e77fe8132746dc97e0" } };
  "/api/buses-unidades/modelo/{modeloId}": { GET: { operationId: "6df65b353f0f90fbd0265c5e3d107eb7" } };
  "/api/buses-unidades/resumen-flota": { GET: { operationId: "9852a78f27e98a06632f16f175b0f273" } };
  "/api/buses-unidades/resumen/flota": { GET: { operationId: "resumenFlotaBuses" } };
  "/api/buses-unidades/{id}": { GET: { operationId: "2d7f30b7344aa16cd1e56c2f011b320c" }; PUT: { operationId: "694220770c1a4d0f6690e44c3d42ff7a" }; DELETE: { operationId: "9d833a3e1ee7376f2832c0bda9c4f81e" } };
  "/api/cabys": { GET: { operationId: "aade5469e054e39d1a6fcad8bd4909f0" }; POST: { operationId: "d8ce5f451c66ccdbf5f237153753bfaa" } };
  "/api/cabys/buscar": { GET: { operationId: "c4faa6fb5084a0c34d535fc36996376a" } };
  "/api/cabys/categoria/{categoriaId}": { GET: { operationId: "cabysPorCategoria" } };
  "/api/cabys/{codigo}": { GET: { operationId: "23135bfd621c1b1c0cbd726ccad50463" } };
  "/api/cabys/{id}": { PUT: { operationId: "c9b8511d0692923726324f94c0ec32b5" }; DELETE: { operationId: "8730feb4bd07e19f1f2ad48a3cab7635" } };
  "/api/caja-chica": { GET: { operationId: "a761ae17a887de1639e7893e7263e39c" }; POST: { operationId: "2bb48653a2b2ff86ebc3142fccc41512" } };
  "/api/caja-chica/abiertas/list": { GET: { operationId: "cajaChicaAbiertas" } };
  "/api/caja-chica/responsable/{responsableId}": { GET: { operationId: "cajaChicaPorResponsable" } };
  "/api/caja-chica/resumen/por-estado": { GET: { operationId: "cajaChicaResumenPorEstado" } };
  "/api/caja-chica/{cajaChica}/liquidar": { POST: { operationId: "liquidarCajaChica" } };
  "/api/caja-chica/{cajaChica}/reabrir": { POST: { operationId: "reabrirCajaChica" } };
  "/api/caja-chica/{id}": { GET: { operationId: "2a9dd637f595ff929b1cee362983a3f3" }; PUT: { operationId: "ae15160b785b3c274c3e2a22dae3ee23" }; DELETE: { operationId: "e5ea56e5768ecc3eb7b452e656084cf6" } };
  "/api/caja-chica/{id}/cerrar": { POST: { operationId: "c29af1c9b79857835b1a5d02be37975a" } };
  "/api/cajas": { GET: { operationId: "4fb3e933ae2388365915fba1a751579b" }; POST: { operationId: "dc7d1684aa04357f55560fbb0c34fce7" } };
  "/api/cajas/activas/list": { GET: { operationId: "cajasActivas" } };
  "/api/cajas/sucursal/{sucursalId}": { GET: { operationId: "cajasPorSucursal" } };
  "/api/cajas/{caja}/toggle-activo": { POST: { operationId: "toggleCajaActivo" } };
  "/api/cajas/{id}": { GET: { operationId: "5ff9220d5282873e7a3819981b2c111a" }; PUT: { operationId: "29926dc48e5e71021bf5c9cef8833fb2" }; DELETE: { operationId: "01b639fbd862714c2da4db1c6aeba8b5" } };
  "/api/cargos": { GET: { operationId: "5bbe69e087438bcd8dc6dc65a2c150b6" }; POST: { operationId: "bd7d527993269a780dfc6c3b7f74bb4a" } };
  "/api/cargos/{id}": { GET: { operationId: "6731b019f3a89c3b8e9600f8f7667d8e" }; PUT: { operationId: "6afe63a7a8ecf47f34816d742913d737" }; DELETE: { operationId: "ff29f710fe140146feef7ce21d97340d" } };
  "/api/categorias-productos": { GET: { operationId: "efc178942d7e00b25a07aff3a2534a2b" }; POST: { operationId: "f9ddc76d7f6c4a814d4fa799889c0875" } };
  "/api/categorias-productos/{id}": { GET: { operationId: "9d4f688b34aa4949ef552d7e7d0555f5" }; PUT: { operationId: "67ce4b38409341bf0d6aeef87814714f" }; DELETE: { operationId: "f21fad9ee9752750ced5b85baca47613" } };
  "/api/clientes": { GET: { operationId: "3a57b08de151e7cd5320b7d179a27067" }; POST: { operationId: "9ee7eb52166cc3936b93dbb36af8c1ad" } };
  "/api/clientes/buscar/identificacion": { GET: { operationId: "buscarClientePorIdentificacion" } };
  "/api/clientes/{cliente}/enriquecer-hacienda": { POST: { operationId: "enriquecerClienteDesdeHacienda" } };
  "/api/clientes/{cliente}/saldo": { GET: { operationId: "getClienteSaldo" } };
  "/api/clientes/{id}": { GET: { operationId: "162c715b411205e9685f1d74715e2ef4" }; PUT: { operationId: "a7d7f42620f809e7c6510f7b5e93b3e8" }; DELETE: { operationId: "03dc873b54952562acc0e32afab8a1bf" } };
  "/api/codigo-actividad-economica": { GET: { operationId: "ce8daa344fe1c7146fa01d2f9e0506d1" }; POST: { operationId: "da6de9d0854cef8ad45d906fcdc07344" } };
  "/api/codigo-actividad-economica/{id}": { GET: { operationId: "170655dda4298cda24cd0c0edb4bb650" }; PUT: { operationId: "d0e9000225d90d941a3f7e43725203eb" }; DELETE: { operationId: "bdcdddc82544bc7c9b3cf1eaa1f71ea3" } };
  "/api/compliance/audit-logs": { GET: { operationId: "getComplianceAuditLogs" } };
  "/api/compliance/audit-logs/{id}": { GET: { operationId: "getComplianceAuditLogDetail" } };
  "/api/compliance/dashboard": { GET: { operationId: "getComplianceDashboard" } };
  "/api/compliance/report/gdpr": { GET: { operationId: "getGdprComplianceReport" } };
  "/api/compliance/retention-policies": { GET: { operationId: "getRetentionPolicies" } };
  "/api/compliance/retention-policies/{id}": { GET: { operationId: "getRetentionPolicyDetail" } };
  "/api/compliance/retention-policies/{id}/execute": { POST: { operationId: "executeRetentionPolicy" } };
  "/api/comprobantes": { GET: { operationId: "e1f0bd433c33729646d8bb204af35411" }; POST: { operationId: "ab1caa1064a11563e0af8246f511eaf2" } };
  "/api/comprobantes-recibidos-electronicos": { GET: { operationId: "ae1cba1da308569eb4d1c36a315f56df" }; POST: { operationId: "e63871308bd6885304387cadd26aa2d6" } };
  "/api/comprobantes-recibidos-electronicos/pendientes/list": { GET: { operationId: "cdde6eb1e1561498254acd9b6e2eb26c" } };
  "/api/comprobantes-recibidos-electronicos/proveedor/{proveedorId}": { GET: { operationId: "619c2224a4b92cfa35f3e618cf33a179" } };
  "/api/comprobantes-recibidos-electronicos/resumen/por-estado": { GET: { operationId: "07559a1c53fcec5a34cfbe2f34cd26e1" } };
  "/api/comprobantes-recibidos-electronicos/{id}": { GET: { operationId: "e1d316e4b4a70e88262e7ccec4629e97" }; PUT: { operationId: "1385025470e2dfb926db7b8e1cbed1b0" }; DELETE: { operationId: "c7026cb262c66a522491caa56bbc5895" } };
  "/api/comprobantes-recibidos-electronicos/{id}/actualizar-respuesta-hacienda": { PUT: { operationId: "384dbdb3da8b135dca341a002c095529" } };
  "/api/comprobantes-recibidos-electronicos/{id}/confirmar": { POST: { operationId: "ee07f2e899b93ff8526f1ea075f7ef79" } };
  "/api/comprobantes-recibidos-electronicos/{id}/rechazar": { POST: { operationId: "69e79e13756fda7bc171a1301651b767" } };
  "/api/comprobantes/estadisticas": { GET: { operationId: "4c1ea9b15bb91e56975d10a401074747" } };
  "/api/comprobantes/validar-exoneracion": { POST: { operationId: "dc8560c0a65a3878d9bbd49aa67f237e" } };
  "/api/comprobantes/{id}": { GET: { operationId: "77107385d0ee9d4e2057f74c5644d079" } };
  "/api/comprobantes/{id}/anular": { POST: { operationId: "5a13c85d8b38d01e9b3ee43c5211bd9c" } };
  "/api/comprobantes/{id}/reenviar": { POST: { operationId: "9e57f75a14f69ac2cb31a45d7746b28f" } };
  "/api/comprobantes/{id}/xml": { GET: { operationId: "4534191ae059f8d02fbaf6c1264c6457" } };
  "/api/conciliaciones": { GET: { operationId: "listarConciliacionesBancarias" } };
  "/api/conciliaciones/cuenta/{cuentaBancariaId}/pendientes": { GET: { operationId: "listarMovimientosPendientesConciliacion" } };
  "/api/conciliaciones/ejecutar": { POST: { operationId: "ejecutarConciliacionBancaria" } };
  "/api/conciliaciones/importar-extracto": { POST: { operationId: "importarExtractoBancario" } };
  "/api/conciliaciones/movimientos/{movimientoId}/conciliar": { POST: { operationId: "conciliarMovimientoBancarioManual" } };
  "/api/conciliaciones/{id}": { GET: { operationId: "obtenerConciliacionBancaria" } };
  "/api/configuraciones": { GET: { operationId: "4e67512df0f8f836210e0271fc581709" }; POST: { operationId: "1fa6e9d5f17dd9741b626814b2d82ac4" } };
  "/api/configuraciones/actualizar-multiples": { POST: { operationId: "b6d83f4b2c8f5e54a67f783df1794035" } };
  "/api/configuraciones/clave/{clave}": { GET: { operationId: "e5b0b12bb0e05664bd447e416e14a51f" } };
  "/api/configuraciones/valor/{clave}": { GET: { operationId: "78c6cf39e828d35fb1813ec2460e88cb" } };
  "/api/configuraciones/{id}": { GET: { operationId: "faa2ede4212e0eec7590ae94e4ef73c2" }; PUT: { operationId: "e870d00a17998aab9036a2f44cec73ba" }; DELETE: { operationId: "c7e2a8945833d1afb3babec567f67e39" } };
  "/api/consecutivo-fe": { GET: { operationId: "c64094db15d22c1b4b71903b7aaec875" }; POST: { operationId: "612df2f5f61059a580aeed5708f61391" } };
  "/api/consecutivo-fe/{id}": { GET: { operationId: "c220601171d20f45f97d34d8ff6d899b" }; PUT: { operationId: "8d9933cce471ae267b4bf78e3d2e4017" }; DELETE: { operationId: "d71d4a02f4e7ee67a4abead438aad933" } };
  "/api/cr/aresep/paradas": { GET: { operationId: "97ec4784c7630a745f04d40aad3a1880" } };
  "/api/cr/aresep/pliego-tarifario": { GET: { operationId: "bee77a286e92f5110e6c86bf4fc04dd4" } };
  "/api/cr/bccr/indicadores": { GET: { operationId: "d94b10b6e0aed222155b2693096e2c2e" } };
  "/api/cr/bccr/tipo-cambio/sincronizar-historico": { POST: { operationId: "15aba93356b1e7b3e5e871fdf84df205" } };
  "/api/cr/cabys/consultar": { GET: { operationId: "a3d02b67118ab11c95550d8ef293fc8a" } };
  "/api/cr/combustibles/precios": { GET: { operationId: "e42a163fb6504448430dce99bd66f1f0" } };
  "/api/cr/contribuyentes/{identificacion}": { GET: { operationId: "3f8f4344782197c3c8d28dd43f443cdb" } };
  "/api/cr/exoneraciones/{autorizacion}": { GET: { operationId: "ccdbdb7e61005cf9f0154cdb33df2114" } };
  "/api/cr/regimen-especial/{tipo}/{identificacion}": { GET: { operationId: "c2b22f39f1ebb2b861a454521285d27c" } };
  "/api/cr/tipo-cambio": { GET: { operationId: "d5189060a5c4139d443cabf0f14d3a2b" } };
  "/api/cr/tipo-cambio/sincronizar": { POST: { operationId: "3c6055cc50dd463447184a0fcf231c6b" } };
  "/api/cuenta-bancaria": { GET: { operationId: "a4ae912d2746447448d8b0b7e2d9a5a6" }; POST: { operationId: "e6a9e8325132df4f5804a9a5a65e33ba" } };
  "/api/cuenta-bancaria/{id}": { GET: { operationId: "26b0c10963afe472b9366fe55cda21b0" }; PUT: { operationId: "49134e498c03b10c4c66a842895e43db" }; DELETE: { operationId: "3940fec1f52807895d0d9176374c0e0b" } };
  "/api/cuentas-contables": { GET: { operationId: "698ee28461674d4d07ef36974446720f" }; POST: { operationId: "d9db8afcbe2eeaf47936ac807cae0178" } };
  "/api/cuentas-contables/arbol": { GET: { operationId: "399c0ce572fb35460f1d4f4723c557c1" } };
  "/api/cuentas-contables/codigo/{codigo}": { GET: { operationId: "cuentaContablePorCodigo" } };
  "/api/cuentas-contables/naturaleza/{naturaleza}": { GET: { operationId: "cuentasContablesPorNaturaleza" } };
  "/api/cuentas-contables/para-movimientos": { GET: { operationId: "41922783434ea942c4384d3b37fa55e0" } };
  "/api/cuentas-contables/tipo/{tipoCuentaId}": { GET: { operationId: "cuentasContablesPorTipo" } };
  "/api/cuentas-contables/{id}": { GET: { operationId: "ecd88fc26306471a8f6311eb83c665f5" }; PUT: { operationId: "77e485f642e9025c5331651c798feee0" }; DELETE: { operationId: "4fc002307f33bcbe007a03703fbbc41d" } };
  "/api/cuentas-por-cobrar": { GET: { operationId: "1bed8809eafa5a229d27cbf390d5cf64" }; POST: { operationId: "70c6a02bee73ad3e59c12dcbec097f8e" } };
  "/api/cuentas-por-cobrar/cliente/{clienteId}": { GET: { operationId: "cuentasPorCobrarPorCliente" } };
  "/api/cuentas-por-cobrar/resumen": { GET: { operationId: "af30dafcec5caa84f4fe7bc6389d5277" } };
  "/api/cuentas-por-cobrar/vencidas": { GET: { operationId: "ed67cab5478578378be815564a5a9f6b" } };
  "/api/cuentas-por-cobrar/{id}": { GET: { operationId: "262e065fc7b7f2b57926e0b4613847ab" }; PUT: { operationId: "cf28d2ca43ed17f6609dbfde81d9b68d" }; DELETE: { operationId: "63e5e1b8da09cc677f323d3d0f292e8a" } };
  "/api/cuentas-por-pagar": { GET: { operationId: "a19197cb07c9e5979b801c052c3f45a3" }; POST: { operationId: "da5d4258468ab22807c64c80f0a744c0" } };
  "/api/cuentas-por-pagar/por-vencer/list": { GET: { operationId: "cuentasPorPagarPorVencer" } };
  "/api/cuentas-por-pagar/proveedor/{proveedorId}": { GET: { operationId: "cuentasPorPagarPorProveedor" } };
  "/api/cuentas-por-pagar/resumen": { GET: { operationId: "932a100a31449601f3320adf09f8e772" } };
  "/api/cuentas-por-pagar/vencidas": { GET: { operationId: "072ec74013bc2b59015da504fd817238" } };
  "/api/cuentas-por-pagar/{id}": { GET: { operationId: "298b625efb7b86e3219be3deb8ca199d" }; PUT: { operationId: "f755b1b6b4711bdac02b60a0c12b42d6" }; DELETE: { operationId: "aa1e7f2fbac1bc3660bd36ee4ba67105" } };
  "/api/dashboard": { GET: { operationId: "0c02e8e96584bfadc9edc53dbada43e2" } };
  "/api/dashboard/invalidar-cache": { POST: { operationId: "baeb9416479352f7cd130919f97d8df3" } };
  "/api/declaracion-tributaria": { GET: { operationId: "384f76d519cac5b638732d770adb7ddf" }; POST: { operationId: "506fac781dc27512d9f880650ba8780c" } };
  "/api/declaracion-tributaria/{id}": { GET: { operationId: "082b4a00b2651db792107678631418e3" }; PUT: { operationId: "2932292d2f7b2bfdd42d48685131eaaf" }; DELETE: { operationId: "1ec67c8f6d2ffde677b18054dc77092a" } };
  "/api/deduccion-legal": { GET: { operationId: "811f29a34447f39b07696000ff6028a8" }; POST: { operationId: "3e2b6612dc0ac39a4537370d0326b80f" } };
  "/api/deduccion-legal/{id}": { GET: { operationId: "85c056a22f74bea3f407a7863e4652fd" }; PUT: { operationId: "bfb8f59422c5319ab2ea9bf9f8951175" }; DELETE: { operationId: "c3fd373b8ee6ca72322a31b6b9b0c6d2" } };
  "/api/detalle-ordenes-compra": { GET: { operationId: "751068b8cdf3d365c85827644b732cff" }; POST: { operationId: "f684285efa35245cf4afd1b009ef0262" } };
  "/api/detalle-ordenes-compra/{id}": { GET: { operationId: "94452f4878f25be143bf6a0b6694e5c4" }; PUT: { operationId: "0c8d2d0b9c1b63d04af5de2d9b4abb3a" }; DELETE: { operationId: "6ff37b45cf9f67ad0966226b9a325b05" } };
  "/api/detalle-ventas": { GET: { operationId: "a797fdb88bc8755b5f3bc881040e815e" }; POST: { operationId: "1640246d3ac0a3f0d62d1a19262302fd" } };
  "/api/detalle-ventas/{id}": { GET: { operationId: "460eea2ca3989ca16ee23272e427d53f" }; PUT: { operationId: "68736bf0d1dfdb1f77582d6fcd8c844e" }; DELETE: { operationId: "eecd0961f60c4a5ca383fd971c8b0b44" } };
  "/api/detalles-asientos": { GET: { operationId: "831b7ac769f595445fc87fd8670542b8" } };
  "/api/detalles-asientos/balance-comprobacion": { GET: { operationId: "653612ff1baa7842ac497a00e8e7fb9b" } };
  "/api/detalles-asientos/cuenta/{cuentaContableId}": { GET: { operationId: "c89ead813031027ffb8f0982d4a25f1c" } };
  "/api/detalles-asientos/libro-mayor": { GET: { operationId: "f50614ed6df538a282818e1dd5456249" } };
  "/api/detalles-asientos/{id}": { GET: { operationId: "01d40057a3de1c0c6142eb67826b2c4a" } };
  "/api/detalles-entradas-inventario": { POST: { operationId: "ed3ae6e0187e63a36da78d0de1e60511" } };
  "/api/detalles-entradas-inventario/{id}": { GET: { operationId: "610bc84f2185fe1397ff7c503eca1fb2" }; PUT: { operationId: "064db0756f0fbafe30bea52447abb076" }; DELETE: { operationId: "0894e4c91671532d619eb1e980c95492" } };
  "/api/detalles-presupuestos": { POST: { operationId: "c9834cf77342e18b2b1519b870a031ea" } };
  "/api/detalles-presupuestos/{id}": { GET: { operationId: "aec8594a21f75b14d7a7931b8ab2396f" }; PUT: { operationId: "590e73bbd6329e67ad1c433a7c4ed4ca" }; DELETE: { operationId: "b7020358f8cacbc18bba5460b0668124" } };
  "/api/detalles-salidas-inventario": { POST: { operationId: "9b1c2a7e5c6d8d72fa39770a0d4ef3a6" } };
  "/api/detalles-salidas-inventario/{id}": { GET: { operationId: "4869f617dbce023c3e4f9cc02e583a17" }; PUT: { operationId: "b249e012dad1590199051b5b94615361" }; DELETE: { operationId: "605ed7686bbb79ad8729dc3164d9b8a1" } };
  "/api/empleados": { GET: { operationId: "8eb442fb48a9986f146dfe2d189e0f35" }; POST: { operationId: "07a84cb11dd1dc24fce5f1b7abcd09e4" } };
  "/api/empleados/activos/list": { GET: { operationId: "empleadosActivos" } };
  "/api/empleados/cargo/{cargoId}": { GET: { operationId: "empleadosPorCargo" } };
  "/api/empleados/sucursal/{sucursalId}": { GET: { operationId: "empleadosPorSucursal" } };
  "/api/empleados/{id}": { GET: { operationId: "5bcf15ebe357d0f0539eb8ab7e13cdae" }; PUT: { operationId: "f7428f349f0166fdf8f46320ccd1f669" }; DELETE: { operationId: "866f9e07c5da23613f5a60f136deed36" } };
  "/api/empresas": { GET: { operationId: "306cefa0f8fe88af562dba09cb2bbcf8" }; POST: { operationId: "966c4473cc456ff4b3a65e1fe6addd42" } };
  "/api/empresas/{empresa}": { PUT: { operationId: "527662926c4d2c156581ee61975f24fc" } };
  "/api/empresas/{id}": { GET: { operationId: "a60fbba545487b25f52d270f3551e6ef" }; DELETE: { operationId: "ecf374a090235a5209587b781d988870" } };
  "/api/entidad-etiqueta": { GET: { operationId: "ed353a6ecadbfdf353e18c331a46a163" }; POST: { operationId: "e5a41d98c970bae02cf61ba31846b75c" } };
  "/api/entidad-etiqueta/asignar-multiples": { POST: { operationId: "9c30d19651ebda6476c3abf7dad8da78" } };
  "/api/entidad-etiqueta/por-entidad": { GET: { operationId: "fe1d31397965e1fb84a771a3cd9b2ad1" } };
  "/api/entidad-etiqueta/por-etiqueta/{etiquetaId}": { GET: { operationId: "7ff1e2469fd371570a53d9174a92e8fd" } };
  "/api/entidad-etiqueta/remover-multiples": { POST: { operationId: "8de6a99f0f0ffd0191c264a188e0ac72" } };
  "/api/entidad-etiqueta/sincronizar": { POST: { operationId: "16765a6d6cea4a3b1b23d5a78f2ea521" } };
  "/api/entidad-etiqueta/{id}": { GET: { operationId: "6a11c6266c2befd45de1e29ef1acce3d" }; PUT: { operationId: "eb92b1cd106519721ae920a25a8511db" }; DELETE: { operationId: "0970ff24d925aa7277318bdee9a329bc" } };
  "/api/entradas-inventario": { GET: { operationId: "63a374d6630d5c0216c1bd3db025bfdf" }; POST: { operationId: "1cf5d4d8cf51f4548d45843deb8afa6e" } };
  "/api/entradas-inventario/almacen/{almacenId}": { GET: { operationId: "entradasInventarioPorAlmacen" } };
  "/api/entradas-inventario/pendientes/list": { GET: { operationId: "entradasInventarioPendientes" } };
  "/api/entradas-inventario/proveedor/{proveedorId}": { GET: { operationId: "entradasInventarioPorProveedor" } };
  "/api/entradas-inventario/resumen/por-tipo": { GET: { operationId: "entradasInventarioResumenPorTipo" } };
  "/api/entradas-inventario/{entradaId}/detalles": { GET: { operationId: "94a817e592b95f2f17fd10b684c3b6c8" } };
  "/api/entradas-inventario/{id}": { GET: { operationId: "8489cf3d8b614f32989106d0fa389ef6" }; PUT: { operationId: "9c63ada340cb089067e83bd20d30a8de" }; DELETE: { operationId: "8bb8730f0756cfa697ee981fad5159c9" } };
  "/api/entradas-inventario/{id}/cancelar": { POST: { operationId: "23ac85f6796ab9a13f608d95f2f7bb76" } };
  "/api/entradas-inventario/{id}/procesar": { PUT: { operationId: "795e1a4337a1aabcd7011cdd9195b1a4" } };
  "/api/etiquetas": { GET: { operationId: "87d45c7851180b9ec81e0b1f78d1e11c" }; POST: { operationId: "43f9c0e22da1b2837425f333eb9a8577" } };
  "/api/etiquetas/buscar": { GET: { operationId: "buscarEtiquetas" } };
  "/api/etiquetas/estadisticas/uso": { GET: { operationId: "etiquetasEstadisticasUso" } };
  "/api/etiquetas/todas/list": { GET: { operationId: "etiquetasTodas" } };
  "/api/etiquetas/{id}": { GET: { operationId: "7326f3b413d6ed26c6dec23538efa20d" }; PUT: { operationId: "2076f6639c23988bb42c5e82bd18e3b5" }; DELETE: { operationId: "d857f12b9c22c051939ae8bce0aed388" } };
  "/api/fe-certificados-digitales": { GET: { operationId: "b67ee0581d25dba3dc2ec024bec7ecfb" }; POST: { operationId: "bd43e58ea110a22452badb20f155fb5d" } };
  "/api/fe-certificados-digitales/activo": { GET: { operationId: "eab0c1ed418e089ec105205fe6536c54" } };
  "/api/fe-certificados-digitales/proximos-vencer": { GET: { operationId: "cdc14a2a88067ad9296fb40fbcb87f47" } };
  "/api/fe-certificados-digitales/{id}": { GET: { operationId: "e5eedcbed0e6f1f30121e120329e3195" }; PUT: { operationId: "fa2af31f71259e1134756b5426b98785" }; DELETE: { operationId: "ab58afb9c2db5b9ab416671ce41ad555" } };
  "/api/fe-certificados-digitales/{id}/activar": { POST: { operationId: "b70f1cfd4756a6c95785aadcea6461df" } };
  "/api/fe-certificados-digitales/{id}/desactivar": { POST: { operationId: "3a692bfe9e39a9561e5f80dec08bdf1d" } };
  "/api/formas-pago": { GET: { operationId: "81df0cc6ef64afa607659549d985045b" }; POST: { operationId: "75eced8ed0936c8693e5452a6cd105e8" } };
  "/api/formas-pago/{id}": { GET: { operationId: "7b7b814969d89f9a87b8602c711a30d5" }; PUT: { operationId: "760d8aea955aa9dd99828f97a081382b" }; DELETE: { operationId: "c13d7192b5f793696d821cbc2c967401" } };
  "/api/gdpr/requests": { GET: { operationId: "listGdprRequests" }; POST: { operationId: "createGdprRequest" } };
  "/api/gdpr/requests/admin/stats": { GET: { operationId: "getGdprStats" } };
  "/api/gdpr/requests/{id}": { GET: { operationId: "getGdprRequest" } };
  "/api/gdpr/requests/{id}/approve": { POST: { operationId: "approveGdprRequest" } };
  "/api/gdpr/requests/{id}/reject": { POST: { operationId: "rejectGdprRequest" } };
  "/api/gdpr/requests/{id}/verify": { POST: { operationId: "verifyGdprIdentity" } };
  "/api/google/callback": { GET: { operationId: "handleGoogleOAuthCallback" } };
  "/api/google/redirect": { GET: { operationId: "redirectToGoogleOAuth" } };
  "/api/health/details": { GET: { operationId: "healthDetails" } };
  "/api/health/live": { GET: { operationId: "healthLiveness" } };
  "/api/health/metrics": { GET: { operationId: "healthMetrics" } };
  "/api/health/ready": { GET: { operationId: "healthReadiness" } };
  "/api/horarios-rutas": { GET: { operationId: "3d4928c5a8bb1036f79f36ae3767e0a5" }; POST: { operationId: "b46c74f68c70a18e39958995f9b3a644" } };
  "/api/horarios-rutas/proximos-disponibles": { GET: { operationId: "80d8a4d84ffef7c7096f968cccfa0865" } };
  "/api/horarios-rutas/{id}": { GET: { operationId: "5320953a98bfff54b1d4653bcfac984b" }; PUT: { operationId: "9e2be893d13ab7933fe234a079d8a34d" }; DELETE: { operationId: "681f68fabc2cbe18041941fe92ab3832" } };
  "/api/horarios-rutas/{id}/asientos-disponibles": { GET: { operationId: "400e975b0d2d19ec88f776763e121ba1" } };
  "/api/horarios-rutas/{id}/cancelar": { POST: { operationId: "e6f05272c17dc3fc5156b968b6f33e26" } };
  "/api/horarios-rutas/{id}/finalizar-viaje": { POST: { operationId: "0abe167a9f6e408074e6cc370bce01bf" } };
  "/api/horarios-rutas/{id}/iniciar-viaje": { POST: { operationId: "46ecba4171d4f9e51faa5ecdcaedf81c" } };
  "/api/internal/caddy/ask": { GET: { operationId: "caddyOnDemandTlsAsk" } };
  "/api/inventario-producto": { GET: { operationId: "14d4c07e3bec145820ceeed88d5ecaba" }; POST: { operationId: "2c70eddee102afd7cacf5a6605b1508e" } };
  "/api/inventario-producto/almacen/{almacenId}": { GET: { operationId: "763081400ab338e56a131ba129092959" } };
  "/api/inventario-producto/bajo-stock-minimo": { GET: { operationId: "967d083319abe17c569121920a6906dd" } };
  "/api/inventario-producto/resumen-por-almacen": { GET: { operationId: "0bce155949a0bda7bdc7372e90b907a8" } };
  "/api/inventario-producto/sobre-stock-maximo": { GET: { operationId: "f739c3949a56e08cea13f403061860f0" } };
  "/api/inventario-producto/{id}": { GET: { operationId: "d332dfebbd3705f6d0a1aae54de68233" }; PUT: { operationId: "fb1669d3da3eb505bfba60db1503c2ff" }; DELETE: { operationId: "962b060ed5905da20f8b8a9b12663393" } };
  "/api/inventario/entradas": { GET: { operationId: "dc488346f7f77194494e9ec79f05b402" }; POST: { operationId: "afc264195996778ecf3921af4a4d931e" } };
  "/api/inventario/entradas/{id}": { GET: { operationId: "e6a4c9734717bb15ac8e0cd4dfadadc0" } };
  "/api/inventario/entradas/{id}/cancelar": { POST: { operationId: "1304e6c7dfaa427ef19904a5f7347044" } };
  "/api/inventario/kardex/{productoId}": { GET: { operationId: "obtenerKardexProducto" } };
  "/api/inventario/salidas": { GET: { operationId: "445c4130108e24773fbb6ef99a32a421" }; POST: { operationId: "e645e551e310dce8034f7c75ddff34d4" } };
  "/api/inventario/salidas/{id}": { GET: { operationId: "43d67072bee217160bf79a45a17dfcb5" } };
  "/api/inventario/salidas/{id}/cancelar": { POST: { operationId: "f05f4d6108f7bef47aa01199df9c76bb" } };
  "/api/log-acceso-sistema": { GET: { operationId: "1f93f4f3c52dd6cefff48e3fd110ff56" }; POST: { operationId: "ecd71f6fafca6bb1b8562afd97623ed7" } };
  "/api/log-acceso-sistema/{id}": { GET: { operationId: "2fce0684217b2c676a9eb927264ae67b" }; PUT: { operationId: "83782b2fc918ca067ede18bacf4d6060" }; DELETE: { operationId: "c57ce80f480e58825aa3458212481dc8" } };
  "/api/login": { POST: { operationId: "login" } };
  "/api/login/mfa": { POST: { operationId: "loginMfa" } };
  "/api/logout": { POST: { operationId: "logout" } };
  "/api/marcas": { GET: { operationId: "ce6ad10f4c73486f545dd673e1867f7f" }; POST: { operationId: "63ffd61c9ee5a8aa49ad75ff6d5840a3" } };
  "/api/marcas/{id}": { GET: { operationId: "9680fa5c179017437a9258536ca77af2" }; PUT: { operationId: "7101209c31c5799132c163021662db4d" }; DELETE: { operationId: "da9c21b4084517c4369990facb91c943" } };
  "/api/mensaje-hacienda": { GET: { operationId: "331a2c3a7956b9186842cd227ef140b6" }; POST: { operationId: "0b95da81ec904a4b7da698222ec96b16" } };
  "/api/mensaje-hacienda/{id}": { GET: { operationId: "9ba7657ba2113fb41e81f0bb3636ae36" }; PUT: { operationId: "63ccaad482befa022b64462b4e5c3c12" }; DELETE: { operationId: "63ba4709121198143d957864db45cb16" } };
  "/api/metrics": { GET: { operationId: "getPrometheusMetrics" } };
  "/api/metrics/health": { GET: { operationId: "getMetricsHealth" } };
  "/api/modelos-buses": { GET: { operationId: "7514eeb8b53ce086dcfdf06dae350da4" }; POST: { operationId: "8d85a659778837c167077db99b530f02" } };
  "/api/modelos-buses/activos": { GET: { operationId: "75a0d175de2a95ac1aed721a7363d875" } };
  "/api/modelos-buses/{id}": { GET: { operationId: "c2fe1f50ed4ebbc3a5c75b51d9a29b23" }; PUT: { operationId: "c58e72f43f3044ec60abbf2d86f93d45" }; DELETE: { operationId: "3f769254391539f0c8f812c94838cb61" } };
  "/api/movimiento-bancario": { GET: { operationId: "ba3b64d8fda77d4990352acc14437958" }; POST: { operationId: "5e95c5d0955184141f34443b4890ae70" } };
  "/api/movimiento-bancario/{id}": { GET: { operationId: "27adb8e0b10c8fd04b6dbb2a113d9d18" }; PUT: { operationId: "fc250b5fc2472f455f34ae57c5c44b15" }; DELETE: { operationId: "f7ed72aaa947ee9ef6f1a1970569a1f3" } };
  "/api/movimientos-caja-chica": { GET: { operationId: "2416d76919ac2ea5a09bdf4adc28d23d" }; POST: { operationId: "91e013f610053b4f13580a34ba6bc7a0" } };
  "/api/movimientos-caja-chica/caja/{cajaChicaId}": { GET: { operationId: "movimientosCajaChicaPorCaja" } };
  "/api/movimientos-caja-chica/resumen/totales": { GET: { operationId: "movimientosCajaChicaTotalPorTipo" } };
  "/api/movimientos-caja-chica/tipo/{tipo}": { GET: { operationId: "movimientosCajaChicaPorTipo" } };
  "/api/movimientos-caja-chica/{id}": { GET: { operationId: "7b3431beaae5753b243afba3eb847602" }; PUT: { operationId: "5cdd02c8f87ce3cd6600662f34d6cb0f" }; DELETE: { operationId: "b021c79c121f1cf9ba6b3692b288de17" } };
  "/api/nomina-empleados": { GET: { operationId: "9553fb0b9da8a4bc5fdd29b661873544" }; POST: { operationId: "3a2880ea5114e8eb55e20023c1b07984" } };
  "/api/nomina-empleados/empleado/{empleadoId}": { GET: { operationId: "nominaEmpleadosPorEmpleado" } };
  "/api/nomina-empleados/periodo/{periodoId}": { GET: { operationId: "nominaEmpleadosPorPeriodo" } };
  "/api/nomina-empleados/resumen/periodo/{periodoId}": { GET: { operationId: "nominaEmpleadosResumenPorPeriodo" } };
  "/api/nomina-empleados/{id}": { GET: { operationId: "53295078589d83e35c091fbc7bb0d5fe" }; PUT: { operationId: "7c16372c3b711858839c2f658fd28a79" }; DELETE: { operationId: "db9f40902d30d94cb3c563452c627f30" } };
  "/api/notificaciones": { GET: { operationId: "009d342446713d7972db962e185ffe35" }; POST: { operationId: "41d65cea4c009d5c8498efa5c4c8328b" } };
  "/api/notificaciones/marcar-todas-leidas": { POST: { operationId: "9117f0e29f4e1d496f9ae998220ed330" } };
  "/api/notificaciones/{id}": { GET: { operationId: "51cf763d1e34cf1f9bf294d9047a5b1c" }; DELETE: { operationId: "72c35237338bc0caba903154254725f8" } };
  "/api/notificaciones/{id}/marcar-leida": { POST: { operationId: "e0cc1b68affadcafbca36c433501afab" } };
  "/api/observabilidad/colas": { GET: { operationId: "obtenerEstadoColas" } };
  "/api/observabilidad/colas/fallidos/{uuid}": { DELETE: { operationId: "eliminarJobFallido" } };
  "/api/observabilidad/colas/reintentar": { POST: { operationId: "reintentarJobsFallidos" } };
  "/api/ordenes-compra": { GET: { operationId: "f9c1b07b21073dba6d6804a09b0c511e" }; POST: { operationId: "8529c6f7ffb013f5c17326754ddb3441" } };
  "/api/ordenes-compra/pendientes/list": { GET: { operationId: "ordenesCompraPendientes" } };
  "/api/ordenes-compra/proveedor/{proveedorId}": { GET: { operationId: "ordenesCompraPorProveedor" } };
  "/api/ordenes-compra/{id}": { GET: { operationId: "ae6e256261250ce6e11dc5d6eccf04d6" }; PUT: { operationId: "87032e908784ac426e2bb56359901b45" }; DELETE: { operationId: "3634fe695e66012d43fd9e56fe054950" } };
  "/api/ordenes-compra/{ordenCompra}/aprobar": { POST: { operationId: "aprobarOrdenCompra" } };
  "/api/ordenes-compra/{ordenCompra}/cancelar": { POST: { operationId: "cancelarOrdenCompra" } };
  "/api/ordenes-compra/{ordenCompra}/recibir": { POST: { operationId: "recibirOrdenCompra" } };
  "/api/pagos": { GET: { operationId: "3ca9f79a1f4538ea857cb301bd338f05" }; POST: { operationId: "13765722c9eaf4988ed822cf3e23d05e" } };
  "/api/pagos-cuentas-cobrar": { GET: { operationId: "3e1d1cbaaba3967fad1e39e5d10bb82a" }; POST: { operationId: "16bd6ac9a8b84ad24f4bb9c43cf5f724" } };
  "/api/pagos-cuentas-cobrar/cuenta/{cuentaId}": { GET: { operationId: "pagosCuentaCobrarPorCuenta" } };
  "/api/pagos-cuentas-cobrar/{id}": { GET: { operationId: "8026c9ef50b5bd5b7c52660dad4dfa4e" }; PUT: { operationId: "3aa6069b33a5aebf1b39908686756214" }; DELETE: { operationId: "e0245960cfe7defc311563cdcdcb07a3" } };
  "/api/pagos-cuentas-pagar": { GET: { operationId: "2040d154d51c6bd6f55ce07b99eba152" }; POST: { operationId: "bdd1a0a8108d1671ee90f1ad3a7c1422" } };
  "/api/pagos-cuentas-pagar/cuenta/{cuentaId}": { GET: { operationId: "pagosCuentaPagarPorCuenta" } };
  "/api/pagos-cuentas-pagar/forma-pago/{formaPagoId}": { GET: { operationId: "pagosCuentaPagarPorFormaPago" } };
  "/api/pagos-cuentas-pagar/resumen/por-fecha": { GET: { operationId: "pagosCuentaPagarResumenPorFecha" } };
  "/api/pagos-cuentas-pagar/{id}": { GET: { operationId: "5cf294628c15c42ea969f2d10a851642" }; PUT: { operationId: "f1c1d3895206b49c3277e873fda5888f" }; DELETE: { operationId: "810e16a3875ee5161da81a8ca2120561" } };
  "/api/pagos-nomina": { GET: { operationId: "23c9c1786124e08c8d525707f2aca07a" }; POST: { operationId: "8c8c41bda7762221f5d78963118d690f" } };
  "/api/pagos-nomina/empleado/{empleadoId}": { GET: { operationId: "bc790ffad62817077e33708715299048" } };
  "/api/pagos-nomina/resumen-metodo-pago": { GET: { operationId: "08bd709c212ad2f2e284699fe13f1180" } };
  "/api/pagos-nomina/totales-por-periodo": { GET: { operationId: "1314add5384115db68fe2cfba66f9ab7" } };
  "/api/pagos-nomina/{id}": { GET: { operationId: "90ee3b754c5c69d77fcbc4d6c425df25" }; PUT: { operationId: "0fba3f8aae7788d5bba0a3128b48b53f" }; DELETE: { operationId: "dbd2ce743bd75186c1ad8497a83da4c7" } };
  "/api/pagos-nomina/{id}/marcar-pagado": { POST: { operationId: "c164402483ed94f53a517632d5863ea9" } };
  "/api/pagos/resumen-por-forma-pago": { GET: { operationId: "6ad8ccc9821933751a27894a632e40bd" } };
  "/api/pagos/{id}": { GET: { operationId: "35db17a6713f7f14c884e850bb34de36" }; PUT: { operationId: "adffb8b1367089abb3140555a378c624" }; DELETE: { operationId: "bb99b65924bad2d7effaaa9a125bb12d" } };
  "/api/periodos-nomina": { GET: { operationId: "7d41fb1941c7f142c744f8486ceb1769" }; POST: { operationId: "8f6e1dee9058307c017b64a7b9a09d6a" } };
  "/api/periodos-nomina/activos": { GET: { operationId: "c3fd2bf7b7d3b0767627197ce4fa9363" } };
  "/api/periodos-nomina/{id}": { GET: { operationId: "bbdc3460231af2426726a40eba839784" }; PUT: { operationId: "90f47031dee393e22aef7471917eed73" }; DELETE: { operationId: "3390271b9504f79768b8a65042545e30" } };
  "/api/periodos-nomina/{id}/cerrar": { POST: { operationId: "a4875449da5984f13197f13050ee5246" } };
  "/api/periodos-nomina/{id}/procesar": { POST: { operationId: "6683f1a833ac44608d0177eda16bca10" } };
  "/api/periodos-nomina/{id}/resumen": { GET: { operationId: "2988f807046c13d4269a52a71e6e1e98" } };
  "/api/permisos": { GET: { operationId: "a869e07035d68204df9a5bf92c58c36a" }; POST: { operationId: "61d9afd266e1cf5360cdc20aec1c19a9" } };
  "/api/permisos/modulos": { GET: { operationId: "b5190f5ab2f588749670eb5261ae592d" } };
  "/api/permisos/{id}": { GET: { operationId: "7492856c3d97b4ab50d723104ce5a69f" }; PUT: { operationId: "16c7d3b4eb0f505611f995ffb888567e" }; DELETE: { operationId: "8122177a72713ea3784ca4335beb6d6d" } };
  "/api/planilla-ccss": { GET: { operationId: "0b7fdb8fccb8c3175067136d4e52583c" }; POST: { operationId: "99d96e0a5b6460e4b27a12baa955f341" } };
  "/api/planilla-ccss/{id}": { GET: { operationId: "af3114f957080c3c769fb45d5259e3cf" }; PUT: { operationId: "a80d9a605a33deae9de6878ce0c25a54" }; DELETE: { operationId: "8df73583692ece7668ef7cba5c9fb577" } };
  "/api/presupuestos": { GET: { operationId: "7b7fa724e74bc2022a42a0605d567feb" }; POST: { operationId: "2be974a089a5517b4151ea7b9ca40c05" } };
  "/api/presupuestos/activos": { GET: { operationId: "26b696151a4f6aba20853da020f0cce6" } };
  "/api/presupuestos/{id}": { GET: { operationId: "1fa893835c7e430a352e25667805afaf" }; PUT: { operationId: "0b62e7979dedeb643954d7c5ada7bbbb" }; DELETE: { operationId: "99a9f28008f18fedac56de680e295303" } };
  "/api/presupuestos/{id}/activar": { POST: { operationId: "566b750cc1b2bd16dae7ab3437783487" } };
  "/api/presupuestos/{id}/finalizar": { POST: { operationId: "0e5a0cebf01857d49973f56ba76bc888" } };
  "/api/presupuestos/{id}/resumen": { GET: { operationId: "58e0eb59a62760eda00a2a3ada9d973a" } };
  "/api/presupuestos/{presupuestoId}/detalles": { GET: { operationId: "3cf5f994114310b70aa23fd3a3f790e5" } };
  "/api/productos": { GET: { operationId: "getProductos" }; POST: { operationId: "createProducto" } };
  "/api/productos/buscar/codigo": { GET: { operationId: "buscarProductoPorCodigo" } };
  "/api/productos/{id}": { GET: { operationId: "getProducto" }; PUT: { operationId: "updateProducto" }; DELETE: { operationId: "deleteProducto" } };
  "/api/productos/{producto}/stock": { GET: { operationId: "getProductoStock" } };
  "/api/proveedores": { GET: { operationId: "f8c0a4d984e33d6ad610397738c67d48" }; POST: { operationId: "1746766bc534c71b348231d6bb30b942" } };
  "/api/proveedores/buscar/identificacion": { GET: { operationId: "buscarProveedorPorIdentificacion" } };
  "/api/proveedores/{id}": { GET: { operationId: "f4d787d9cf1a07a23e70225d0ed965fa" }; PUT: { operationId: "ade9a9f0e87508bfe235571794ba7d92" }; DELETE: { operationId: "59e4a71dea3183f1f38b59d46f3d735b" } };
  "/api/proveedores/{proveedor}/compras-historico": { GET: { operationId: "proveedorComprasHistorico" } };
  "/api/proveedores/{proveedor}/enriquecer-hacienda": { POST: { operationId: "enriquecerProveedorDesdeHacienda" } };
  "/api/regimenes-tributarios": { GET: { operationId: "d8cb9048359c3e9d12da074535e37bc1" }; POST: { operationId: "a616e5b4e6f73267d7b7844d4d617bf1" } };
  "/api/regimenes-tributarios/{id}": { GET: { operationId: "e0f8bcb9cb19eaa5f3f16155d0ef2c4c" }; PUT: { operationId: "1de539af2999c3ac4ddc27dcea19b691" }; DELETE: { operationId: "41156c9cee940cb2d7ae60591a26368c" } };
  "/api/reportes/financiero": { GET: { operationId: "fdd16e403ef6b5569dcefe6318786ebb" } };
  "/api/reportes/invalidar-cache": { POST: { operationId: "2d54e5a3bcdbfeb5e5eace872ce255b2" } };
  "/api/reportes/programados": { GET: { operationId: "ce5d2335bbc28706f0f8615376ad9024" }; POST: { operationId: "d9de061087503bb72fa683d4cf5cb72d" } };
  "/api/reportes/programados/{id}": { GET: { operationId: "a3d1031fae9632d8571f9c162cc49d23" }; PUT: { operationId: "914224ba715acd7ae7aaa546b41474c1" }; DELETE: { operationId: "5eb4a31492680f0063bec66495832eea" } };
  "/api/reportes/tipos": { GET: { operationId: "12c2429287b055d354f8842fd57b90c1" } };
  "/api/reporting/tributario/d104": { GET: { operationId: "generarReporteD104" } };
  "/api/reporting/tributario/d151": { GET: { operationId: "generarReporteD151" } };
  "/api/reporting/tributario/resumen-anual": { GET: { operationId: "resumenAnualTributario" } };
  "/api/reservas": { GET: { operationId: "33837c54886b82810fc08131d9ff1604" }; POST: { operationId: "4f8ab943a7a9069139860d27c20945bc" } };
  "/api/reservas/{id}": { GET: { operationId: "b240b0e7d9aec799a7d1676e5dac16c4" }; PUT: { operationId: "81fb5c8ace44031a940de59dfcbda360" }; DELETE: { operationId: "4038512ef6ba8497c23c5a7900ae09b6" } };
  "/api/retencion-impuesto": { GET: { operationId: "226cf4dde3ef46c87691f063e24293e2" }; POST: { operationId: "421b74afbb02e679cf689219cc4d3598" } };
  "/api/retencion-impuesto/{id}": { GET: { operationId: "1fd354f8a99bd2dbb3e4f003ef4c30d7" }; PUT: { operationId: "bc10842c07b8f90bb2555301f6b65538" }; DELETE: { operationId: "f192317954e6d25f03a91882aabafdf4" } };
  "/api/rol-permiso": { GET: { operationId: "db579b6f2064258859edf7408c08095d" }; POST: { operationId: "5603377bf037e5854c20289d8f8f9637" } };
  "/api/rol-permiso/asignar-permisos": { POST: { operationId: "5a7933b04aa53b555c556537a97ebd39" } };
  "/api/rol-permiso/permisos-por-rol/{rolId}": { GET: { operationId: "41b87a5c34a33f3a80152d078fd549ee" } };
  "/api/rol-permiso/remover-permisos": { POST: { operationId: "3411c968b3640b69a22eb64d5c69123e" } };
  "/api/rol-permiso/roles-por-permiso/{permisoId}": { GET: { operationId: "ae10d4c2599541b760db80600b3d011c" } };
  "/api/rol-permiso/sincronizar-permisos": { POST: { operationId: "c65cd1a4fe45b918bb5675056c8f1bcd" } };
  "/api/rol-permiso/{id}": { GET: { operationId: "d94f47b3a79f18ed5d2a40874c7571c2" }; PUT: { operationId: "b9f3e06df428fd42188651ad2d38fc76" }; DELETE: { operationId: "94707c0102beb31f5fe4cbe57ecca45b" } };
  "/api/rol-usuario": { GET: { operationId: "ac31854a76af432e86dcfa48e3fa5ffb" }; POST: { operationId: "238010744c1f04b3a15a2bb77353471e" } };
  "/api/rol-usuario/{id}": { DELETE: { operationId: "4d357b778ed124030750700ef5d560c1" } };
  "/api/roles": { GET: { operationId: "2c3504b35e674a0c35862ee9de858f78" }; POST: { operationId: "cb0fa9068f3280a6f33b279fc8ae5c76" } };
  "/api/roles/{id}": { GET: { operationId: "d1a87d006f18227fbffab1dcb18b5e04" }; PUT: { operationId: "447d773b6e06048b161e05a300789bd4" }; DELETE: { operationId: "facbcae4f9743043a689f1de0ea6d537" } };
  "/api/roles/{id}/permisos": { POST: { operationId: "75d7f34e76bbf958dadb27eb42e97fbe" } };
  "/api/rutas": { GET: { operationId: "83013e89e17e438a4742bbc3a2faf0f1" }; POST: { operationId: "834220f862fc3f65dbcb5699ae741b21" } };
  "/api/rutas/activas": { GET: { operationId: "9a7d6fdd3d8f1acd02f18df4414cafa2" } };
  "/api/rutas/{id}": { GET: { operationId: "ca08ebad62041a7724982d195802bd4f" }; PUT: { operationId: "2422149d8cc7f7e9572b405521504ee9" }; DELETE: { operationId: "67ffa323ac993667b1f74b07a4515d5a" } };
  "/api/rutas/{id}/auditar-tarifa-aresep": { GET: { operationId: "380eada82cd5833e900b8759150b729e" } };
  "/api/rutas/{id}/calcular-tarifa": { POST: { operationId: "f56698d261a53124eee2f2143b86936b" } };
  "/api/rutas/{id}/estadisticas": { GET: { operationId: "58a916ff81f613919704726c0f8e6382" } };
  "/api/rutas/{id}/estimar-combustible": { GET: { operationId: "dd34658261cf1efa49ab7c584ba1ba53" } };
  "/api/salidas-inventario": { GET: { operationId: "dcf85693ee37c54a1af3dc0fc02bd9df" }; POST: { operationId: "08caeb43152c683b675d1cc35c354e16" } };
  "/api/salidas-inventario/almacen/{almacenId}": { GET: { operationId: "salidasInventarioPorAlmacen" } };
  "/api/salidas-inventario/cliente/{clienteId}": { GET: { operationId: "salidasInventarioPorCliente" } };
  "/api/salidas-inventario/pendientes/list": { GET: { operationId: "salidasInventarioPendientes" } };
  "/api/salidas-inventario/resumen/por-tipo": { GET: { operationId: "salidasInventarioResumenPorTipo" } };
  "/api/salidas-inventario/{id}": { GET: { operationId: "4161c71755d985138f7c92f3ee748c28" }; PUT: { operationId: "d4ac6bf68e8694e46516358c7636ee17" }; DELETE: { operationId: "268d714ea46e3e873487ef85277da922" } };
  "/api/salidas-inventario/{id}/cancelar": { POST: { operationId: "cancelarSalidaInventario" } };
  "/api/salidas-inventario/{id}/procesar": { POST: { operationId: "1bab811f876c931cfa9ec4de2d4400ca" } };
  "/api/salidas-inventario/{salidaId}/detalles": { GET: { operationId: "1f5423b52c38c59a640bebdf9aca2de6" } };
  "/api/sucursales": { GET: { operationId: "a201ddde2bc11ea5d3a36d8c5b399074" }; POST: { operationId: "ba55df2d172c227845f0c4a3830328e1" } };
  "/api/sucursales/{id}": { GET: { operationId: "e565921e543f7a40c8de275bfccc803f" }; PUT: { operationId: "3b60ed1087b05432da52eae1c0c06198" }; DELETE: { operationId: "b113ba73735a9ee01ac00b94400590fb" } };
  "/api/tasas-impuesto": { GET: { operationId: "8ed27b19a0689b2773e276c6e3056629" }; POST: { operationId: "73f22681429daf895eafca20f00756c7" } };
  "/api/tasas-impuesto/historico/{tipoImpuestoId}": { GET: { operationId: "f33f80b5ccd5e992e3269070122a429d" } };
  "/api/tasas-impuesto/vigente": { GET: { operationId: "20709d73cf307e64164d0a6df4be15bd" } };
  "/api/tasas-impuesto/vigentes-actuales": { GET: { operationId: "b781fcee9dd7651ec81143e32dc6d201" } };
  "/api/tasas-impuesto/{id}": { GET: { operationId: "5fdaaa4992bc91533d659209a038ebd8" }; PUT: { operationId: "58b808db638be02259213165a0fca62a" }; DELETE: { operationId: "b66f89dc252116051bfc4677a32bfe7e" } };
  "/api/tipo-cliente": { GET: { operationId: "f119177fc3ec6c0bbdc03024d2cf5b53" }; POST: { operationId: "eb47f2a60e192142a289ba8495c0b626" } };
  "/api/tipo-cliente/{id}": { GET: { operationId: "02a8d097423bc4be14fe98c262bf74ae" }; PUT: { operationId: "315053fd6cf3d84041d9ffd89914376e" }; DELETE: { operationId: "b307759bb0f647991677a4a4ed4eb49a" } };
  "/api/tipo-comprobante-fe": { GET: { operationId: "1e47a18d2f3edd614de6c801bf14be02" }; POST: { operationId: "4b33a8738ca464fb0f72873d7706facd" } };
  "/api/tipo-comprobante-fe/{id}": { GET: { operationId: "602a49c26bd8dffa7f910bf96beb8366" }; PUT: { operationId: "3b4deba4e6c217bbae14785ffb250e6d" }; DELETE: { operationId: "22ad8c789f79089c484d076be8b8c00e" } };
  "/api/tipos-cambio-historial": { GET: { operationId: "b5f130bc835f7e877e57d9f3452efaa6" }; POST: { operationId: "435d0c65be3dae582c1e01caa94bcf13" } };
  "/api/tipos-cambio-historial/por-fecha": { GET: { operationId: "6673faf475979ee0f37c3f51310e35ec" } };
  "/api/tipos-cambio-historial/{id}": { GET: { operationId: "7b31a684c23768695b01541bafcce9a7" }; PUT: { operationId: "3cd60544feb9a5d2df88d9b17a82ad46" }; DELETE: { operationId: "04ec52df4578ad64bd65f8f8bc4e08b6" } };
  "/api/tipos-cambio/convertir": { POST: { operationId: "convertirMonedaTipoCambio" } };
  "/api/tipos-cambio/moneda": { GET: { operationId: "tipoCambioPorMoneda" } };
  "/api/tipos-cambio/tendencia": { GET: { operationId: "tipoCambioTendencia" } };
  "/api/tipos-cambio/vigente": { GET: { operationId: "tipoCambioVigente" } };
  "/api/tipos-cuenta": { GET: { operationId: "07feb2471c37213d8e4d9ee3cc216e29" }; POST: { operationId: "ad16403fb37ad6cab88a438e9c02909a" } };
  "/api/tipos-cuenta/activos": { GET: { operationId: "40792b261cd2289f3000d87e769a9567" } };
  "/api/tipos-cuenta/por-naturaleza": { GET: { operationId: "26a94de200b9658e919f0d24e1e0b167" } };
  "/api/tipos-cuenta/{id}": { GET: { operationId: "6ca4a44b30f11c26271f60a78c2336b1" }; PUT: { operationId: "f18cca33c575743d34d755dc833e5083" }; DELETE: { operationId: "21ee4651d3dc850b97e83154da73dff0" } };
  "/api/tipos-impuesto": { GET: { operationId: "7dad650ea0126af07a4570769fef1e14" }; POST: { operationId: "42b81456ff56e8990b0ee8c9c9e51953" } };
  "/api/tipos-impuesto/activos": { GET: { operationId: "ed875ac917d2ad28fe6ada4d0509c408" } };
  "/api/tipos-impuesto/{id}": { GET: { operationId: "50d449dd07f3ef2cf04357d0122f2175" }; PUT: { operationId: "79a169111585ae660651eb8a8afb6058" }; DELETE: { operationId: "23d5718c4b676a892084f47f5064feed" } };
  "/api/tiquetes-detalle": { GET: { operationId: "7c973b03531dc777574a66f2e2658281" }; POST: { operationId: "9eac33485e7245191ac5c5ee24dc16fa" } };
  "/api/tiquetes-detalle/horario-ruta/{horarioRutaId}": { GET: { operationId: "8616ecf81ad2b3ef33dac6d2856ab01d" } };
  "/api/tiquetes-detalle/horario-ruta/{horarioRutaId}/mapa-asientos": { GET: { operationId: "c6a02f7660ea1b90e42f5d6173b7424a" } };
  "/api/tiquetes-detalle/{id}": { GET: { operationId: "1c8323241204f0385a51def43b4fff15" }; PUT: { operationId: "f28aa9b6b663a15cbe759c06ac042289" } };
  "/api/tiquetes-detalle/{id}/cancelar": { POST: { operationId: "03494e4ac738b9600a4de60548a48743" } };
  "/api/tiquetes-detalle/{id}/marcar-usado": { POST: { operationId: "a106a5aaabc0cbb5c13c964fbafc28fd" } };
  "/api/unidades-medida": { GET: { operationId: "e20f8316093e9461c8753d49d2645106" }; POST: { operationId: "8527622cf153c406ff0c90e05531a3fe" } };
  "/api/unidades-medida/{id}": { GET: { operationId: "01b8423771fb8bdcbba0eba73ff83fe6" }; PUT: { operationId: "9e9df8d36952816193ae443bb185a392" }; DELETE: { operationId: "f073075536c9a3e57d52692bcfa9dbfa" } };
  "/api/url-shortener": { GET: { operationId: "857bb524411f0e7d83186b79af17d4d2" }; POST: { operationId: "cef76da136746997e95615bb37259aea" } };
  "/api/url-shortener/{id}": { GET: { operationId: "056232d2a803fc2e509448a2e81c9812" }; DELETE: { operationId: "3d8e3f59ab92db534a2578eecce5f205" } };
  "/api/user": { GET: { operationId: "getCurrentUser" } };
  "/api/user/permissions": { GET: { operationId: "getCurrentUserPermissions" } };
  "/api/usuarios": { GET: { operationId: "373c9447add1a86cd3e9bfb093661096" }; POST: { operationId: "ac49f7740fabffec3699528523854958" } };
  "/api/usuarios/{id}": { GET: { operationId: "e4e2334d6123e4b0a07495a13573a521" }; PUT: { operationId: "00be41590d60944dab4a27f179022793" }; DELETE: { operationId: "73c4e9e44cb3eae39f85970203915503" } };
  "/api/usuarios/{id}/cambiar-password": { POST: { operationId: "b751f9ab072e96a8b8aefe1932f62cc4" } };
  "/api/usuarios/{id}/roles": { POST: { operationId: "beab58b29a45bf05117aa199295dc10d" } };
  "/api/usuarios/{usuario}/toggle-activo": { POST: { operationId: "toggleUsuarioActivo" } };
  "/api/v1/hacienda": { GET: { operationId: "indexHacienda" } };
  "/api/v1/hacienda/estadisticas/resumen": { GET: { operationId: "estadisticasHacienda" } };
  "/api/v1/hacienda/generar": { POST: { operationId: "generarComprobanteHacienda" } };
  "/api/v1/hacienda/{id}": { GET: { operationId: "showHacienda" } };
  "/api/v1/hacienda/{id}/enviar": { POST: { operationId: "enviarComprobanteHacienda" } };
  "/api/v1/hacienda/{id}/estado": { GET: { operationId: "getEstadoHacienda" } };
  "/api/v1/hacienda/{id}/firmar": { POST: { operationId: "firmarComprobanteHacienda" } };
  "/api/v1/hacienda/{id}/generar-xml": { POST: { operationId: "generarXmlHacienda" } };
  "/api/v1/transport/tickets/change-trip": { POST: { operationId: "60f3d0a54ec8e9fa9dbd70cd8305f4dc" } };
  "/api/v1/transport/tickets/verify-failed-booking": { POST: { operationId: "fb0af236a39a52bb0f24f7993b14be45" } };
  "/api/v1/transport/trips/{trip}/hold-seat": { POST: { operationId: "4cc6440a2d86e4a14236716cd422a042" } };
  "/api/v1/transport/trips/{trip}/release-seat": { POST: { operationId: "932f9b2b5953fec6f6a8ed2213297047" } };
  "/api/v1/transport/trips/{trip}/seatmap": { GET: { operationId: "1339d10aa72dc860aaf7fa924db92ea4" } };
  "/api/v5/api-keys/verify": { GET: { operationId: "verifyApiKey" } };
  "/api/v5/billing/payment-methods": { POST: { operationId: "saveTenantPaymentMethod" } };
  "/api/v5/billing/subscription/upgrade": { POST: { operationId: "upgradeTenantSubscription" } };
  "/api/v5/tenant/api-keys": { GET: { operationId: "listTenantApiKeys" }; POST: { operationId: "storeTenantApiKey" } };
  "/api/v5/tenant/api-keys/{id}/revoke": { POST: { operationId: "revokeTenantApiKey" } };
  "/api/v5/tenant/branding": { GET: { operationId: "portalGetTenantBranding" }; POST: { operationId: "portalUpdateTenantBranding" } };
  "/api/v5/tenant/domains": { GET: { operationId: "portalListTenantDomains" }; POST: { operationId: "portalStoreTenantDomain" } };
  "/api/v5/tenant/domains/{domain}/verify": { POST: { operationId: "portalVerifyTenantDomain" } };
  "/api/v5/tenant/domains/{id}": { DELETE: { operationId: "portalDeleteTenantDomain" } };
  "/api/v5/tenant/invoices": { GET: { operationId: "portalListTenantInvoices" } };
  "/api/v5/tenant/security-logs": { GET: { operationId: "portalListSecurityLogs" } };
  "/api/v5/tenant/security/mfa-confirm": { POST: { operationId: "mfaConfirm" } };
  "/api/v5/tenant/security/mfa-disable": { POST: { operationId: "mfaDisable" } };
  "/api/v5/tenant/security/mfa-setup": { POST: { operationId: "mfaSetup" } };
  "/api/v5/tenant/sessions": { GET: { operationId: "portalListTenantSessions" } };
  "/api/v5/tenant/sessions/{id}/revoke": { POST: { operationId: "portalRevokeTenantSession" } };
  "/api/v5/tenant/webhooks": { GET: { operationId: "portalListTenantWebhooks" }; POST: { operationId: "portalCreateTenantWebhook" } };
  "/api/v5/tenant/webhooks/{id}": { PUT: { operationId: "portalUpdateTenantWebhook" }; DELETE: { operationId: "portalDeleteTenantWebhook" } };
  "/api/v5/tenant/webhooks/{id}/test": { POST: { operationId: "portalTestTenantWebhook" } };
  "/api/v5/user/profile": { GET: { operationId: "getTenantProfile" } };
  "/api/ventas": { GET: { operationId: "03434eeccfa8b0fa5fba075e38211d82" }; POST: { operationId: "da4308a086d8e9072b3661a5db17f72d" } };
  "/api/ventas/reporte/total-periodo": { GET: { operationId: "7378a4c874485f0fded568f42c09e43c" } };
  "/api/ventas/reportes/pdf": { POST: { operationId: "generateVentasPdfReport" } };
  "/api/ventas/{id}": { GET: { operationId: "252fe3ed3181fc51f3b2ce1669d14f0a" }; PUT: { operationId: "d09e41b242c349ca260fa901a239cfb5" }; DELETE: { operationId: "6339431e1793af658b1a0080e59502e9" } };
  "/api/webhooks": { GET: { operationId: "5ab6d9beb08c23bff63c3cd2edf54dc2" }; POST: { operationId: "424e094ce4eabc47c1da9889224beef5" } };
  "/api/webhooks/eventos-disponibles": { GET: { operationId: "72873d0d2951f7539ecb36e72d0efa61" } };
  "/api/webhooks/{id}": { GET: { operationId: "5310d971f4a1b5bf39a5aa7cef20e559" }; PUT: { operationId: "d188c4b1e954ef0e777ebf14ba40a6b9" }; DELETE: { operationId: "9051dc32d5c08daa306137affc60f7ec" } };
  "/api/webhooks/{id}/logs": { GET: { operationId: "b62e4479c56ea6caa8052074a3906638" } };
  "/api/webhooks/{id}/regenerar-secret": { POST: { operationId: "647f8dfb9f5d030d7ebf02a80257b9da" } };
  "/api/webhooks/{id}/test": { POST: { operationId: "9aac63ba8439d9b25157c780d70b7482" } };
  "/api/zona-geografica": { GET: { operationId: "2da2b885884aaf680a0a477d2b4da7b9" }; POST: { operationId: "9a41c1d8697fbfaadc35c4459cff769f" } };
  "/api/zona-geografica/{id}": { GET: { operationId: "c498f648cb8c67a7e73eb97f5c451ab8" }; PUT: { operationId: "b002fb29dd6fa605de3eea2db98df055" }; DELETE: { operationId: "1969805f3b599b7c51dd75ef80da4fad" } };
}

export type SenselabApiPath = keyof SenselabApiPaths;
