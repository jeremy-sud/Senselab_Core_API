<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermisosSeeder extends Seeder
{
    /**
     * Cantidad total de permisos sembrados (90 módulos × 4 CRUD + 31 permisos especiales/compliance).
     */
    public const TOTAL_PERMISOS = 391;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $modulos = [
            // Core y Multi-Tenancy
            'empresas' => 'Empresas',
            'sucursales' => 'Sucursales',
            'usuarios' => 'Usuarios',
            'roles' => 'Roles y Permisos',
            'permisos' => 'Permisos',
            'configuracion' => 'Configuración',
            'configuraciones' => 'Configuraciones',
            'archivos' => 'Archivos',
            'auditoria_actividades' => 'Auditoría de Actividades',
            'log_acceso_sistema' => 'Logs de Acceso al Sistema',
            'notificaciones' => 'Notificaciones',
            'sesiones_usuarios' => 'Sesiones de Usuarios',
            'url_shortener' => 'Acortador de URLs',
            'webhooks' => 'Webhooks',

            // Comercial, Inventario y Catálogos
            'productos' => 'Productos',
            'categorias_producto' => 'Categorías de Producto',
            'marca' => 'Marcas',
            'unidad_medida' => 'Unidades de Medida',
            'almacenes' => 'Almacenes',
            'inventario' => 'Inventario',
            'entrada_inventario' => 'Entradas de Inventario',
            'detalle_entrada_inventario' => 'Detalle de Entradas de Inventario',
            'salida_inventario' => 'Salidas de Inventario',
            'detalle_salida_inventario' => 'Detalle de Salidas de Inventario',
            'catalogos' => 'Catálogos',
            'cabys' => 'Catálogo CAByS',
            'etiquetas' => 'Etiquetas',
            'codigo_actividad_economica' => 'Códigos de Actividad Económica',
            'regimenes_tributarios' => 'Regímenes Tributarios',
            'tipo_impuesto' => 'Tipos de Impuesto',
            'tasa_impuesto' => 'Tasas de Impuesto',
            'forma_pago' => 'Formas de Pago',
            'tipos-clientes' => 'Tipos de Cliente',
            'zona-geografica' => 'Zonas Geográficas',

            // Ventas, Clientes, Compras y Proveedores
            'clientes' => 'Clientes',
            'ventas' => 'Ventas',
            'detalle_ventas' => 'Detalle de Ventas',
            'proveedores' => 'Proveedores',
            'compras' => 'Compras',
            'ordenes_compra' => 'Órdenes de Compra',
            'detalle_ordenes_compra' => 'Detalle de Órdenes de Compra',
            'reservas' => 'Reservas',

            // Contabilidad, Bancos y Finanzas
            'contabilidad' => 'Contabilidad',
            'asientos_contables' => 'Asientos Contables',
            'detalle_asiento' => 'Detalle de Asientos',
            'cuenta_contable' => 'Cuenta Contable',
            'cuentas_contables' => 'Cuentas Contables',
            'tipo_cuenta' => 'Tipos de Cuenta',
            'cuentas_bancarias' => 'Cuentas Bancarias',
            'movimientos_bancarios' => 'Movimientos Bancarios',
            'cajas' => 'Cajas',
            'caja_chica' => 'Caja Chica',
            'cajas_chicas' => 'Cajas Chicas',
            'movimientos_caja_chica' => 'Movimientos de Caja Chica',
            'cuentas_cobrar' => 'Cuentas por Cobrar',
            'cuentas_por_cobrar' => 'Cuentas por Cobrar (Módulo)',
            'pagos_cuentas_cobrar' => 'Pagos de Cuentas por Cobrar',
            'cuentas_pagar' => 'Cuentas por Pagar',
            'cuentas_por_pagar' => 'Cuentas por Pagar (Módulo)',
            'pagos_cuentas_pagar' => 'Pagos de Cuentas por Pagar',
            'pago' => 'Pagos',
            'tipos_cambio' => 'Tipos de Cambio',
            'presupuesto' => 'Presupuestos',
            'detalle_presupuesto' => 'Detalle de Presupuestos',
            'retenciones_impuestos' => 'Retenciones de Impuestos',
            'declaraciones_tributarias' => 'Declaraciones Tributarias',
            'reportes' => 'Reportes',

            // Facturación Electrónica (Hacienda v4.4)
            'facturacion' => 'Facturación Electrónica',
            'facturacion_electronica' => 'Facturación Electrónica (FE)',
            'hacienda' => 'Hacienda',
            'consecutivos_fe' => 'Consecutivos FE',
            'tipo_comprobante_fe' => 'Tipos de Comprobante FE',
            'comprobante_recibido_electronico' => 'Comprobantes Recibidos Electrónicos',
            'mensaje_hacienda' => 'Mensajes de Hacienda',

            // Nómina y Recursos Humanos
            'nomina' => 'Nómina',
            'nomina_empleados' => 'Nómina de Empleados',
            'empleados' => 'Empleados',
            'cargo' => 'Cargos',
            'pago_nomina' => 'Pagos de Nómina',
            'periodo_nomina' => 'Períodos de Nómina',
            'planilla_ccss' => 'Planilla CCSS',
            'deduccion_legal' => 'Deducciones Legales',

            // Transporte y Flotilla
            'buses' => 'Buses',
            'bus_unidad' => 'Unidades de Bus',
            'modelo_bus' => 'Modelos de Bus',
            'ruta' => 'Ruta',
            'rutas' => 'Rutas',
            'horario_ruta' => 'Horarios de Ruta',
            'tiquete_detalle' => 'Tiquetes de Transporte',

            // Inteligencia Artificial (SEC-13)
            'ia' => 'Inteligencia Artificial',
        ];

        $acciones = ['ver', 'crear', 'editar', 'eliminar'];

        foreach ($modulos as $moduloSlug => $moduloNombre) {
            foreach ($acciones as $accion) {
                $permiso = [
                    'nombre' => ucfirst($accion) . ' ' . $moduloNombre,
                    'slug' => $accion . '-' . $moduloSlug,
                    'descripcion' => 'Permiso para ' . $accion . ' ' . strtolower($moduloNombre),
                    'modulo' => $moduloNombre,
                    'activo' => true,
                    'eliminado' => false,
                ];

                DB::table('permisos')->updateOrInsert(
                    ['slug' => $permiso['slug']],
                    $permiso
                );
            }
        }

        // Permisos especiales y de middleware de rutas (compatibilidad dot-notation)
        $permisosEspeciales = [
            ['slug' => 'asientos_contables.crear', 'nombre' => 'Crear Asientos Contables (Ruta)', 'modulo' => 'Contabilidad'],
            ['slug' => 'asientos_contables.actualizar', 'nombre' => 'Actualizar Asientos Contables (Ruta)', 'modulo' => 'Contabilidad'],
            ['slug' => 'asientos_contables.eliminar', 'nombre' => 'Eliminar Asientos Contables (Ruta)', 'modulo' => 'Contabilidad'],
            ['slug' => 'cuentas_contables.crear', 'nombre' => 'Crear Cuentas Contables (Ruta)', 'modulo' => 'Contabilidad'],
            ['slug' => 'cuentas_contables.actualizar', 'nombre' => 'Actualizar Cuentas Contables (Ruta)', 'modulo' => 'Contabilidad'],
            ['slug' => 'cuentas_contables.eliminar', 'nombre' => 'Eliminar Cuentas Contables (Ruta)', 'modulo' => 'Contabilidad'],
            ['slug' => 'facturacion_electronica.crear', 'nombre' => 'Crear Facturación Electrónica (Ruta)', 'modulo' => 'Facturación Electrónica'],
            ['slug' => 'facturacion_electronica.actualizar', 'nombre' => 'Actualizar Facturación Electrónica (Ruta)', 'modulo' => 'Facturación Electrónica'],
            ['slug' => 'facturacion_electronica.eliminar', 'nombre' => 'Eliminar Facturación Electrónica (Ruta)', 'modulo' => 'Facturación Electrónica'],
            ['slug' => 'nomina.crear', 'nombre' => 'Crear Nómina (Ruta)', 'modulo' => 'Nómina'],
            ['slug' => 'nomina.actualizar', 'nombre' => 'Actualizar Nómina (Ruta)', 'modulo' => 'Nómina'],
            ['slug' => 'nomina.eliminar', 'nombre' => 'Eliminar Nómina (Ruta)', 'modulo' => 'Nómina'],
            ['slug' => 'buses.crear', 'nombre' => 'Crear Buses (Ruta)', 'modulo' => 'Buses'],
            ['slug' => 'buses.actualizar', 'nombre' => 'Actualizar Buses (Ruta)', 'modulo' => 'Buses'],
            ['slug' => 'buses.eliminar', 'nombre' => 'Eliminar Buses (Ruta)', 'modulo' => 'Buses'],
            ['slug' => 'rutas.crear', 'nombre' => 'Crear Rutas (Ruta)', 'modulo' => 'Rutas'],
            ['slug' => 'rutas.actualizar', 'nombre' => 'Actualizar Rutas (Ruta)', 'modulo' => 'Rutas'],
            ['slug' => 'rutas.eliminar', 'nombre' => 'Eliminar Rutas (Ruta)', 'modulo' => 'Rutas'],
            ['slug' => 'archivos.descargar', 'nombre' => 'Descargar Archivos', 'modulo' => 'Archivos'],
            ['slug' => 'auditoria_actividades.exportar', 'nombre' => 'Exportar Auditoría de Actividades', 'modulo' => 'Auditoría de Actividades'],
            ['slug' => 'auditoria_actividades.estadisticas', 'nombre' => 'Ver Estadísticas de Auditoría', 'modulo' => 'Auditoría de Actividades'],
            ['slug' => 'consecutivos_fe.siguiente', 'nombre' => 'Obtener Siguiente Consecutivo FE', 'modulo' => 'Consecutivos FE'],
            // Permisos de Compliance, GDPR y Diagnóstico de Plataforma (FASE 54 — SEC-18/SEC-20)
            ['slug' => 'ver-compliance', 'nombre' => 'Ver Panel de Compliance', 'modulo' => 'Compliance'],
            ['slug' => 'aprobar-gdpr', 'nombre' => 'Aprobar Solicitudes GDPR', 'modulo' => 'Compliance'],
            ['slug' => 'rechazar-gdpr', 'nombre' => 'Rechazar Solicitudes GDPR', 'modulo' => 'Compliance'],
            ['slug' => 'ver-gdpr-estadisticas', 'nombre' => 'Ver Estadísticas GDPR', 'modulo' => 'Compliance'],
            ['slug' => 'ver-audit-logs', 'nombre' => 'Ver Logs de Auditoría Compliance', 'modulo' => 'Compliance'],
            ['slug' => 'ver-retencion', 'nombre' => 'Ver Políticas de Retención', 'modulo' => 'Compliance'],
            ['slug' => 'ejecutar-retencion', 'nombre' => 'Ejecutar Políticas de Retención', 'modulo' => 'Compliance'],
            ['slug' => 'ver-reportes-compliance', 'nombre' => 'Ver Reportes de Compliance GDPR', 'modulo' => 'Compliance'],
            ['slug' => 'ver-sistema-detalles', 'nombre' => 'Ver Detalles Internos del Sistema', 'modulo' => 'Sistema'],
        ];

        foreach ($permisosEspeciales as $extra) {
            DB::table('permisos')->updateOrInsert(
                ['slug' => $extra['slug']],
                [
                    'nombre' => $extra['nombre'],
                    'slug' => $extra['slug'],
                    'descripcion' => $extra['nombre'],
                    'modulo' => $extra['modulo'],
                    'activo' => true,
                    'eliminado' => false,
                ]
            );
        }

        if ($this->command) {
            $this->command->info('✓ Permisos cargados exitosamente (' . self::TOTAL_PERMISOS . ' permisos RBAC).');
        }
    }
}
