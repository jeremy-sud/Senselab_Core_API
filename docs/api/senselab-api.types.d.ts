/**
 * ============================================================================
 * AUTO-GENERATED FILE — DO NOT EDIT MANUALLY
 * Source: storage/api-docs/api-docs.json (Senselab Core API — Enterprise ERP System (Costa Rica & Global) v6.7.0)
 * Schemas: 115 | Paths: 496
 * Regenerate with: php artisan l5-swagger:generate && pnpm run contracts:generate
 * ============================================================================
 */

export type SenselabApiVersion = "6.7.0";

export interface SenselabApiResponse<T = unknown> {
  success: boolean;
  code?: number;
  message?: string;
  data?: T;
  errors?: Record<string, string[]>;
  meta?: Record<string, unknown>;
  trace_id?: string;
}

export interface SenselabPaginationLinks {
  first: string | null;
  last: string | null;
  prev: string | null;
  next: string | null;
}

export interface SenselabPaginationMeta {
  current_page: number;
  from: number | null;
  last_page: number;
  per_page: number;
  to: number | null;
  total: number;
  path?: string;
}

export interface SenselabPaginatedResponse<T = unknown> {
  data: T[];
  links?: SenselabPaginationLinks;
  meta?: SenselabPaginationMeta;
  success?: boolean;
  message?: string;
}

export interface SenselabCursorPaginationMeta {
  pagination_mode: 'cursor';
  per_page: number;
  next_cursor: string | null;
  prev_cursor: string | null;
  has_more: boolean;
}

export interface SenselabCursorPaginatedResponse<T = unknown> {
  success: boolean;
  data: T[];
  meta: SenselabCursorPaginationMeta;
  links: {
    next: string | null;
    prev: string | null;
  };
}

// ============================================================================
// OPENAPI COMPONENT SCHEMAS
// ============================================================================

export interface AiBatchJob {
  id?: number;
  job_uuid: string;
  empresa_id?: number;
  usuario_id?: number | null;
  type: "ocr_batch" | "cabys_batch";
  status: "queued" | "processing" | "completed" | "failed";
  total_items?: number;
  processed_items?: number;
  failed_items?: number;
  results?: Record<string, unknown> | null;
  error_message?: string | null;
  webhook_url?: string | null;
  started_at?: string | null;
  completed_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface AiUsageLog {
  id?: number;
  empresa_id?: number;
  usuario_id?: number | null;
  provider: string;
  module: string;
  model: string;
  prompt_tokens?: number;
  completion_tokens?: number;
  total_tokens?: number;
  latency_ms?: number;
  estimated_cost_usd?: string;
  cache_hit?: boolean;
  status?: string;
  error_code?: string | null;
  metadata?: Record<string, unknown> | null;
  created_at?: string | null;
}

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

export interface ApiIdempotencyKey {
  id?: number;
  empresa_id: number;
  idempotency_key: string;
  method: string;
  route_hash: string;
  request_hash: string;
  status_code: number;
  response_headers?: Array<unknown> | null;
  response_body: string;
  expires_at: string;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface ApiKey {
  id?: number;
  empresa_id: number;
  name: string;
  prefix: string;
  environment?: string;
  activo?: boolean;
  last_used_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
  scopes?: Array<unknown> | null;
  expires_at?: string | null;
  allowed_ips?: Array<unknown> | null;
  rotated_from_id?: number | null;
  grace_until?: string | null;
  created_by_usuario_id?: number | null;
}

export interface Archivo {
  id?: number;
  empresa_id: number;
  usuario_id?: number | null;
  entidad_tipo: string;
  entidad_id: number;
  nombre_original: string;
  nombre_almacenado: string;
  ruta: string;
  tipo_mime: string;
  extension: string;
  tamano_bytes: number;
  categoria?: string | null;
  hash_sha256?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface AsientoBloqueoTemporal {
  id?: number;
  empresa_id: number;
  horario_ruta_id: number;
  asiento_numero: string;
  bus_asiento_id?: number | null;
  parada_origen_id?: number | null;
  parada_destino_id?: number | null;
  token_bloqueo: string;
  session_id?: string | null;
  usuario_id?: number | null;
  cliente_id?: number | null;
  ip_address?: string | null;
  estado?: string;
  bloqueado_en?: string;
  expira_en: string;
  creado_en?: string;
  actualizado_en?: string;
  pasarela_referencia?: string | null;
  metodo_pago?: string | null;
  monto_pago?: number | null;
  datos_transaccion?: Array<unknown> | null;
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

export interface AuditLog {
  id?: number;
  user_id?: number | null;
  user_email?: string | null;
  user_name?: string | null;
  auditable_type: string;
  auditable_id: number;
  action: string;
  old_values?: Array<unknown> | null;
  new_values?: Array<unknown> | null;
  ip_address?: string | null;
  user_agent?: string | null;
  request_method?: string | null;
  request_path?: string | null;
  involves_sensitive_data?: boolean;
  sensitive_fields_mask?: Array<unknown> | null;
  retention_expires_at?: string | null;
  is_archived?: boolean;
  archived_at?: string | null;
  change_reason?: string | null;
  metadata?: Array<unknown> | null;
  created_at?: string | null;
  updated_at?: string | null;
  empresa_id?: number | null;
  tenant_seq?: number | null;
  previous_hash?: string | null;
  entry_hash?: string | null;
  hash_algorithm?: string;
}

export interface AuditoriaActividad {
  id?: number;
  usuario_id?: number | null;
  empresa_id: number;
  accion: string;
  tabla: string;
  registro_id?: number | null;
  datos_anteriores?: Array<unknown> | null;
  datos_nuevos?: Array<unknown> | null;
  ip_address?: string | null;
  user_agent?: string | null;
  creado_en?: string;
}

export interface BusAsiento {
  id?: number;
  empresa_id: number;
  plantilla_id?: number | null;
  bus_id?: number | null;
  piso?: number;
  fila: number;
  columna: number;
  tipo_elemento?: string;
  numero_asiento?: string | null;
  clase?: string;
  ubicacion?: string | null;
  es_asiento?: boolean;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface BusPlantillaAsiento {
  id?: number;
  empresa_id: number;
  nombre: string;
  descripcion?: string | null;
  pisos?: number;
  total_asientos?: number;
  filas_piso_1?: number;
  columnas_piso_1?: number;
  filas_piso_2?: number | null;
  columnas_piso_2?: number | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface BusUnidad {
  id?: number;
  empresa_id: number;
  placa: string;
  modelo_id?: number | null;
  capacidad_asientos: number;
  identificador_interno?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
  cantidad_pisos?: number;
  plantilla_id?: number | null;
  layout_matriz_cache?: Array<unknown> | null;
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

export interface Caja {
  id?: number;
  sucursal_id?: number | null;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
  usuario_id?: number | null;
  empresa_id?: number | null;
}

export interface CajaChica {
  id?: number;
  empresa_id: number;
  nombre: string;
  monto_inicial: number;
  saldo_actual: number;
  responsable_id?: number | null;
  fecha_apertura: string;
  fecha_cierre?: string | null;
  estado?: string;
  observaciones?: string | null;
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

export interface CodigoActividadEconomica {
  id?: number;
  codigo: string;
  descripcion: string;
  categoria_principal?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface ComprobanteElectronicoFe {
  id?: number;
  empresa_id: number;
  tipo_documento: string;
  clave: string;
  consecutivo: string;
  fecha_emision: string;
  receptor_tipo_identificacion?: string | null;
  receptor_numero_identificacion?: string | null;
  receptor_nombre?: string | null;
  receptor_email?: string | null;
  moneda?: string;
  tipo_cambio?: number;
  total_servicios_gravados?: number;
  total_servicios_exentos?: number;
  total_servicios_exonerados?: number;
  total_mercancias_gravadas?: number;
  total_mercancias_exentas?: number;
  total_mercancias_exoneradas?: number;
  total_gravado?: number;
  total_exento?: number;
  total_exonerado?: number;
  total_venta?: number;
  total_descuentos?: number;
  total_venta_neta?: number;
  total_impuesto?: number;
  total_iva_devuelto?: number;
  total_otros_cargos?: number;
  total_comprobante?: number;
  condicion_venta?: string;
  medio_pago?: string;
  plazo_credito?: number | null;
  xml_original?: string | null;
  xml_firmado?: string | null;
  estado?: string;
  situacion?: string;
  respuesta_hacienda_xml?: string | null;
  mensaje_hacienda?: string | null;
  codigo_respuesta_hacienda?: string | null;
  fecha_envio?: string | null;
  fecha_recibido?: string | null;
  fecha_procesado?: string | null;
  fecha_respuesta?: string | null;
  intentos_envio?: number;
  ultimo_intento?: string | null;
  ultimo_error?: string | null;
  metadata?: Array<unknown> | null;
  created_at?: string | null;
  updated_at?: string | null;
  deleted_at?: string | null;
  tipo_transaccion?: string | null;
  receptor_provincia?: string | null;
  receptor_canton?: string | null;
  receptor_distrito?: string | null;
  receptor_barrio?: string | null;
  receptor_otras_senas?: string | null;
  receptor_otras_senas_extranjero?: string | null;
  receptor_nombre_comercial?: string | null;
  receptor_telefono_codigo_pais?: string | null;
  receptor_telefono_numero?: string | null;
  codigo_actividad_receptor?: string | null;
  condicion_venta_otros?: string | null;
  total_servicios_no_sujeto?: number;
  total_mercancias_no_sujeta?: number;
  total_no_sujeto?: number;
  total_imp_asum_emisor_fabrica?: number;
  emisor_otras_senas_extranjero?: string | null;
  observaciones?: string | null;
  venta_id?: number | null;
  consultas_estado_count?: number;
}

export interface ComprobanteRecibidoElectronico {
  id?: number;
  empresa_id: number;
  proveedor_id?: number | null;
  clave_numerica: string;
  consecutivo?: string | null;
  fecha_emision: string;
  tipo_documento: string;
  numero_cedula_emisor: string;
  nombre_emisor: string;
  monto_total: number;
  monto_impuesto?: number;
  moneda?: string;
  xml_original?: string | null;
  estado_validacion?: string;
  mensaje_hacienda?: string | null;
  detalle_mensaje?: string | null;
  contabilizado?: boolean;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  condicion_impuesto?: string;
  monto_impuesto_acreditable?: number | null;
  tipo_cambio?: number;
  confirmado_usuario?: number;
  fecha_confirmacion_usuario?: string | null;
  usuario_confirmacion_id?: number | null;
  entrada_inventario_id?: number | null;
  tipo_mensaje_receptor?: string | null;
  consecutivo_receptor?: string | null;
  codigo_actividad_receptor?: string | null;
  monto_total_gasto_aplicable?: number | null;
  xml_mensaje_receptor?: string | null;
  xml_mensaje_receptor_firmado?: string | null;
  xml_respuesta_hacienda?: string | null;
  estado_hacienda?: string | null;
  fecha_respuesta_hacienda?: string | null;
  fecha_limite_aceptacion?: string | null;
}

export interface ConciliacionBancaria {
  id?: number;
  empresa_id: number;
  cuenta_bancaria_id: number;
  usuario_id?: number | null;
  banco?: string;
  periodo_inicio: string;
  periodo_fin: string;
  saldo_banco?: number;
  saldo_libros?: number;
  diferencia?: number;
  total_extracto?: number;
  total_conciliados?: number;
  total_pendientes?: number;
  estado?: string;
  resumen_matching?: Array<unknown> | null;
  created_at?: string | null;
  updated_at?: string | null;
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

export interface ConfiguracionApi {
  id?: number;
  empresa_id: number;
  clave: string;
  valor: string;
  tipo?: string;
  categoria: string;
  descripcion?: string | null;
  encriptado?: boolean;
  activo?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface ConsecutivoFe {
  id?: number;
  empresa_id: number;
  sucursal_id: number;
  tipo_comprobante: string;
  prefijo?: string | null;
  consecutivo_actual?: number;
  consecutivo_inicial?: number;
  consecutivo_final?: number | null;
  fecha_resolucion?: string | null;
  numero_resolucion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  estado?: string;
}

export interface CuentaBancaria {
  id?: number;
  empresa_id: number;
  banco: string;
  tipo_cuenta: string;
  moneda?: string;
  saldo_actual?: number;
  cuenta_contable_id?: number | null;
  sucursal_banco?: string | null;
  contacto_ejecutivo?: string | null;
  telefono_ejecutivo?: string | null;
  activa?: boolean;
  es_principal?: boolean;
  notas?: string | null;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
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

export interface DataRetentionPolicy {
  id?: number;
  name: string;
  description?: string | null;
  table_name: string;
  columns?: Array<unknown> | null;
  conditions?: Array<unknown> | null;
  retention_days?: number;
  retention_period?: string | null;
  action_on_expiry: string;
  archive_location?: string | null;
  anonymize_columns?: Array<unknown> | null;
  anonymize_strategy?: string | null;
  enabled?: boolean;
  auto_execute?: boolean;
  cron_expression?: string;
  last_execution_at?: string | null;
  rows_affected?: number | null;
  last_error?: string | null;
  metadata?: Array<unknown> | null;
  created_by?: number | null;
  created_at?: string | null;
  updated_at?: string | null;
  empresa_id?: number | null;
}

export interface DeclaracionTributaria {
  id?: number;
  empresa_id: number;
  tipo_declaracion: string;
  periodo_fiscal: string;
  fecha_inicio_periodo: string;
  fecha_fin_periodo: string;
  fecha_presentacion?: string | null;
  monto_base_imponible?: number;
  monto_impuesto?: number;
  monto_creditos?: number;
  monto_debitos?: number;
  monto_a_pagar?: number;
  monto_a_favor?: number;
  numero_confirmacion?: string | null;
  archivo_xml?: string | null;
  archivo_pdf?: string | null;
  estado?: string;
  notas?: string | null;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface DeduccionLegal {
  id?: number;
  codigo: string;
  nombre: string;
  descripcion?: string | null;
  tipo: string;
  porcentaje_base?: number | null;
  monto_fijo?: number | null;
  aplica_sobre?: string;
  es_obligatoria?: boolean;
  activa?: boolean;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface Departamento {
  id?: number;
  nombre: string;
  descripcion?: string | null;
  codigo?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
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

export interface DetalleOrdenCompra {
  id?: number;
  orden_compra_id: number;
  producto_id: number;
  numero_linea?: number;
  cantidad: number;
  precio_unitario: number;
  subtotal_linea: number;
  porcentaje_impuesto?: number;
  monto_impuesto?: number;
  total_linea: number;
  detalle_adicional?: string | null;
  activo?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface DetallePresupuesto {
  id?: number;
  presupuesto_id: number;
  cuenta_contable_id: number;
  monto_presupuestado: number;
  activo?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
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

export interface EntidadEtiqueta {
  id?: number;
  etiqueta_id: number;
  entidad_tipo: string;
  entidad_id: number;
  activo?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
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

export interface Etiqueta {
  id?: number;
  empresa_id: number;
  nombre: string;
  color_hex?: string;
  activo?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

export interface ExtractoBancarioLinea {
  id?: number;
  empresa_id: number;
  cuenta_bancaria_id: number;
  conciliacion_bancaria_id?: number | null;
  movimiento_bancario_id?: number | null;
  banco?: string;
  fecha_movimiento: string;
  tipo_movimiento: string;
  numero_referencia?: string | null;
  descripcion: string;
  monto: number;
  line_seq?: number;
  dedupe_hash: string;
  conciliado?: boolean;
  fecha_conciliacion?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeCertificadoDigital {
  id?: number;
  empresa_id: number;
  nombre: string;
  tipo?: string;
  numero_serie?: string | null;
  emisor?: string | null;
  sujeto?: string | null;
  ruta_archivo: string;
  fecha_emision?: string | null;
  fecha_vencimiento?: string | null;
  activo?: boolean;
  valido?: boolean;
  ambiente?: string;
  metadata?: Array<unknown> | null;
  created_at?: string | null;
  updated_at?: string | null;
  deleted_at?: string | null;
}

export interface FeCodigoComercial {
  id?: number;
  linea_detalle_id: number;
  orden?: number;
  tipo: string;
  codigo: string;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeDetalleSurtido {
  id?: number;
  linea_detalle_id: number;
  numero_linea_surtido: number;
  codigo_cabys_surtido: string;
  cantidad_surtido: number;
  unidad_medida_surtido?: string;
  detalle_surtido: string;
  precio_unitario_surtido: number;
  monto_total_surtido: number;
  monto_descuento_surtido?: number;
  subtotal_surtido: number;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeInformacionReferencia {
  id?: number;
  comprobante_id: number;
  tipo_doc: string;
  tipo_doc_otro?: string | null;
  numero?: string | null;
  fecha_emision: string;
  codigo?: string | null;
  codigo_referencia_otro?: string | null;
  razon?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeLineaDescuento {
  id?: number;
  linea_detalle_id: number;
  orden?: number;
  monto_descuento: number;
  codigo_descuento: string;
  codigo_descuento_otro?: string | null;
  naturaleza_descuento?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeLineaDetalle {
  id?: number;
  comprobante_id: number;
  numero_linea: number;
  codigo_tipo?: string;
  codigo: string;
  codigo_comercial?: string | null;
  detalle: string;
  cantidad: number;
  unidad_medida?: string;
  unidad_medida_comercial?: string | null;
  precio_unitario: number;
  monto_total: number;
  monto_descuento?: number;
  naturaleza_descuento?: string | null;
  subtotal: number;
  base_imponible?: number;
  impuesto_codigo?: string | null;
  impuesto_codigo_tarifa?: string | null;
  impuesto_tarifa?: number;
  impuesto_monto?: number;
  exoneracion_tipo_documento?: string | null;
  exoneracion_numero_documento?: string | null;
  exoneracion_nombre_institucion?: string | null;
  exoneracion_fecha_emision?: string | null;
  exoneracion_porcentaje?: number | null;
  exoneracion_monto?: number;
  monto_total_linea: number;
  metadata?: Array<unknown> | null;
  created_at?: string | null;
  updated_at?: string | null;
  impuesto_neto?: number | null;
  codigo_cabys?: string | null;
  codigo_descuento?: string | null;
  codigo_descuento_otro?: string | null;
  partida_arancelaria?: string | null;
  numero_vin_serie?: string | null;
  registro_medicamento?: string | null;
  forma_farmaceutica?: string | null;
  factor_calculo_iva?: number | null;
  iva_cobrado_fabrica?: string | null;
  impuesto_asumido_emisor_fabrica?: number;
  monto_exportacion?: number | null;
  exoneracion_tipo_documento_otro?: string | null;
  exoneracion_articulo?: string | null;
  exoneracion_inciso?: string | null;
  exoneracion_nombre_institucion_otros?: string | null;
  exoneracion_tarifa_exonerada?: number | null;
  tipo_transaccion?: string | null;
}

export interface FeLineaImpuesto {
  id?: number;
  linea_detalle_id: number;
  codigo: string;
  codigo_impuesto_otro?: string | null;
  codigo_tarifa_iva?: string | null;
  tarifa?: number | null;
  factor_calculo_iva?: number | null;
  monto?: number;
  monto_exportacion?: number | null;
  cantidad_unidad_medida?: number | null;
  porcentaje?: number | null;
  proporcion?: number | null;
  volumen_unidad_consumo?: number | null;
  impuesto_unidad?: number | null;
  exoneracion_tipo_documento?: string | null;
  exoneracion_tipo_documento_otro?: string | null;
  exoneracion_numero_documento?: string | null;
  exoneracion_articulo?: string | null;
  exoneracion_inciso?: string | null;
  exoneracion_nombre_institucion?: string | null;
  exoneracion_nombre_institucion_otros?: string | null;
  exoneracion_fecha_emision?: string | null;
  exoneracion_tarifa_exonerada?: number | null;
  exoneracion_monto?: number | null;
  created_at?: string | null;
  updated_at?: string | null;
  codigo_tarifa?: string | null;
  impuesto_asumido_emisor_fabrica?: number | null;
  dato_especifico_codigo?: string | null;
  dato_especifico_tipo_gravamen?: string | null;
  dato_especifico_unidad_medida?: string | null;
  dato_especifico_cantidad_base?: number | null;
  dato_especifico_monto_gravamen?: number | null;
  exoneracion_porcentaje?: number | null;
}

export interface FeMedioPago {
  id?: number;
  comprobante_id: number;
  tipo_medio_pago: string;
  medio_pago_otros?: string | null;
  total_medio_pago: number;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeOAuthToken {
  id?: number;
  ambiente: string;
  token_type?: string;
  expires_in: number;
  expires_at: string;
  scope?: string | null;
  activo?: boolean;
  uso_contador?: number;
  ultimo_uso?: string | null;
  metadata?: Array<unknown> | null;
  created_at?: string | null;
  updated_at?: string | null;
  empresa_id?: number | null;
}

export interface FeOtroCargo {
  id?: number;
  comprobante_id: number;
  tipo_documento_oc: string;
  tipo_documento_otros?: string | null;
  tercero_tipo_identificacion?: string | null;
  tercero_numero_identificacion?: string | null;
  nombre_tercero?: string | null;
  detalle: string;
  porcentaje_oc?: number | null;
  monto_cargo: number;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface FeSurtidoImpuesto {
  id?: number;
  detalle_surtido_id: number;
  codigo: string;
  codigo_tarifa_iva?: string | null;
  tarifa?: number | null;
  monto?: number;
  monto_exportacion?: number | null;
  created_at?: string | null;
  updated_at?: string | null;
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

export interface GdprDeletionRequest {
  user_id?: number | null;
  email?: string | null;
  request_type?: string | null;
  status: string;
  approved_at?: string | null;
  completed_at?: string | null;
  approved_by?: number | null;
  reason?: string | null;
  scope?: Array<unknown> | null;
  data_summary?: Array<unknown> | null;
  ip_address?: string | null;
  action_log?: Array<unknown> | null;
  rejection_reason?: string | null;
  gdpr_request_id?: string | null;
  verified_identity?: boolean;
  identity_verified_at?: string | null;
  verification_method?: string | null;
  delete_after?: string | null;
  retry_count?: number;
  last_error?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
  empresa_id?: number | null;
}

export interface HorarioRuta {
  id?: number;
  ruta_id: number;
  bus_id?: number | null;
  fecha_salida: string;
  hora_salida: string;
  fecha_llegada_estimada?: string | null;
  hora_llegada_estimada?: string | null;
  asientos_disponibles?: number | null;
  estado: string;
  activo?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
  empresa_id?: number | null;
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

export interface LogAccesoSistema {
  id?: number;
  usuario_id?: number | null;
  email?: string | null;
  tipo_evento: string;
  ip_address: string;
  user_agent?: string | null;
  metodo_autenticacion?: string | null;
  razon_fallo?: string | null;
  sesion_id?: string | null;
  duracion_sesion?: number | null;
  pais?: string | null;
  ciudad?: string | null;
  creado_en?: string;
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

export interface MensajeHacienda {
  id?: number;
  empresa_id: number;
  comprobante_id?: number | null;
  clave_numerica: string;
  tipo_mensaje: string;
  codigo_respuesta?: string | null;
  detalle_mensaje?: string | null;
  xml_respuesta?: string | null;
  fecha_emision: string;
  fecha_procesamiento?: string | null;
  estado?: string;
  intentos_envio?: number;
  ultimo_error?: string | null;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface ModeloBus {
  id?: number;
  nombre: string;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

export interface MovimientoBancario {
  id?: number;
  cuenta_bancaria_id: number;
  empresa_id: number;
  fecha_movimiento: string;
  fecha_valor?: string | null;
  tipo_movimiento: string;
  numero_referencia?: string | null;
  descripcion: string;
  monto: number;
  saldo_despues?: number | null;
  beneficiario?: string | null;
  conciliado?: boolean;
  fecha_conciliacion?: string | null;
  asiento_contable_id?: number | null;
  notas?: string | null;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

export interface MovimientoCajaChica {
  id?: number;
  caja_chica_id: number;
  fecha_movimiento: string;
  tipo_movimiento: string;
  monto: number;
  numero_comprobante?: string | null;
  concepto: string;
  cuenta_contable_id?: number | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface MovimientoPresupuesto {
  id?: number;
  empresa_id: number;
  sucursal_id?: number | null;
  detalle_presupuesto_id: number;
  monto: number;
  fecha: string;
  descripcion: string;
  tipo?: string;
  referencia_tipo?: string | null;
  referencia_id?: number | null;
  activo?: boolean;
  eliminado?: boolean;
  usuario_creacion_id?: number | null;
  usuario_modificacion_id?: number | null;
  usuario_eliminacion_id?: number | null;
  creado_en?: string;
  actualizado_en?: string;
  eliminado_en?: string | null;
}

export interface NominaEmpleado {
  id?: number;
  periodo_nomina_id: number;
  empleado_id: number;
  salario_bruto?: number;
  horas_extras?: number;
  monto_horas_extras?: number;
  bonificaciones?: number;
  total_devengado?: number;
  deducciones_ccss?: number;
  deducciones_impuesto_renta?: number;
  otras_deducciones?: number;
  total_deducciones?: number;
  salario_neto?: number;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  empresa_id?: number | null;
}

export interface Notificacion {
  id?: number;
  usuario_id: number;
  empresa_id: number;
  tipo: string;
  titulo: string;
  mensaje: string;
  datos?: Array<unknown> | null;
  leida?: boolean;
  leida_en?: string | null;
  url?: string | null;
  prioridad?: number;
  creado_en?: string;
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

export interface OutboxEvent {
  id?: number;
  uuid: string;
  empresa_id: number;
  aggregate_type: string;
  aggregate_id?: string | null;
  event_type: string;
  channel?: string;
  payload: Array<unknown>;
  status?: string;
  attempts?: number;
  max_attempts?: number;
  available_at?: string;
  dispatched_at?: string | null;
  failed_at?: string | null;
  last_error?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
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

export interface PagoCuentaCobrar {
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

export interface PagoCuentaPagar {
  id?: number;
  cuenta_por_pagar_id: number;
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

export interface PagoNomina {
  id?: number;
  empresa_id: number;
  empleado_id: number;
  periodo_nomina_id?: number | null;
  fecha_pago: string;
  monto_bruto: number;
  total_deducciones: number;
  monto_neto_pagado: number;
  metodo_pago_id?: number | null;
  referencia_pago?: string | null;
  estado?: string;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

export interface ParametroPlanilla {
  id?: number;
  vigente_desde: string;
  vigente_hasta?: string | null;
  tipo: string;
  clave: string;
  nombre: string;
  porcentaje?: number | null;
  monto_desde?: number | null;
  monto_hasta?: number | null;
  monto_fijo?: number | null;
  orden?: number;
  descripcion?: string | null;
  activo?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface PeriodoNomina {
  id?: number;
  empresa_id: number;
  nombre_periodo: string;
  fecha_inicio: string;
  fecha_fin: string;
  fecha_pago?: string | null;
  estado?: string;
  total_salarios?: number;
  total_deducciones?: number;
  total_neto?: number;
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

export interface PlanillaCcss {
  id?: number;
  empresa_id: number;
  periodo_nomina_id?: number | null;
  periodo: string;
  fecha_generacion: string;
  fecha_presentacion?: string | null;
  numero_planilla?: string | null;
  total_empleados: number;
  total_salarios: number;
  total_cuota_obrera: number;
  total_cuota_patronal: number;
  total_a_pagar: number;
  archivo_xml?: string | null;
  archivo_pdf?: string | null;
  estado?: string;
  fecha_pago?: string | null;
  notas?: string | null;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

export interface Presupuesto {
  id?: number;
  empresa_id: number;
  nombre: string;
  periodo_inicio: string;
  periodo_fin: string;
  estado: string;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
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

export interface RegimenTributario {
  id?: number;
  codigo: string;
  nombre: string;
  descripcion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface ReporteProgramado {
  id?: number;
  empresa_id: number;
  usuario_id: number;
  nombre: string;
  tipo_reporte: string;
  frecuencia: string;
  formato?: string;
  filtros?: Array<unknown> | null;
  destinatarios: Array<unknown>;
  dia_semana?: string | null;
  dia_mes?: number | null;
  hora_envio?: string;
  ultima_ejecucion?: string | null;
  proxima_ejecucion?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

export interface Reserva {
  id?: number;
  empresa_id: number;
  cliente_id: number;
  usuario_id?: number | null;
  servicio: string;
  fecha_inicio: string;
  fecha_fin: string;
  estado?: string;
  monto_total?: number;
  notas?: string | null;
  creado_en?: string | null;
  actualizado_en?: string | null;
  eliminado_en?: string | null;
}

export interface RetencionImpuesto {
  id?: number;
  empresa_id: number;
  proveedor_id?: number | null;
  compra_id?: number | null;
  venta_id?: number | null;
  tipo_retencion: string;
  porcentaje_retencion: number;
  monto_base: number;
  monto_retenido: number;
  numero_comprobante?: string | null;
  fecha_retencion: string;
  periodo_declaracion: string;
  declarado?: boolean;
  notas?: string | null;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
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

export interface RolPermiso {
  id?: number;
  rol_id: number;
  permiso_id: number;
  activo?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface RolUsuario {
  id?: number;
  usuario_id: number;
  rol_id: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface Ruta {
  id?: number;
  empresa_id: number;
  nombre: string;
  origen: string;
  destino: string;
  distancia_km?: number | null;
  duracion_estimada?: number | null;
  tarifa_base: number;
  observaciones?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface RutaParada {
  id?: number;
  empresa_id: number;
  ruta_id: number;
  nombre: string;
  codigo?: string | null;
  orden: number;
  ciudad?: string | null;
  direccion?: string | null;
  latitud?: number | null;
  longitud?: number | null;
  distancia_km_origen?: number;
  minutos_estimados_origen?: number;
  es_terminal?: boolean;
  permite_abordaje?: boolean;
  permite_bajada?: boolean;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface RutaTarifaTramo {
  id?: number;
  empresa_id: number;
  ruta_id: number;
  parada_origen_id: number;
  parada_destino_id: number;
  precio_general: number;
  precio_adulto_mayor?: number;
  precio_estudiante?: number | null;
  precio_menor?: number | null;
  codigo_resolucion_aresep?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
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

export interface SesionUsuario {
  id?: number;
  usuario_id: number;
  ip_address?: string | null;
  user_agent?: string | null;
  ultimo_acceso?: string;
  activo?: boolean;
  creado_en?: string;
}

export interface Subscription {
  id?: number;
  tenant_id: string;
  empresa_id?: number | null;
  usuario_id?: number | null;
  plan?: string;
  status?: string;
  max_users?: number;
  max_invoices_month?: number;
  max_ai_queries_month?: number;
  current_period_end?: string | null;
  creado_en?: string;
  actualizado_en?: string;
  stripe_customer_id?: string | null;
  stripe_subscription_id?: string | null;
  stripe_price_id?: string | null;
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

export interface TenantBillingCard {
  id?: number;
  empresa_id: number;
  brand: string;
  last4: string;
  exp_month: string;
  exp_year: string;
  holder: string;
  stripe_payment_method_id?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface TenantDomain {
  id?: number;
  empresa_id: number;
  domain: string;
  status?: string;
  ssl_enabled?: boolean;
  type?: string;
  cname_target?: string | null;
  verified_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface TenantUsage {
  id?: number;
  tenant_id: string;
  active_users_count?: number;
  invoices_count_current_month?: number;
  ai_queries_count_current_month?: number;
  creado_en?: string;
  actualizado_en?: string;
}

export interface TipoCambioHistorial {
  id?: number;
  fecha: string;
  moneda_origen?: string;
  moneda_destino?: string;
  tasa_compra: number;
  tasa_venta: number;
  fuente?: string;
  creado_en?: string;
}

export interface TipoCliente {
  id?: number;
  codigo: string;
  nombre: string;
  descripcion?: string | null;
  descuento_default?: number;
  dias_credito_default?: number;
  activo?: boolean;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface TipoComprobanteFe {
  id?: number;
  codigo_dgt: string;
  nombre: string;
  descripcion?: string | null;
  requiere_referencia?: boolean;
  permite_exportacion?: boolean;
  activo?: boolean;
  eliminado?: boolean;
  created_at?: string | null;
  updated_at?: string | null;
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

export interface TiqueteDetalle {
  id?: number;
  detalle_venta_id: number;
  horario_ruta_id: number;
  asiento_numero: string;
  nombre_pasajero?: string | null;
  identificacion_pasajero?: string | null;
  precio_final_tiquete: number;
  estado: string;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  parada_origen_id?: number | null;
  parada_destino_id?: number | null;
  tipo_tarifa?: string;
  bloqueo_temporal_id?: number | null;
  empresa_id?: number | null;
  codigo_boleto?: string | null;
  pasarela_referencia?: string | null;
  estado_pago?: string;
  cambiado_a_tiquete_id?: number | null;
  motivo_cambio?: string | null;
  diferencia_tarifa_cambio?: number | null;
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

export interface UrlShortener {
  id?: number;
  empresa_id: number;
  usuario_id?: number | null;
  url_original: string;
  url_corta: string;
  slug: string;
  clicks?: number;
  descripcion?: string | null;
  expira_en?: string | null;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
}

export interface UserPasskey {
  id?: number;
  empresa_id?: number;
  usuario_id?: number;
  name: string;
  credential_id: string;
  cose_algorithm?: number;
  sign_count?: number;
  aaguid?: string | null;
  transports?: Array<string> | null;
  backup_eligible?: boolean;
  backup_state?: boolean;
  last_used_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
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

export interface Webhook {
  id?: number;
  empresa_id: number;
  nombre: string;
  url: string;
  eventos: Array<unknown>;
  descripcion?: string | null;
  timeout_segundos?: number;
  max_reintentos?: number;
  activo?: boolean;
  eliminado?: boolean;
  creado_en?: string;
  actualizado_en?: string;
  consecutive_failures?: number;
  auto_paused_at?: string | null;
  last_failure_at?: string | null;
  last_failure_reason?: string | null;
}

export interface WebhookLog {
  id?: number;
  webhook_id: number;
  empresa_id: number;
  evento: string;
  estado?: string;
  codigo_respuesta?: number | null;
  latencia_ms?: number | null;
  payload_size?: number | null;
  payload?: Array<unknown> | null;
  respuesta?: string | null;
  error?: string | null;
  intento?: number;
  proximo_reintento_en?: string | null;
  creado_en?: string;
}

export interface ZonaGeografica {
  id?: number;
  empresa_id?: number | null;
  codigo: string;
  nombre: string;
  tipo: string;
  zona_padre_id?: number | null;
  provincias_incluidas?: Array<unknown> | null;
  vendedor_asignado_id?: number | null;
  activa?: boolean;
  eliminado?: boolean;
  creado_en?: string | null;
  actualizado_en?: string | null;
}

// ============================================================================
// OPENAPI ENDPOINT CATALOG
// ============================================================================

export interface SenselabApiPaths {
  "/api": { GET: { operationId: "getEcosystemWelcome" } };
  "/api/ai/anomalies/accounting": { POST: { operationId: "detectAccountingAnomalies" } };
  "/api/ai/anomalies/audit": { POST: { operationId: "runFullAudit" } };
  "/api/ai/anomalies/cash-flow": { POST: { operationId: "detectCashFlowAnomalies" } };
  "/api/ai/anomalies/sales": { POST: { operationId: "detectSalesAnomalies" } };
  "/api/ai/cabys/batch": { POST: { operationId: "batchClassifyCabys" } };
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
  "/api/ai/finops/usage": { GET: { operationId: "getAiFinOpsUsage" } };
  "/api/ai/jobs/{jobUuid}": { GET: { operationId: "getAiBatchJobStatus" } };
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
  "/api/ai/reconciliation/bank-suggestions": { POST: { operationId: "suggestAiBankReconciliation" } };
  "/api/ai/reconciliation/fe-categorize/{comprobanteRecibidoId}": { POST: { operationId: "suggestAiFeCategorization" } };
  "/api/almacenes": { GET: { operationId: "f61f06f5147ce97df7be3af71d61d424" }; POST: { operationId: "bf31688475550ccb73ed2d6a0dc10d7a" } };
  "/api/almacenes/{almacen}": { GET: { operationId: "b79b9d2925b58a33c01fee887d0b804d" }; PUT: { operationId: "f11d43022f33469bb8a5b11c5283834e" }; DELETE: { operationId: "4cd82ff44fff3e23aa214ecea83dc2c5" } };
  "/api/apple/callback": { POST: { operationId: "handleAppleOAuthCallback" } };
  "/api/apple/redirect": { GET: { operationId: "redirectToAppleOAuth" } };
  "/api/archivos": { GET: { operationId: "15e567e29677c552f66f0c7b7e1f75a0" }; POST: { operationId: "27f03b67840b9b99eada07691289ece5" } };
  "/api/archivos/{archivo}": { GET: { operationId: "5106c9547ab8ee9cec86afbf07708224" }; PUT: { operationId: "a4f8ffb1ff7458ad5267fe95a657396f" }; DELETE: { operationId: "e156405207107c694ed272d3fd0742f7" } };
  "/api/archivos/{id}/descargar": { GET: { operationId: "263bf4b0f2c8c778ba52c4d527b7a629" } };
  "/api/asientos-contables": { GET: { operationId: "c65b86c548f5c55016df908868270857" }; POST: { operationId: "edec710cc87b90d3aaa518bd65fc3fc0" } };
  "/api/asientos-contables/cierre-anual": { POST: { operationId: "ejecutarCierreContableAnual" } };
  "/api/asientos-contables/revaluacion-cambiaria": { POST: { operationId: "ejecutarRevaluacionCambiariaNic21" } };
  "/api/asientos-contables/{asientos_contable}": { GET: { operationId: "4fa4d395740ce9c3ca7963e6cafb5245" }; PUT: { operationId: "fc03c91e56f78895b2eaeb1721944cdd" }; DELETE: { operationId: "bfb19f6a809be484f8ac98d4b0627d06" } };
  "/api/asientos-contables/{id}/mayorizar": { POST: { operationId: "mayorizarAsientoContable" } };
  "/api/asientos-contables/{id}/reversar": { POST: { operationId: "reversarAsientoContable" } };
  "/api/asientos-contables/{id}/validar": { GET: { operationId: "validarAsientoContable" } };
  "/api/auditoria-actividades": { GET: { operationId: "3e57ad08726fdc27d48aa1e1cc510fd6" } };
  "/api/auditoria-actividades/estadisticas": { GET: { operationId: "ad6717808ae07b1ae29f9a95916cea24" } };
  "/api/auditoria-actividades/exportar": { GET: { operationId: "25ba0441b0713c546c019f232640afc6" } };
  "/api/auditoria-actividades/{id}": { GET: { operationId: "5d74e80e4fe562ecd819f3499e2ff43c" } };
  "/api/auth/passkeys/login/options": { POST: { operationId: "passkeyLoginOptions" } };
  "/api/auth/passkeys/login/verify": { POST: { operationId: "passkeyLoginVerify" } };
  "/api/buses-unidades": { GET: { operationId: "fc83874f9fdbc0e8337c51c5263a258b" }; POST: { operationId: "0a96852d8292d74aa9f4e6e8aff30080" } };
  "/api/buses-unidades/disponibles/list": { GET: { operationId: "9d2b02d3c9d77479ddab0927147ae4c7" } };
  "/api/buses-unidades/por-modelo/{modeloId}": { GET: { operationId: "4307f2d951193e8b1d9a1d7558fa94d3" } };
  "/api/buses-unidades/resumen/flota": { GET: { operationId: "resumenFlotaBuses" } };
  "/api/buses-unidades/{buses_unidade}": { GET: { operationId: "d440a5166a7e77b1fa2e4eeb41b0a002" }; PUT: { operationId: "9a8ffb9596b3444dd16206697752eb54" }; DELETE: { operationId: "09e4a21c4ffcc7af0f3b7e5d5d1fbd1f" } };
  "/api/cabys": { GET: { operationId: "aade5469e054e39d1a6fcad8bd4909f0" } };
  "/api/cabys/buscar": { GET: { operationId: "c4faa6fb5084a0c34d535fc36996376a" } };
  "/api/cabys/categoria/{categoriaId}": { GET: { operationId: "cabysPorCategoria" } };
  "/api/cabys/{codigo}": { GET: { operationId: "23135bfd621c1b1c0cbd726ccad50463" } };
  "/api/caja-chica": { GET: { operationId: "a761ae17a887de1639e7893e7263e39c" }; POST: { operationId: "2bb48653a2b2ff86ebc3142fccc41512" } };
  "/api/caja-chica/abiertas/list": { GET: { operationId: "cajaChicaAbiertas" } };
  "/api/caja-chica/responsable/{responsableId}": { GET: { operationId: "cajaChicaPorResponsable" } };
  "/api/caja-chica/resumen/por-estado": { GET: { operationId: "cajaChicaResumenPorEstado" } };
  "/api/caja-chica/{cajaChica}": { GET: { operationId: "b23b8943ceae744ea3d3d4ef2f5b2c15" }; PUT: { operationId: "9a25308a59fbee342942271bd6d7a703" }; DELETE: { operationId: "45ce00af2e708f0b16b688548d5553c4" } };
  "/api/caja-chica/{cajaChica}/cerrar": { POST: { operationId: "09949ee0873f7b5c7cfdc060e2194439" } };
  "/api/caja-chica/{cajaChica}/liquidar": { POST: { operationId: "liquidarCajaChica" } };
  "/api/caja-chica/{cajaChica}/reabrir": { POST: { operationId: "reabrirCajaChica" } };
  "/api/cajas": { GET: { operationId: "4fb3e933ae2388365915fba1a751579b" }; POST: { operationId: "dc7d1684aa04357f55560fbb0c34fce7" } };
  "/api/cajas/activas/list": { GET: { operationId: "cajasActivas" } };
  "/api/cajas/sucursal/{sucursalId}": { GET: { operationId: "cajasPorSucursal" } };
  "/api/cajas/{caja}": { GET: { operationId: "2fd2c8c00fecc3e0e37b4e8a4638cee4" }; PUT: { operationId: "cf2fc7381c46f2bbee3b05a2fc18f416" }; DELETE: { operationId: "b8056cecec39be73b291e95f1b984721" } };
  "/api/cajas/{caja}/toggle-activo": { POST: { operationId: "toggleCajaActivo" } };
  "/api/cargos": { GET: { operationId: "5bbe69e087438bcd8dc6dc65a2c150b6" }; POST: { operationId: "bd7d527993269a780dfc6c3b7f74bb4a" } };
  "/api/cargos/{cargo}": { GET: { operationId: "e7e63e8b3446a078df330e775d36abd4" }; PUT: { operationId: "67fb5dcf9c68b205cb2b98659a273315" }; DELETE: { operationId: "f89737078bc03dffac0b19b892fbc13b" } };
  "/api/categorias-productos": { GET: { operationId: "efc178942d7e00b25a07aff3a2534a2b" }; POST: { operationId: "f9ddc76d7f6c4a814d4fa799889c0875" } };
  "/api/categorias-productos/{categoriaProducto}": { GET: { operationId: "b5744d972c827f6282012aa1fda86994" }; PUT: { operationId: "5f6ae3e742b99f7857c2b133dfb92e52" }; DELETE: { operationId: "cd40400646a6b79d298e533ff5759195" } };
  "/api/clientes": { GET: { operationId: "3a57b08de151e7cd5320b7d179a27067" }; POST: { operationId: "9ee7eb52166cc3936b93dbb36af8c1ad" } };
  "/api/clientes/buscar/identificacion": { GET: { operationId: "buscarClientePorIdentificacion" } };
  "/api/clientes/{cliente}": { GET: { operationId: "615a1f91ae6e1da624b5b5849ba0b41b" }; PUT: { operationId: "0a8b1630604840f1c0614645f4c4f0fc" }; DELETE: { operationId: "5943a76d01e0c8e6a8cb48de03cc23f1" } };
  "/api/clientes/{cliente}/enriquecer-hacienda": { POST: { operationId: "enriquecerClienteDesdeHacienda" } };
  "/api/clientes/{cliente}/saldo": { GET: { operationId: "getClienteSaldo" } };
  "/api/codigos-actividad-economica": { GET: { operationId: "91b8aecd1f2dd909fa632288efde6c2d" }; POST: { operationId: "f306c187d7d22f74a5c07a6f2b0f841e" } };
  "/api/codigos-actividad-economica/{codigoActividadEconomica}": { GET: { operationId: "262e21fb7e3bd04f6d5f3e8149607c6d" }; PUT: { operationId: "d22d7c6189fdafbf77ce2d3f2da7a826" }; DELETE: { operationId: "bfa809904e203b0eb60ad5d9e2ac73ff" } };
  "/api/compliance/audit-integrity": { GET: { operationId: "verifyComplianceAuditIntegrity" } };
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
  "/api/comprobantes-recibidos-electronicos/resumen/por-estado": { GET: { operationId: "333ec30fce3d2fdfbbe0537390580003" } };
  "/api/comprobantes-recibidos-electronicos/{comprobante}": { GET: { operationId: "176f616b5f66950c92594368dae04cc9" }; PUT: { operationId: "335bc45c35544ce0e242d125c4e9d7a8" }; DELETE: { operationId: "0bb04cce7ce4c49ccf258dc187b8d846" } };
  "/api/comprobantes-recibidos-electronicos/{id}/actualizar-respuesta-hacienda": { PUT: { operationId: "384dbdb3da8b135dca341a002c095529" } };
  "/api/comprobantes-recibidos-electronicos/{id}/confirmar": { POST: { operationId: "ee07f2e899b93ff8526f1ea075f7ef79" } };
  "/api/comprobantes-recibidos-electronicos/{id}/enviar-mensaje-receptor": { POST: { operationId: "f5b12f75ab97ccac384498543bf7d9d3" } };
  "/api/comprobantes-recibidos-electronicos/{id}/rechazar": { POST: { operationId: "69e79e13756fda7bc171a1301651b767" } };
  "/api/comprobantes/estadisticas/resumen": { GET: { operationId: "fbf5ecea02deeb4a9ea46adb854d2148" } };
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
  "/api/configuraciones/actualizar-multiples": { PUT: { operationId: "dde9f42be921495410b13e4501fbfeb5" } };
  "/api/configuraciones/clave/{clave}": { GET: { operationId: "e5b0b12bb0e05664bd447e416e14a51f" } };
  "/api/configuraciones/valor/{clave}": { GET: { operationId: "78c6cf39e828d35fb1813ec2460e88cb" } };
  "/api/configuraciones/{configuracion}": { GET: { operationId: "cbf3f153999fff577c47ab249cc60bc8" }; PUT: { operationId: "355258b2ba85b48ff972ebd5738e8d47" }; DELETE: { operationId: "a4082b07094124f0f9e27a09f159a6df" } };
  "/api/consecutivos-fe": { GET: { operationId: "8351c44ef2510dc3a13b5844d1202e6b" }; POST: { operationId: "8ca64c7515feb86637be61319fc3dc30" } };
  "/api/consecutivos-fe/obtener-siguiente": { POST: { operationId: "a0ae4bbf80d13585f164948b4bccd891" } };
  "/api/consecutivos-fe/resumen/por-estado": { GET: { operationId: "02c40cf1df9e469734b1d40b5b2abb78" } };
  "/api/consecutivos-fe/tipo/{tipoDocumentoDgt}": { GET: { operationId: "1b0c950d29e37a10a6f4d4ae744dab7b" } };
  "/api/consecutivos-fe/{consecutivoFe}": { GET: { operationId: "f73dc8427916b71c9703f6fa88f284a1" }; PUT: { operationId: "b40463f4e48369d4e7a937b947b039e4" }; DELETE: { operationId: "c5070edd77f32a07c10dbd6760a671ae" } };
  "/api/consecutivos-fe/{consecutivoFe}/activar": { POST: { operationId: "048ce68e4dc84e60ec46a3440f724da1" } };
  "/api/consecutivos-fe/{consecutivoFe}/marcar-agotado": { POST: { operationId: "d8c3c71464d54138bd20cbe77dd47d71" } };
  "/api/consecutivos-fe/{consecutivoFe}/resetear": { POST: { operationId: "e7225ca81c294e707ee965426acce864" } };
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
  "/api/cuentas-bancarias": { GET: { operationId: "c88586a0e7cb450c7d7a943ab3de5f96" }; POST: { operationId: "c96db296810850a62dd356895d3b0816" } };
  "/api/cuentas-bancarias/{cuentaBancaria}": { GET: { operationId: "6ee7a7188408b5f6ef8060c2f00aeea5" }; PUT: { operationId: "cebcc5ec65b25bd63aa21873f3424aa3" }; DELETE: { operationId: "8907c9177d8f1f299c0b22f545df4aba" } };
  "/api/cuentas-contables": { GET: { operationId: "698ee28461674d4d07ef36974446720f" }; POST: { operationId: "d9db8afcbe2eeaf47936ac807cae0178" } };
  "/api/cuentas-contables/arbol/completo": { GET: { operationId: "4e64912114afb4a73f28020d26ade61c" } };
  "/api/cuentas-contables/codigo/{codigo}": { GET: { operationId: "cuentaContablePorCodigo" } };
  "/api/cuentas-contables/movimientos/list": { GET: { operationId: "77c7925b78417afd76c9b1409aa61793" } };
  "/api/cuentas-contables/naturaleza/{naturaleza}": { GET: { operationId: "cuentasContablesPorNaturaleza" } };
  "/api/cuentas-contables/tipo/{tipoCuentaId}": { GET: { operationId: "cuentasContablesPorTipo" } };
  "/api/cuentas-contables/{cuentas_contable}": { GET: { operationId: "abc9be9c0ddf6da0afda2cec7f1bdcb4" }; PUT: { operationId: "29ac0c8a0a2b3959935667de952c3708" }; DELETE: { operationId: "bca6aced811ff2a1690b622420888546" } };
  "/api/cuentas-por-cobrar": { GET: { operationId: "1bed8809eafa5a229d27cbf390d5cf64" }; POST: { operationId: "70c6a02bee73ad3e59c12dcbec097f8e" } };
  "/api/cuentas-por-cobrar/cliente/{clienteId}": { GET: { operationId: "cuentasPorCobrarPorCliente" } };
  "/api/cuentas-por-cobrar/por-vencer/list": { GET: { operationId: "e2b44dbf9c6422b45d6704521de7d89a" } };
  "/api/cuentas-por-cobrar/resumen/por-estado": { GET: { operationId: "c16dcbe53bf927eb75733030921a1638" } };
  "/api/cuentas-por-cobrar/vencidas/list": { GET: { operationId: "12b297763d23c2d651843de3e7a7cb82" } };
  "/api/cuentas-por-cobrar/{cuentaPorCobrar}": { GET: { operationId: "29ace781eb2599213a020f2e554f1a20" }; PUT: { operationId: "4e4ffb13bc7d1cba933aaa33259031a2" }; DELETE: { operationId: "1957ec5d2deb962cf226f643be0d81c7" } };
  "/api/cuentas-por-pagar": { GET: { operationId: "a19197cb07c9e5979b801c052c3f45a3" }; POST: { operationId: "da5d4258468ab22807c64c80f0a744c0" } };
  "/api/cuentas-por-pagar/por-vencer/list": { GET: { operationId: "cuentasPorPagarPorVencer" } };
  "/api/cuentas-por-pagar/proveedor/{proveedorId}": { GET: { operationId: "cuentasPorPagarPorProveedor" } };
  "/api/cuentas-por-pagar/resumen/general": { GET: { operationId: "d314c8f67855472cff9f80964fd866fc" } };
  "/api/cuentas-por-pagar/vencidas/list": { GET: { operationId: "f5b8ce7076817f6dbb38ef7af0d0f2b5" } };
  "/api/cuentas-por-pagar/{cuentas_por_pagar}": { GET: { operationId: "8df87dc2fe3b65a4dd063da215790b60" }; PUT: { operationId: "3863c9bc95619c61df9f1cbed03612d3" }; DELETE: { operationId: "125f367e74867644899520ea073bf730" } };
  "/api/dashboard": { GET: { operationId: "0c02e8e96584bfadc9edc53dbada43e2" } };
  "/api/dashboard/invalidar-cache": { POST: { operationId: "baeb9416479352f7cd130919f97d8df3" } };
  "/api/declaraciones-tributarias": { GET: { operationId: "305c0547c9b8b94a3b4ad69518030101" }; POST: { operationId: "2b0a83a1373b03f1ae94f4f3fe9c16cc" } };
  "/api/declaraciones-tributarias/{declaracionTributaria}": { GET: { operationId: "14c8d0eacd25bf2e600661972fdc671b" }; PUT: { operationId: "7a9c868d0b6a6a93cdcebee25ffa8914" }; DELETE: { operationId: "90c064989503886286411030e6cd8211" } };
  "/api/deducciones-legales": { GET: { operationId: "b9bf7166b019518d2e7d16de5dd482cd" }; POST: { operationId: "c105f811b42f005bf11b0fbd022ef123" } };
  "/api/deducciones-legales/{deduccionLegal}": { GET: { operationId: "25685633e1595fa5efb40088cda44df3" }; PUT: { operationId: "993985216a9cd365dae9d881b2e0822d" }; DELETE: { operationId: "21f740d40f29d90f8b9f557be40bb412" } };
  "/api/detalle-asientos": { GET: { operationId: "41899a519f731985578196114fcf71b9" } };
  "/api/detalle-asientos/cuenta/{cuentaContableId}": { GET: { operationId: "2f8f80b7ea1503c1ab36e14ef19b0e49" } };
  "/api/detalle-asientos/reportes/balance-comprobacion": { GET: { operationId: "2c45271823c20c3de7789d718ec64df0" } };
  "/api/detalle-asientos/reportes/libro-mayor": { GET: { operationId: "e62eb6feb1fa9e831d8c57e4ee6cc5d2" } };
  "/api/detalle-asientos/{id}": { GET: { operationId: "1adf6f87e9225bf15ff489cbae0816eb" } };
  "/api/detalle-ventas": { GET: { operationId: "a797fdb88bc8755b5f3bc881040e815e" }; POST: { operationId: "1640246d3ac0a3f0d62d1a19262302fd" } };
  "/api/detalle-ventas/{detalleVenta}": { GET: { operationId: "2f3e4410bc9b6e7f929c692378f6ddd6" }; PUT: { operationId: "f3607c811b457fcd5c9b6b7fb9b12491" }; DELETE: { operationId: "fc21f139a29c76e225fa600b6e3688cd" } };
  "/api/detalles-entradas-inventario": { POST: { operationId: "ed3ae6e0187e63a36da78d0de1e60511" } };
  "/api/detalles-entradas-inventario/{detalles_entradas_inventario}": { GET: { operationId: "a6bd35b56d29e6d0029f68fa26fd7586" }; PUT: { operationId: "cae86f656813d3c1a1186edc0620f37a" }; DELETE: { operationId: "a00caf96814b3e26f6e7670c99651bd1" } };
  "/api/detalles-orden-compra": { POST: { operationId: "75496504d44f6ec2529e501cd469ff90" } };
  "/api/detalles-orden-compra/{id}": { GET: { operationId: "2379467662ff1a764f9114275f3e2029" }; PUT: { operationId: "d15665b981e2edbf079bc9a9911f8ce2" }; DELETE: { operationId: "ca4b0058471d8ee2fe1f24c60449fdac" } };
  "/api/detalles-presupuestos": { POST: { operationId: "c9834cf77342e18b2b1519b870a031ea" } };
  "/api/detalles-presupuestos/{id}": { GET: { operationId: "aec8594a21f75b14d7a7931b8ab2396f" }; PUT: { operationId: "590e73bbd6329e67ad1c433a7c4ed4ca" }; DELETE: { operationId: "b7020358f8cacbc18bba5460b0668124" } };
  "/api/detalles-salidas-inventario": { POST: { operationId: "9b1c2a7e5c6d8d72fa39770a0d4ef3a6" } };
  "/api/detalles-salidas-inventario/{detalles_salidas_inventario}": { GET: { operationId: "992881308c77fa5c732b5488c4234e21" }; PUT: { operationId: "3bb4386c9d91a00a66c40813d79287fb" }; DELETE: { operationId: "f8c010ea94ff56e043090a69d62d56ea" } };
  "/api/empleados": { GET: { operationId: "8eb442fb48a9986f146dfe2d189e0f35" }; POST: { operationId: "07a84cb11dd1dc24fce5f1b7abcd09e4" } };
  "/api/empleados/activos/list": { GET: { operationId: "empleadosActivos" } };
  "/api/empleados/cargo/{cargoId}": { GET: { operationId: "empleadosPorCargo" } };
  "/api/empleados/sucursal/{sucursalId}": { GET: { operationId: "empleadosPorSucursal" } };
  "/api/empleados/{empleado}": { GET: { operationId: "b377ebc6e81973eee3bff5b028abdb0c" }; PUT: { operationId: "dc9789a13328b64763ace079e5e4f3ca" }; DELETE: { operationId: "194ea1eb453dadea48b5f5a67eb16f79" } };
  "/api/empresas": { GET: { operationId: "306cefa0f8fe88af562dba09cb2bbcf8" }; POST: { operationId: "966c4473cc456ff4b3a65e1fe6addd42" } };
  "/api/empresas/{empresa}": { GET: { operationId: "0e1f5d2a2ad98af2e24b41c50723380c" }; PUT: { operationId: "527662926c4d2c156581ee61975f24fc" }; DELETE: { operationId: "e9d647c1adfb1b1d4f54d6c02957cfe5" } };
  "/api/entidad-etiquetas": { GET: { operationId: "35a945b28712e0b239d4465316a13d66" }; POST: { operationId: "9775ac4c17e526942339895990908ec2" } };
  "/api/entidad-etiquetas/asignar-multiples": { POST: { operationId: "c2a94e5e3321656115bb5cf5b0f691ca" } };
  "/api/entidad-etiquetas/por-entidad": { GET: { operationId: "305c13c24449408665b8cb78e5f3fe64" } };
  "/api/entidad-etiquetas/por-etiqueta/{etiquetaId}": { GET: { operationId: "03b36b25eb60b629f7d8ab2a852d2c7c" } };
  "/api/entidad-etiquetas/remover-multiples": { POST: { operationId: "780e43950162241f56033bbe768ad75c" } };
  "/api/entidad-etiquetas/sincronizar": { POST: { operationId: "c3e7165a15f987a677cf602f06fc4542" } };
  "/api/entidad-etiquetas/{entidadEtiqueta}": { GET: { operationId: "f2470bc5a47b7f7cadc8ec39b83de2ff" }; PUT: { operationId: "1d9a3b3a2dc4e6bb6f6de98d7d4850ea" }; DELETE: { operationId: "775d32f239077164aaba0298b7a4744c" } };
  "/api/entradas-inventario": { GET: { operationId: "63a374d6630d5c0216c1bd3db025bfdf" }; POST: { operationId: "1cf5d4d8cf51f4548d45843deb8afa6e" } };
  "/api/entradas-inventario/almacen/{almacenId}": { GET: { operationId: "entradasInventarioPorAlmacen" } };
  "/api/entradas-inventario/pendientes/list": { GET: { operationId: "entradasInventarioPendientes" } };
  "/api/entradas-inventario/proveedor/{proveedorId}": { GET: { operationId: "entradasInventarioPorProveedor" } };
  "/api/entradas-inventario/resumen/por-tipo": { GET: { operationId: "entradasInventarioResumenPorTipo" } };
  "/api/entradas-inventario/{entradaId}/detalles": { GET: { operationId: "94a817e592b95f2f17fd10b684c3b6c8" } };
  "/api/entradas-inventario/{entradas_inventario}": { GET: { operationId: "15065d2b80cf23d26336b4091478b031" }; PUT: { operationId: "98ddc957d891bdd299e90da8d3d3af2a" }; DELETE: { operationId: "e945f3eff4c589e78ce12c23afe0c171" } };
  "/api/entradas-inventario/{id}/cancelar": { POST: { operationId: "23ac85f6796ab9a13f608d95f2f7bb76" } };
  "/api/entradas-inventario/{id}/procesar": { POST: { operationId: "f251ee5eb95a2122827326604f8da286" } };
  "/api/etiquetas": { GET: { operationId: "87d45c7851180b9ec81e0b1f78d1e11c" }; POST: { operationId: "43f9c0e22da1b2837425f333eb9a8577" } };
  "/api/etiquetas/buscar": { GET: { operationId: "buscarEtiquetas" } };
  "/api/etiquetas/estadisticas/uso": { GET: { operationId: "etiquetasEstadisticasUso" } };
  "/api/etiquetas/todas/list": { GET: { operationId: "etiquetasTodas" } };
  "/api/etiquetas/{etiqueta}": { GET: { operationId: "8ee84dffdd63f8feaaa2d8a44014642f" }; PUT: { operationId: "4ecb230858d0772e71c49e4d8b107832" }; DELETE: { operationId: "989dd6cc800c5cd919fa0998c3bc76a8" } };
  "/api/fe-certificados-digitales": { GET: { operationId: "b67ee0581d25dba3dc2ec024bec7ecfb" }; POST: { operationId: "bd43e58ea110a22452badb20f155fb5d" } };
  "/api/fe-certificados-digitales/activo": { GET: { operationId: "eab0c1ed418e089ec105205fe6536c54" } };
  "/api/fe-certificados-digitales/proximos-vencer": { GET: { operationId: "cdc14a2a88067ad9296fb40fbcb87f47" } };
  "/api/fe-certificados-digitales/{certificado}": { GET: { operationId: "0086722123f65b93bcddcc9f7fb70366" }; PUT: { operationId: "9e9bffca62c0edee9b2085ef529d7cdd" }; DELETE: { operationId: "b432463c1d1e4a5e593a257aef4b311a" } };
  "/api/fe-certificados-digitales/{certificado}/activar": { POST: { operationId: "afc189b9b63ee2537fe76872a59dd7e1" } };
  "/api/fe-certificados-digitales/{certificado}/desactivar": { POST: { operationId: "a1fafa98b882cdb9f050d2cab8742652" } };
  "/api/formas-pago": { GET: { operationId: "81df0cc6ef64afa607659549d985045b" }; POST: { operationId: "75eced8ed0936c8693e5452a6cd105e8" } };
  "/api/formas-pago/{formaPago}": { GET: { operationId: "9c21931657f3f926a774b59ce02b0f94" }; PUT: { operationId: "64afe8aa07d7b0465f730f278d4f15fa" }; DELETE: { operationId: "fab79f8c5299b553b11e1198d7f6eecc" } };
  "/api/gdpr/requests": { GET: { operationId: "listGdprRequests" }; POST: { operationId: "createGdprRequest" } };
  "/api/gdpr/requests/admin/stats": { GET: { operationId: "getGdprStats" } };
  "/api/gdpr/requests/{id}": { GET: { operationId: "getGdprRequest" } };
  "/api/gdpr/requests/{id}/approve": { POST: { operationId: "approveGdprRequest" } };
  "/api/gdpr/requests/{id}/reject": { POST: { operationId: "rejectGdprRequest" } };
  "/api/gdpr/requests/{id}/verify": { POST: { operationId: "verifyGdprIdentity" } };
  "/api/google/callback": { GET: { operationId: "handleGoogleOAuthCallback" } };
  "/api/google/redirect": { GET: { operationId: "redirectToGoogleOAuth" } };
  "/api/health": { GET: { operationId: "healthReadinessRoot" } };
  "/api/health/details": { GET: { operationId: "healthDetails" } };
  "/api/health/live": { GET: { operationId: "healthLiveness" } };
  "/api/health/metrics": { GET: { operationId: "healthMetrics" } };
  "/api/health/ready": { GET: { operationId: "healthReadiness" } };
  "/api/horarios-ruta": { GET: { operationId: "c3121dcb7bd6c7098b5e8940deee88fd" }; POST: { operationId: "f9a0bd0a13131889970956afeb2c079d" } };
  "/api/horarios-ruta/proximos/disponibles": { GET: { operationId: "acd2e1dfa0c7ae5929fa6955cc86edb9" } };
  "/api/horarios-ruta/{horarios_rutum}": { GET: { operationId: "3570e712aec6742134cefa3dac21f0de" }; PUT: { operationId: "e305a58f916b41e35d98486186bf2884" }; DELETE: { operationId: "a7e26508d1e1cabdc565af5efe9a48cc" } };
  "/api/horarios-ruta/{id}/asientos-disponibles": { GET: { operationId: "56ab8eb85645fc10080e5817be6d2499" } };
  "/api/horarios-ruta/{id}/cancelar": { POST: { operationId: "1b3fa0685ef0df6f6340463cb444e0a6" } };
  "/api/horarios-ruta/{id}/finalizar-viaje": { POST: { operationId: "020c2a8cf69956797e79ff30bd52b399" } };
  "/api/horarios-ruta/{id}/iniciar-viaje": { POST: { operationId: "3c297814e97cba9287214accf93e641f" } };
  "/api/internal/caddy/ask": { GET: { operationId: "caddyOnDemandTlsAsk" } };
  "/api/inventario-productos": { GET: { operationId: "e29affcfa8e20300091e91225f7e9c9b" }; POST: { operationId: "d76308cd3076aeb973a1a9253586be02" } };
  "/api/inventario-productos/alertas/bajo-stock": { GET: { operationId: "07eac979a11ba727fd741f9d93ebc099" } };
  "/api/inventario-productos/alertas/sobre-stock": { GET: { operationId: "a9d0a0e86ef2c46d92707a912f2eef38" } };
  "/api/inventario-productos/almacen/{almacenId}": { GET: { operationId: "e00688ea5981da685aa6829605c1feee" } };
  "/api/inventario-productos/resumen/por-almacen": { GET: { operationId: "8a3784588cac2630bc22d6672a6e86c1" } };
  "/api/inventario-productos/{inventarioProducto}": { GET: { operationId: "13ed6fd4a65bcb40812bdc516029e20a" }; PUT: { operationId: "039d6388d52d422d3db0625aed26e903" }; DELETE: { operationId: "ec32d54daa360b42918d15d76a883654" } };
  "/api/inventario/entradas": { GET: { operationId: "dc488346f7f77194494e9ec79f05b402" }; POST: { operationId: "afc264195996778ecf3921af4a4d931e" } };
  "/api/inventario/entradas/{id}": { GET: { operationId: "e6a4c9734717bb15ac8e0cd4dfadadc0" } };
  "/api/inventario/entradas/{id}/cancelar": { POST: { operationId: "1304e6c7dfaa427ef19904a5f7347044" } };
  "/api/inventario/kardex/{productoId}": { GET: { operationId: "obtenerKardexProducto" } };
  "/api/inventario/salidas": { GET: { operationId: "445c4130108e24773fbb6ef99a32a421" }; POST: { operationId: "e645e551e310dce8034f7c75ddff34d4" } };
  "/api/inventario/salidas/{id}": { GET: { operationId: "43d67072bee217160bf79a45a17dfcb5" } };
  "/api/inventario/salidas/{id}/cancelar": { POST: { operationId: "f05f4d6108f7bef47aa01199df9c76bb" } };
  "/api/login": { POST: { operationId: "login" } };
  "/api/login/mfa": { POST: { operationId: "loginMfa" } };
  "/api/logout": { POST: { operationId: "logout" } };
  "/api/logs-acceso-sistema": { GET: { operationId: "f0cc48535a2e97f95019beea944ab8b0" }; POST: { operationId: "1f7a2600ae6afd24372cf55003b11eea" } };
  "/api/logs-acceso-sistema/{logAccesoSistema}": { GET: { operationId: "6299f045ce98b471e95a52e2da722567" }; PUT: { operationId: "bbd94bc995d6cf5ff400c10286991ec9" }; DELETE: { operationId: "90bee335bf813a0368808bbaa6bd131f" } };
  "/api/marcas": { GET: { operationId: "ce6ad10f4c73486f545dd673e1867f7f" }; POST: { operationId: "63ffd61c9ee5a8aa49ad75ff6d5840a3" } };
  "/api/marcas/{marca}": { GET: { operationId: "1050e9ed99053dc67bc75d65a390f92f" }; PUT: { operationId: "4a84dbf3161c54a067d44b136086d112" }; DELETE: { operationId: "76dd5ae9d7c9a74a5b4a1c15c1f10aa0" } };
  "/api/me": { GET: { operationId: "getCurrentUser" } };
  "/api/mensajes-hacienda": { GET: { operationId: "89993e84eeec9bc9571d6a747f1800d6" }; POST: { operationId: "d32f46dc69c883a22a9fd7a66870a943" } };
  "/api/mensajes-hacienda/{mensajeHacienda}": { GET: { operationId: "97fb1705e6e67435d351ccbe29cfe545" }; PUT: { operationId: "d062436d02b8de1927d00012b7421015" }; DELETE: { operationId: "4312330e4231c07967c9ab3d19db2adb" } };
  "/api/metrics": { GET: { operationId: "getPrometheusMetrics" } };
  "/api/metrics/health": { GET: { operationId: "getMetricsHealth" } };
  "/api/modelos-buses": { GET: { operationId: "7514eeb8b53ce086dcfdf06dae350da4" }; POST: { operationId: "8d85a659778837c167077db99b530f02" } };
  "/api/modelos-buses/{modelos_bus}": { GET: { operationId: "428a93b0d9118588f47a4dd63770d8c6" }; PUT: { operationId: "4d4347df84bf52d4bcd101f43f629e61" }; DELETE: { operationId: "1bbac316429414076c2c8ebe7f14cf67" } };
  "/api/movimientos-bancarios": { GET: { operationId: "7fe410aae4ca28ba20e9f4a22358d57f" }; POST: { operationId: "5bf07b4f3a734ddde10e89f1d7a9e68f" } };
  "/api/movimientos-bancarios/{movimientoBancario}": { GET: { operationId: "e2c95d67060ddc9c7677656b02aef9c1" }; PUT: { operationId: "c3262ba3f5592571ba29aafc0b0c6c03" }; DELETE: { operationId: "247b6cb7d19e41c9ca02f0d4133dea39" } };
  "/api/movimientos-caja-chica": { GET: { operationId: "2416d76919ac2ea5a09bdf4adc28d23d" }; POST: { operationId: "91e013f610053b4f13580a34ba6bc7a0" } };
  "/api/movimientos-caja-chica/caja/{cajaChicaId}": { GET: { operationId: "movimientosCajaChicaPorCaja" } };
  "/api/movimientos-caja-chica/resumen/totales": { GET: { operationId: "movimientosCajaChicaTotalPorTipo" } };
  "/api/movimientos-caja-chica/tipo/{tipo}": { GET: { operationId: "movimientosCajaChicaPorTipo" } };
  "/api/movimientos-caja-chica/{movimientoCajaChica}": { GET: { operationId: "255046dbf4de7425f6d1ae99bc4ff2fe" }; PUT: { operationId: "1055a21bf549d0ad0765c5921e112599" }; DELETE: { operationId: "6c118516e1372b85a7cea80aae0f61cb" } };
  "/api/nomina-empleados": { GET: { operationId: "9553fb0b9da8a4bc5fdd29b661873544" }; POST: { operationId: "3a2880ea5114e8eb55e20023c1b07984" } };
  "/api/nomina-empleados/empleado/{empleadoId}": { GET: { operationId: "nominaEmpleadosPorEmpleado" } };
  "/api/nomina-empleados/periodo/{periodoId}": { GET: { operationId: "nominaEmpleadosPorPeriodo" } };
  "/api/nomina-empleados/resumen/periodo/{periodoId}": { GET: { operationId: "nominaEmpleadosResumenPorPeriodo" } };
  "/api/nomina-empleados/{empleado}/calcular-aguinaldo": { POST: { operationId: "calcularAguinaldoEmpleado" } };
  "/api/nomina-empleados/{empleado}/calcular-liquidacion": { POST: { operationId: "calcularLiquidacionEmpleado" } };
  "/api/nomina-empleados/{empleado}/calcular-vacaciones": { POST: { operationId: "calcularVacacionesEmpleado" } };
  "/api/nomina-empleados/{nominaEmpleado}": { GET: { operationId: "77fb98bf4196c01ed784bf206e488488" }; PUT: { operationId: "177d1a9a35734e90446da83c88a6832b" }; DELETE: { operationId: "4fb7dea88faecdbfd8c0bf3fcb585174" } };
  "/api/nomina-empleados/{nominaEmpleado}/colilla-pdf": { GET: { operationId: "descargarColillaNominaPdf" } };
  "/api/notificaciones": { GET: { operationId: "009d342446713d7972db962e185ffe35" }; POST: { operationId: "41d65cea4c009d5c8498efa5c4c8328b" } };
  "/api/notificaciones/marcar-todas-leidas": { POST: { operationId: "9117f0e29f4e1d496f9ae998220ed330" } };
  "/api/notificaciones/{id}": { GET: { operationId: "51cf763d1e34cf1f9bf294d9047a5b1c" }; DELETE: { operationId: "72c35237338bc0caba903154254725f8" } };
  "/api/notificaciones/{id}/marcar-leida": { POST: { operationId: "e0cc1b68affadcafbca36c433501afab" } };
  "/api/oauth/exchange": { POST: { operationId: "exchangeOAuthCode" } };
  "/api/observabilidad/colas": { GET: { operationId: "obtenerEstadoColas" } };
  "/api/observabilidad/colas/fallidos/{uuid}": { DELETE: { operationId: "eliminarJobFallido" } };
  "/api/observabilidad/colas/reintentar": { POST: { operationId: "reintentarJobsFallidos" } };
  "/api/observabilidad/deprecations": { GET: { operationId: "obtenerTelemetriaDeprecaciones" } };
  "/api/ordenes-compra": { GET: { operationId: "f9c1b07b21073dba6d6804a09b0c511e" }; POST: { operationId: "8529c6f7ffb013f5c17326754ddb3441" } };
  "/api/ordenes-compra/pendientes/list": { GET: { operationId: "ordenesCompraPendientes" } };
  "/api/ordenes-compra/proveedor/{proveedorId}": { GET: { operationId: "ordenesCompraPorProveedor" } };
  "/api/ordenes-compra/{ordenCompraId}/detalles": { GET: { operationId: "159c2bd8cf9de164c730ccb8367f3eef" } };
  "/api/ordenes-compra/{ordenCompra}": { GET: { operationId: "02a020a158c2c95f870f71588179f330" }; PUT: { operationId: "a2bacf3adf54ad567599c1198f014580" }; DELETE: { operationId: "35984e8c717878dca2974b7fa0f740a5" } };
  "/api/ordenes-compra/{ordenCompra}/aprobar": { POST: { operationId: "aprobarOrdenCompra" } };
  "/api/ordenes-compra/{ordenCompra}/cancelar": { POST: { operationId: "cancelarOrdenCompra" } };
  "/api/ordenes-compra/{ordenCompra}/recibir": { POST: { operationId: "recibirOrdenCompra" } };
  "/api/pagos": { GET: { operationId: "3ca9f79a1f4538ea857cb301bd338f05" }; POST: { operationId: "13765722c9eaf4988ed822cf3e23d05e" } };
  "/api/pagos-cuentas-cobrar": { GET: { operationId: "3e1d1cbaaba3967fad1e39e5d10bb82a" }; POST: { operationId: "16bd6ac9a8b84ad24f4bb9c43cf5f724" } };
  "/api/pagos-cuentas-cobrar/cuenta/{cuentaId}": { GET: { operationId: "pagosCuentaCobrarPorCuenta" } };
  "/api/pagos-cuentas-cobrar/{pagoCuentaCobrar}": { GET: { operationId: "2531e2e22a0e7f794f26f08e34b8c726" }; PUT: { operationId: "15ff0f2fa7e736a60449ffa4aaaf36fa" }; DELETE: { operationId: "8a04f3a13ab27ac8327e081f82c87b22" } };
  "/api/pagos-cuentas-pagar": { GET: { operationId: "2040d154d51c6bd6f55ce07b99eba152" }; POST: { operationId: "bdd1a0a8108d1671ee90f1ad3a7c1422" } };
  "/api/pagos-cuentas-pagar/cuenta/{cuentaId}": { GET: { operationId: "pagosCuentaPagarPorCuenta" } };
  "/api/pagos-cuentas-pagar/forma-pago/{formaPagoId}": { GET: { operationId: "pagosCuentaPagarPorFormaPago" } };
  "/api/pagos-cuentas-pagar/resumen/por-fecha": { GET: { operationId: "pagosCuentaPagarResumenPorFecha" } };
  "/api/pagos-cuentas-pagar/{pagoCuentaPagar}": { GET: { operationId: "428035b606e768393fccfa6052f91db4" }; PUT: { operationId: "7707f5eeaa176392eb71e68829de0384" }; DELETE: { operationId: "94918dfce3ae352db17083dc651bd8d8" } };
  "/api/pagos-nomina": { GET: { operationId: "23c9c1786124e08c8d525707f2aca07a" }; POST: { operationId: "8c8c41bda7762221f5d78963118d690f" } };
  "/api/pagos-nomina/empleado/{empleadoId}": { GET: { operationId: "bc790ffad62817077e33708715299048" } };
  "/api/pagos-nomina/resumen/por-metodo-pago": { GET: { operationId: "89cb37b90cc47bea60003da401921dfa" } };
  "/api/pagos-nomina/totales/por-periodo": { GET: { operationId: "e0339c9832c2900ded8f37ed0c108791" } };
  "/api/pagos-nomina/{id}/marcar-pagado": { POST: { operationId: "c164402483ed94f53a517632d5863ea9" } };
  "/api/pagos-nomina/{pagoNomina}": { GET: { operationId: "6968417165f4557fd4d1dc4e4094cc8d" }; PUT: { operationId: "894d4b05c05e3bef81827d564963ddf0" }; DELETE: { operationId: "53498d856d460d06995f3d034886b98a" } };
  "/api/pagos/resumen/por-forma-pago": { GET: { operationId: "bab16cf337df219fac4d1b00a872bca6" } };
  "/api/pagos/{pago}": { GET: { operationId: "9cdc013acc0290ab9cbca5e479ff612a" }; PUT: { operationId: "8266dd8736cdf91f60770e7390294829" }; DELETE: { operationId: "fcf0a29ee06c6b2cf363d32727708b43" } };
  "/api/periodos-nomina": { GET: { operationId: "7d41fb1941c7f142c744f8486ceb1769" }; POST: { operationId: "8f6e1dee9058307c017b64a7b9a09d6a" } };
  "/api/periodos-nomina/activos/list": { GET: { operationId: "798dae66e7f396d0dbec5332fc50caff" } };
  "/api/periodos-nomina/{id}/cerrar": { POST: { operationId: "a4875449da5984f13197f13050ee5246" } };
  "/api/periodos-nomina/{id}/procesar": { POST: { operationId: "6683f1a833ac44608d0177eda16bca10" } };
  "/api/periodos-nomina/{id}/resumen": { GET: { operationId: "2988f807046c13d4269a52a71e6e1e98" } };
  "/api/periodos-nomina/{periodoNomina}": { GET: { operationId: "b105b5ce5137b3011c8905706d6005c1" }; PUT: { operationId: "e1582b34d12407e0f9d193168265def9" }; DELETE: { operationId: "f6ba59c492a6380815713cd820fa2e14" } };
  "/api/permisos": { GET: { operationId: "a869e07035d68204df9a5bf92c58c36a" }; POST: { operationId: "61d9afd266e1cf5360cdc20aec1c19a9" } };
  "/api/permisos/grouped": { GET: { operationId: "6d374070ded68b9e1f5ddefdb6051c90" } };
  "/api/permisos/{permiso}": { GET: { operationId: "174302b3d5c31ca237e2bc3c6cfa1179" }; PUT: { operationId: "63b036a38432e636b02092839640bcd8" }; DELETE: { operationId: "98dca01a762466febaba56bfcd50702b" } };
  "/api/planillas-ccss": { GET: { operationId: "7c6f527ed83caadd9dad5919b6001064" }; POST: { operationId: "a1b557278024dadab03aa992819b6538" } };
  "/api/planillas-ccss/declaracion-d152": { GET: { operationId: "obtenerDeclaracionD152Planilla" } };
  "/api/planillas-ccss/{planillaCcss}": { GET: { operationId: "9f12b69e06c50f55266e0d4192cf89f5" }; PUT: { operationId: "995313eb7bd2b268bebad3eac4f288ce" }; DELETE: { operationId: "a174a4c36f090765093f8b34257d7693" } };
  "/api/planillas-ccss/{planillaCcss}/sicere": { GET: { operationId: "exportarPlanillaCcssSicere" } };
  "/api/presupuestos": { GET: { operationId: "7b7fa724e74bc2022a42a0605d567feb" }; POST: { operationId: "2be974a089a5517b4151ea7b9ca40c05" } };
  "/api/presupuestos/activos/list": { GET: { operationId: "37f4b3ff9252acfe544702a2945bcfa2" } };
  "/api/presupuestos/{id}/activar": { POST: { operationId: "566b750cc1b2bd16dae7ab3437783487" } };
  "/api/presupuestos/{id}/finalizar": { POST: { operationId: "0e5a0cebf01857d49973f56ba76bc888" } };
  "/api/presupuestos/{id}/resumen": { GET: { operationId: "58e0eb59a62760eda00a2a3ada9d973a" } };
  "/api/presupuestos/{presupuestoId}/detalles": { GET: { operationId: "3cf5f994114310b70aa23fd3a3f790e5" } };
  "/api/presupuestos/{presupuesto}": { GET: { operationId: "1e7b707cd11aa81249af14ce2477b466" }; PUT: { operationId: "b2362ea8808751a8951b7b938f42afa1" }; DELETE: { operationId: "0dd9b02fe41721601987160d0379c8e7" } };
  "/api/productos": { GET: { operationId: "getProductos" }; POST: { operationId: "createProducto" } };
  "/api/productos/buscar/codigo": { GET: { operationId: "buscarProductoPorCodigo" } };
  "/api/productos/{producto}": { GET: { operationId: "getProducto" }; PUT: { operationId: "updateProducto" }; DELETE: { operationId: "deleteProducto" } };
  "/api/productos/{producto}/stock": { GET: { operationId: "getProductoStock" } };
  "/api/proveedores": { GET: { operationId: "f8c0a4d984e33d6ad610397738c67d48" }; POST: { operationId: "1746766bc534c71b348231d6bb30b942" } };
  "/api/proveedores/buscar/identificacion": { GET: { operationId: "buscarProveedorPorIdentificacion" } };
  "/api/proveedores/{proveedor}": { GET: { operationId: "88bc7f562e2a4046f1f7da0d2cfd2fae" }; PUT: { operationId: "30643072b6e53931342bbb845bdeeb41" }; DELETE: { operationId: "3fa0887d3a83b5dcd3b8c8e08d8dbdc1" } };
  "/api/proveedores/{proveedor}/compras-historico": { GET: { operationId: "proveedorComprasHistorico" } };
  "/api/proveedores/{proveedor}/enriquecer-hacienda": { POST: { operationId: "enriquecerProveedorDesdeHacienda" } };
  "/api/regimenes-tributarios": { GET: { operationId: "d8cb9048359c3e9d12da074535e37bc1" }; POST: { operationId: "a616e5b4e6f73267d7b7844d4d617bf1" } };
  "/api/regimenes-tributarios/{regimenTributario}": { GET: { operationId: "07ad2affca05d3ac2023fd5dc078e7f7" }; PUT: { operationId: "9cd7962ac69705cf0ecfb1685b03f8c7" }; DELETE: { operationId: "e041b8490ea8e02b22d05976fd1d5716" } };
  "/api/reportes/financiero": { GET: { operationId: "fdd16e403ef6b5569dcefe6318786ebb" } };
  "/api/reportes/invalidar-cache": { POST: { operationId: "2d54e5a3bcdbfeb5e5eace872ce255b2" } };
  "/api/reportes/programados": { GET: { operationId: "ce5d2335bbc28706f0f8615376ad9024" }; POST: { operationId: "d9de061087503bb72fa683d4cf5cb72d" } };
  "/api/reportes/programados/{id}": { GET: { operationId: "a3d1031fae9632d8571f9c162cc49d23" }; PUT: { operationId: "914224ba715acd7ae7aaa546b41474c1" }; DELETE: { operationId: "5eb4a31492680f0063bec66495832eea" } };
  "/api/reportes/tipos": { GET: { operationId: "12c2429287b055d354f8842fd57b90c1" } };
  "/api/reporting/tributario/d104": { GET: { operationId: "generarReporteD104" } };
  "/api/reporting/tributario/d151": { GET: { operationId: "generarReporteD151" } };
  "/api/reporting/tributario/resumen-anual": { GET: { operationId: "resumenAnualTributario" } };
  "/api/reservas": { GET: { operationId: "33837c54886b82810fc08131d9ff1604" }; POST: { operationId: "4f8ab943a7a9069139860d27c20945bc" } };
  "/api/reservas/{reserva}": { GET: { operationId: "5ffdd3f744e9549ad420484917e6a95e" }; PUT: { operationId: "ac96cf0cd4aadb31107ec2a4630396d8" }; DELETE: { operationId: "b1fa9273333d25e053947ed1fac2797b" } };
  "/api/retenciones-impuesto": { GET: { operationId: "dd701ed5c6cb042eebd180ff16dc8a35" }; POST: { operationId: "ec5b709ec015f8dceda5fc8497706b8d" } };
  "/api/retenciones-impuesto/{retencionImpuesto}": { GET: { operationId: "451e157ed0967738d5c9c06c9c56214a" }; PUT: { operationId: "503ecedf0dbc3f3a9f1f017ed3dec06e" }; DELETE: { operationId: "6a5dca1de6169202566b6d72bd11fa5b" } };
  "/api/roles": { GET: { operationId: "2c3504b35e674a0c35862ee9de858f78" }; POST: { operationId: "cb0fa9068f3280a6f33b279fc8ae5c76" } };
  "/api/roles/{role}": { GET: { operationId: "85b7ac8f23a7b5765d8855c6577b22fe" }; PUT: { operationId: "775d18b230cf6c6c72b9c98933e5016a" }; DELETE: { operationId: "a02db41d48611adab5d57bda13665707" } };
  "/api/roles/{rol}/permisos": { GET: { operationId: "678f42a890e8addde4494aecc056eb7d" }; POST: { operationId: "fbf1b927ffd6203762137b49c0b0a118" } };
  "/api/roles/{rol}/permisos/{permiso}": { DELETE: { operationId: "25e99e756a5c7ed82b167a3ea94a6196" } };
  "/api/rutas": { GET: { operationId: "83013e89e17e438a4742bbc3a2faf0f1" }; POST: { operationId: "834220f862fc3f65dbcb5699ae741b21" } };
  "/api/rutas/activas/list": { GET: { operationId: "0b98a0724bebc2d5a2c0e395d0e70574" } };
  "/api/rutas/calcular-tarifa": { POST: { operationId: "88891727ee80fa516ec9fd9ad5e1cd09" } };
  "/api/rutas/{id}/auditar-tarifa-aresep": { GET: { operationId: "380eada82cd5833e900b8759150b729e" } };
  "/api/rutas/{id}/estadisticas": { GET: { operationId: "58a916ff81f613919704726c0f8e6382" } };
  "/api/rutas/{id}/estimar-combustible": { GET: { operationId: "dd34658261cf1efa49ab7c584ba1ba53" } };
  "/api/rutas/{ruta}": { GET: { operationId: "06e800462752e158cb0fdacd20d51892" }; PUT: { operationId: "e572b335558f7201f0211499db4fa878" }; DELETE: { operationId: "0b054848167d2a2d7d5c6f2c94455a04" } };
  "/api/salidas-inventario": { GET: { operationId: "dcf85693ee37c54a1af3dc0fc02bd9df" }; POST: { operationId: "08caeb43152c683b675d1cc35c354e16" } };
  "/api/salidas-inventario/almacen/{almacenId}": { GET: { operationId: "salidasInventarioPorAlmacen" } };
  "/api/salidas-inventario/cliente/{clienteId}": { GET: { operationId: "salidasInventarioPorCliente" } };
  "/api/salidas-inventario/pendientes/list": { GET: { operationId: "salidasInventarioPendientes" } };
  "/api/salidas-inventario/resumen/por-tipo": { GET: { operationId: "salidasInventarioResumenPorTipo" } };
  "/api/salidas-inventario/{id}/cancelar": { POST: { operationId: "cancelarSalidaInventario" } };
  "/api/salidas-inventario/{id}/procesar": { POST: { operationId: "1bab811f876c931cfa9ec4de2d4400ca" } };
  "/api/salidas-inventario/{salidaId}/detalles": { GET: { operationId: "1f5423b52c38c59a640bebdf9aca2de6" } };
  "/api/salidas-inventario/{salidas_inventario}": { GET: { operationId: "df5f4223be92840745dfa2a3b80b028f" }; PUT: { operationId: "c61edca4d3e85a003b6aca98a26a341f" }; DELETE: { operationId: "57880f2060a15a98c3a785c465960e47" } };
  "/api/sessions": { GET: { operationId: "listOwnSessions" }; DELETE: { operationId: "revokeOtherOwnSessions" } };
  "/api/sessions/{id}": { DELETE: { operationId: "revokeOwnSession" } };
  "/api/sucursales": { GET: { operationId: "a201ddde2bc11ea5d3a36d8c5b399074" }; POST: { operationId: "ba55df2d172c227845f0c4a3830328e1" } };
  "/api/sucursales/{sucursal}": { GET: { operationId: "7028344cfbfef043bc0379dcf7e92f9e" }; PUT: { operationId: "a7eb0902bfb41166530d61883a884a17" }; DELETE: { operationId: "55806efb57941d0661ebb8a9a59c1207" } };
  "/api/tasas-impuesto": { GET: { operationId: "8ed27b19a0689b2773e276c6e3056629" }; POST: { operationId: "73f22681429daf895eafca20f00756c7" } };
  "/api/tasas-impuesto/{tasaImpuesto}": { GET: { operationId: "a63001efdf6fb223250e1acdaea90c04" }; PUT: { operationId: "7c31e111e0041cb284870503985b4ea2" }; DELETE: { operationId: "8e1038e91c2b36ea2416ca4063469b90" } };
  "/api/tipos-cambio-historial": { GET: { operationId: "b5f130bc835f7e877e57d9f3452efaa6" }; POST: { operationId: "435d0c65be3dae582c1e01caa94bcf13" } };
  "/api/tipos-cambio-historial/{tipoCambioHistorial}": { GET: { operationId: "9a3166071c47e874b8aa692e18593de1" }; PUT: { operationId: "d637f6eb074dbb980a9d57dc48d4f68b" }; DELETE: { operationId: "1b680d913fc8bc519a7c9b719094369b" } };
  "/api/tipos-cambio/convertir": { POST: { operationId: "convertirMonedaTipoCambio" } };
  "/api/tipos-cambio/fecha/{fecha}": { GET: { operationId: "aed88ee0c4ba865f22fc110da79d77f9" } };
  "/api/tipos-cambio/moneda": { GET: { operationId: "tipoCambioPorMoneda" } };
  "/api/tipos-cambio/tendencia": { GET: { operationId: "tipoCambioTendencia" } };
  "/api/tipos-cambio/vigente": { GET: { operationId: "tipoCambioVigente" } };
  "/api/tipos-clientes": { GET: { operationId: "db7fbf234fcc5d63fad14d9dc14588fd" }; POST: { operationId: "f33ebfd1f8adb05b9ed4608ca800c289" } };
  "/api/tipos-clientes/{tipoCliente}": { GET: { operationId: "68446412419520de16b244fd1a115447" }; PUT: { operationId: "c42c4f3612395e9e1e6ee905ac55d4b1" }; DELETE: { operationId: "63f2cf65221ee510ce3e9e32c5c64745" } };
  "/api/tipos-comprobantes-fe": { GET: { operationId: "feb9751d1766b99054dba0e3f783185b" }; POST: { operationId: "2a1ae3d27ed158f901155d7161ed833d" } };
  "/api/tipos-comprobantes-fe/{tipoComprobanteFe}": { GET: { operationId: "6e0afff38ee2823c7f815c53ba107da3" }; PUT: { operationId: "4e3f1aa26ae0ea3a818957779ccc3869" }; DELETE: { operationId: "dca48050273edb15590ba4e33c8970ae" } };
  "/api/tipos-cuentas": { GET: { operationId: "09cead4f5985fad0ab881f10efb84a53" }; POST: { operationId: "dd37b8fc289c4b2e45c06a3be54d43ca" } };
  "/api/tipos-cuentas/activos/list": { GET: { operationId: "adb4cc33e84cdbb14bb5e1b9ea67d15c" } };
  "/api/tipos-cuentas/naturaleza/{naturaleza}": { GET: { operationId: "e831509598d64b0e9d0c07415847cdaa" } };
  "/api/tipos-cuentas/{tipos_cuenta}": { GET: { operationId: "316be490065bffaa92d4391ac89dde0e" }; PUT: { operationId: "e9200368918ac6badd6cffdaf666f606" }; DELETE: { operationId: "b5ea44c00f9ee7786165fa1a47e88928" } };
  "/api/tipos-impuesto": { GET: { operationId: "7dad650ea0126af07a4570769fef1e14" }; POST: { operationId: "42b81456ff56e8990b0ee8c9c9e51953" } };
  "/api/tipos-impuesto/activos/list": { GET: { operationId: "2f9b281023a09219aec9fee778f2a144" } };
  "/api/tipos-impuesto/{tipoImpuesto}": { GET: { operationId: "0d7a9952e1956386baf19fec622ad55e" }; PUT: { operationId: "853a21cf810c57ed7a7c590a90256a59" }; DELETE: { operationId: "a9934bc31a9c68fe9ef4e4189d003e7d" } };
  "/api/tiquetes-detalle": { GET: { operationId: "7c973b03531dc777574a66f2e2658281" }; POST: { operationId: "9eac33485e7245191ac5c5ee24dc16fa" } };
  "/api/tiquetes-detalle/horario-ruta/{horarioRutaId}": { GET: { operationId: "8616ecf81ad2b3ef33dac6d2856ab01d" } };
  "/api/tiquetes-detalle/mapa-asientos/{horarioRutaId}": { GET: { operationId: "f9007a113f475d5e5dacee75bb8e4c0f" } };
  "/api/tiquetes-detalle/{id}": { GET: { operationId: "1c8323241204f0385a51def43b4fff15" }; PUT: { operationId: "f28aa9b6b663a15cbe759c06ac042289" } };
  "/api/tiquetes-detalle/{id}/cancelar": { POST: { operationId: "03494e4ac738b9600a4de60548a48743" } };
  "/api/tiquetes-detalle/{id}/marcar-usado": { POST: { operationId: "a106a5aaabc0cbb5c13c964fbafc28fd" } };
  "/api/unidades-medida": { GET: { operationId: "e20f8316093e9461c8753d49d2645106" }; POST: { operationId: "8527622cf153c406ff0c90e05531a3fe" } };
  "/api/unidades-medida/{unidadMedida}": { GET: { operationId: "dcd1755270ebd4f4b09155eca8be1c7c" }; PUT: { operationId: "4a18cd6e6904d7ba025636e43d2b49e9" }; DELETE: { operationId: "ebb8bd55e79b3fdd9d894c9aefdd24c3" } };
  "/api/url-shortener": { GET: { operationId: "857bb524411f0e7d83186b79af17d4d2" }; POST: { operationId: "cef76da136746997e95615bb37259aea" } };
  "/api/url-shortener/{id}": { GET: { operationId: "056232d2a803fc2e509448a2e81c9812" }; PUT: { operationId: "b7658511c3c335d3565d94543d45c9b7" }; DELETE: { operationId: "3d8e3f59ab92db534a2578eecce5f205" } };
  "/api/url-shortener/{id}/stats": { GET: { operationId: "df19b49ae2f92d414ea49118e283d722" } };
  "/api/user/permissions": { GET: { operationId: "getCurrentUserPermissions" } };
  "/api/usuarios": { GET: { operationId: "373c9447add1a86cd3e9bfb093661096" }; POST: { operationId: "ac49f7740fabffec3699528523854958" } };
  "/api/usuarios/{usuario}": { GET: { operationId: "d4f04bb8145734e249c7084406bc233a" }; PUT: { operationId: "c11d43db089183445766c4d032814fe5" }; DELETE: { operationId: "c23eb2fcbd844d0201e85bd3614ac291" } };
  "/api/usuarios/{usuario}/cambiar-password": { POST: { operationId: "14ad8903f1b4be0c524dbfe2c92d442a" } };
  "/api/usuarios/{usuario}/roles": { GET: { operationId: "cdd13a9aa431b279df196cd1de34a226" }; POST: { operationId: "c5107e27a0d8e8fc12d445899932e0fe" } };
  "/api/usuarios/{usuario}/roles/{rol}": { DELETE: { operationId: "46d5a6355323c1269012a011763b43ea" } };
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
  "/api/v5/b2b/clientes": { GET: { operationId: "b2bListClientes" }; POST: { operationId: "b2bStoreCliente" } };
  "/api/v5/b2b/comprobantes": { GET: { operationId: "b2bListComprobantes" }; POST: { operationId: "b2bStoreComprobante" } };
  "/api/v5/b2b/comprobantes/{id}/estado": { GET: { operationId: "b2bGetComprobanteEstado" } };
  "/api/v5/b2b/pagos": { POST: { operationId: "b2bStorePago" } };
  "/api/v5/b2b/productos": { GET: { operationId: "b2bListProductos" } };
  "/api/v5/b2b/ventas": { GET: { operationId: "b2bListVentas" }; POST: { operationId: "b2bStoreVenta" } };
  "/api/v5/billing/card": { GET: { operationId: "getTenantBillingCard" }; POST: { operationId: "saveTenantBillingCard" }; DELETE: { operationId: "deleteTenantBillingCard" } };
  "/api/v5/billing/stripe-webhook": { POST: { operationId: "handleStripeWebhook" } };
  "/api/v5/billing/subscription/upgrade": { POST: { operationId: "upgradeTenantSubscription" } };
  "/api/v5/platform/activity": { GET: { operationId: "platformListActivity" } };
  "/api/v5/platform/users": { GET: { operationId: "platformListUsers" } };
  "/api/v5/platform/users/{tenantId}/override": { POST: { operationId: "platformOverrideTenantPlan" } };
  "/api/v5/tenant/api-keys": { GET: { operationId: "listTenantApiKeys" }; POST: { operationId: "storeTenantApiKey" } };
  "/api/v5/tenant/api-keys/scopes": { GET: { operationId: "listTenantApiKeyScopes" } };
  "/api/v5/tenant/api-keys/{id}/revoke": { POST: { operationId: "revokeTenantApiKey" } };
  "/api/v5/tenant/api-keys/{id}/rotate": { POST: { operationId: "rotateTenantApiKey" } };
  "/api/v5/tenant/branding": { GET: { operationId: "portalGetTenantBranding" }; POST: { operationId: "portalUpdateTenantBranding" } };
  "/api/v5/tenant/domains": { GET: { operationId: "portalListTenantDomains" }; POST: { operationId: "portalStoreTenantDomain" } };
  "/api/v5/tenant/domains/{domain}/verify": { POST: { operationId: "portalVerifyTenantDomain" } };
  "/api/v5/tenant/domains/{id}": { DELETE: { operationId: "portalDeleteTenantDomain" } };
  "/api/v5/tenant/invoices": { GET: { operationId: "portalListTenantInvoices" } };
  "/api/v5/tenant/payment-methods": { GET: { operationId: "listTenantPaymentMethods" }; POST: { operationId: "saveTenantPaymentMethod" } };
  "/api/v5/tenant/security-logs": { GET: { operationId: "portalListSecurityLogs" } };
  "/api/v5/tenant/security/mfa-confirm": { POST: { operationId: "mfaConfirm" } };
  "/api/v5/tenant/security/mfa-disable": { POST: { operationId: "mfaDisable" } };
  "/api/v5/tenant/security/mfa-setup": { POST: { operationId: "mfaSetup" } };
  "/api/v5/tenant/security/passkeys": { GET: { operationId: "listUserPasskeys" } };
  "/api/v5/tenant/security/passkeys/register/options": { POST: { operationId: "passkeyRegisterOptions" } };
  "/api/v5/tenant/security/passkeys/register/verify": { POST: { operationId: "passkeyRegisterVerify" } };
  "/api/v5/tenant/security/passkeys/{id}": { DELETE: { operationId: "deleteUserPasskey" } };
  "/api/v5/tenant/security/step-up/passkey-options": { POST: { operationId: "stepUpPasskeyOptions" } };
  "/api/v5/tenant/security/step-up/status": { GET: { operationId: "stepUpStatus" } };
  "/api/v5/tenant/security/step-up/verify": { POST: { operationId: "stepUpVerify" } };
  "/api/v5/tenant/sessions": { GET: { operationId: "portalListTenantSessions" } };
  "/api/v5/tenant/sessions/{id}/revoke": { POST: { operationId: "portalRevokeTenantSession" } };
  "/api/v5/tenant/webhooks": { GET: { operationId: "portalListTenantWebhooks" }; POST: { operationId: "portalCreateTenantWebhook" } };
  "/api/v5/tenant/webhooks/{id}": { PUT: { operationId: "portalUpdateTenantWebhook" }; DELETE: { operationId: "portalDeleteTenantWebhook" } };
  "/api/v5/tenant/webhooks/{id}/test": { POST: { operationId: "portalTestTenantWebhook" } };
  "/api/v5/user/preferences": { GET: { operationId: "getUserPreferences" }; POST: { operationId: "updateUserPreferences" } };
  "/api/v5/user/profile": { GET: { operationId: "getTenantProfile" } };
  "/api/ventas": { GET: { operationId: "03434eeccfa8b0fa5fba075e38211d82" }; POST: { operationId: "da4308a086d8e9072b3661a5db17f72d" } };
  "/api/ventas/reportes/pdf": { POST: { operationId: "generateVentasPdfReport" } };
  "/api/ventas/{venta}": { GET: { operationId: "168d4fbbd886dffe84bd0f80ef5f8046" }; PUT: { operationId: "676e6a381c5493b62fe0be792a1103c3" }; DELETE: { operationId: "bd4b949b15c30a127f287d778d1fc089" } };
  "/api/webhooks": { GET: { operationId: "5ab6d9beb08c23bff63c3cd2edf54dc2" }; POST: { operationId: "424e094ce4eabc47c1da9889224beef5" } };
  "/api/webhooks/eventos-disponibles": { GET: { operationId: "72873d0d2951f7539ecb36e72d0efa61" } };
  "/api/webhooks/outbox/dead-letters": { GET: { operationId: "listOutboxDeadLetters" } };
  "/api/webhooks/outbox/{id}/retry": { POST: { operationId: "retryOutboxDeadLetter" } };
  "/api/webhooks/{webhook}": { GET: { operationId: "28269c2570258eb01873fc1f4b96545a" }; PUT: { operationId: "144733712ada9312f5624c1563a92c31" }; DELETE: { operationId: "a1ac143728655f7419224259c78e299d" } };
  "/api/webhooks/{webhook}/logs": { GET: { operationId: "fe26258aefb459b11fe8d2246aaa36eb" } };
  "/api/webhooks/{webhook}/reactivar": { POST: { operationId: "reactivateWebhook" } };
  "/api/webhooks/{webhook}/regenerar-secret": { POST: { operationId: "10483067b19f1b0d8e673b70cc74fa9e" } };
  "/api/webhooks/{webhook}/test": { POST: { operationId: "dd3642267cc141f5477f936f3435627c" } };
  "/api/zonas-geograficas": { GET: { operationId: "b50adc3c7750f96f5f6a07450c7eb4a7" }; POST: { operationId: "7a6579c2b5a024e019aad95dd23fd716" } };
  "/api/zonas-geograficas/{zonaGeografica}": { GET: { operationId: "a98db01f677ad4bec551e582d93b8676" }; PUT: { operationId: "2e7f27ddf9a6b8e7682dc044f219b998" }; DELETE: { operationId: "b6f234a51a52619033722ae099ffe494" } };
}

export type SenselabApiPath = keyof SenselabApiPaths;
