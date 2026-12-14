<?php

/**
 * Rutas de Configuración y Utilidades del Sistema
 * - Configuraciones, Cajas, Caja Chica, Cuentas Bancarias, Retenciones
 * 
 * @package routes/api
 */

use App\Http\Controllers\API\AuditoriaActividadController;
use App\Http\Controllers\API\ConfiguracionController;
use App\Http\Controllers\API\CajaController;
use App\Http\Controllers\API\CajaChicaController;
use App\Http\Controllers\API\MovimientoCajaChicaController;
use App\Http\Controllers\API\CuentaBancariaController;
use App\Http\Controllers\API\MovimientoBancarioController;
use App\Http\Controllers\API\NotificacionController;
use App\Http\Controllers\API\RetencionImpuestoController;
use App\Http\Controllers\API\DeclaracionTributariaController;
use App\Http\Controllers\API\LogAccesoSistemaController;
use App\Http\Controllers\API\ArchivoController;
use App\Http\Controllers\API\UrlShortenerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Configuración del Sistema
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // CONFIGURACIONES DEL SISTEMA (rutas estáticas ANTES de {configuracion})
    // ------------------------------------------------------------------------
    Route::get('/configuraciones', [ConfiguracionController::class, 'index'])
        ->middleware('permission:ver-configuraciones');
    Route::post('/configuraciones', [ConfiguracionController::class, 'store'])
        ->middleware('permission:crear-configuraciones');
    Route::get('/configuraciones/clave/{clave}', [ConfiguracionController::class, 'porClave'])
        ->middleware('permission:ver-configuraciones');
    Route::get('/configuraciones/valor/{clave}', [ConfiguracionController::class, 'obtenerValor'])
        ->middleware('permission:ver-configuraciones');
    Route::put('/configuraciones/actualizar-multiples', [ConfiguracionController::class, 'actualizarMultiples'])
        ->middleware('permission:editar-configuraciones');
    Route::get('/configuraciones/{configuracion}', [ConfiguracionController::class, 'show'])
        ->middleware('permission:ver-configuraciones');
    Route::put('/configuraciones/{configuracion}', [ConfiguracionController::class, 'update'])
        ->middleware('permission:editar-configuraciones');
    Route::patch('/configuraciones/{configuracion}', [ConfiguracionController::class, 'update'])
        ->middleware('permission:editar-configuraciones');
    Route::delete('/configuraciones/{configuracion}', [ConfiguracionController::class, 'destroy'])
        ->middleware('permission:eliminar-configuraciones');

    // ------------------------------------------------------------------------
    // CAJAS REGISTRADORAS
    // ------------------------------------------------------------------------
    Route::get('/cajas', [CajaController::class, 'index'])
        ->middleware('permission:ver-cajas');
    Route::post('/cajas', [CajaController::class, 'store'])
        ->middleware('permission:crear-cajas');
    Route::get('/cajas/{caja}', [CajaController::class, 'show'])
        ->middleware('permission:ver-cajas');
    Route::put('/cajas/{caja}', [CajaController::class, 'update'])
        ->middleware('permission:editar-cajas');
    Route::patch('/cajas/{caja}', [CajaController::class, 'update'])
        ->middleware('permission:editar-cajas');
    Route::delete('/cajas/{caja}', [CajaController::class, 'destroy'])
        ->middleware('permission:eliminar-cajas');
    Route::get('/cajas/sucursal/{sucursalId}', [CajaController::class, 'porSucursal'])
        ->middleware('permission:ver-cajas');
    Route::get('/cajas/activas/list', [CajaController::class, 'activas'])
        ->middleware('permission:ver-cajas');
    Route::post('/cajas/{caja}/toggle-activo', [CajaController::class, 'toggleActivo'])
        ->middleware('permission:editar-cajas');

    // ------------------------------------------------------------------------
    // CAJA CHICA (FONDO DE CAJA MENOR)
    // ------------------------------------------------------------------------
    Route::get('/caja-chica', [CajaChicaController::class, 'index'])
        ->middleware('permission:ver-caja_chica');
    Route::post('/caja-chica', [CajaChicaController::class, 'store'])
        ->middleware('permission:crear-caja_chica');
    Route::get('/caja-chica/{cajaChica}', [CajaChicaController::class, 'show'])
        ->middleware('permission:ver-caja_chica');
    Route::put('/caja-chica/{cajaChica}', [CajaChicaController::class, 'update'])
        ->middleware('permission:editar-caja_chica');
    Route::patch('/caja-chica/{cajaChica}', [CajaChicaController::class, 'update'])
        ->middleware('permission:editar-caja_chica');
    Route::delete('/caja-chica/{cajaChica}', [CajaChicaController::class, 'destroy'])
        ->middleware('permission:eliminar-caja_chica');
    Route::get('/caja-chica/abiertas/list', [CajaChicaController::class, 'abiertas'])
        ->middleware('permission:ver-caja_chica');
    Route::get('/caja-chica/responsable/{responsableId}', [CajaChicaController::class, 'porResponsable'])
        ->middleware('permission:ver-caja_chica');
    Route::post('/caja-chica/{cajaChica}/cerrar', [CajaChicaController::class, 'cerrar'])
        ->middleware('permission:editar-caja_chica');
    Route::post('/caja-chica/{cajaChica}/liquidar', [CajaChicaController::class, 'liquidar'])
        ->middleware('permission:editar-caja_chica');
    Route::post('/caja-chica/{cajaChica}/reabrir', [CajaChicaController::class, 'reabrir'])
        ->middleware('permission:editar-caja_chica');
    Route::get('/caja-chica/resumen/por-estado', [CajaChicaController::class, 'resumenPorEstado'])
        ->middleware('permission:ver-caja_chica');

    // Movimientos de Caja Chica
    Route::get('/movimientos-caja-chica', [MovimientoCajaChicaController::class, 'index'])
        ->middleware('permission:ver-caja_chica');
    Route::post('/movimientos-caja-chica', [MovimientoCajaChicaController::class, 'store'])
        ->middleware('permission:crear-caja_chica');
    Route::get('/movimientos-caja-chica/{movimientoCajaChica}', [MovimientoCajaChicaController::class, 'show'])
        ->middleware('permission:ver-caja_chica');
    Route::put('/movimientos-caja-chica/{movimientoCajaChica}', [MovimientoCajaChicaController::class, 'update'])
        ->middleware('permission:editar-caja_chica');
    Route::patch('/movimientos-caja-chica/{movimientoCajaChica}', [MovimientoCajaChicaController::class, 'update'])
        ->middleware('permission:editar-caja_chica');
    Route::delete('/movimientos-caja-chica/{movimientoCajaChica}', [MovimientoCajaChicaController::class, 'destroy'])
        ->middleware('permission:eliminar-caja_chica');
    Route::get('/movimientos-caja-chica/caja/{cajaChicaId}', [MovimientoCajaChicaController::class, 'porCaja'])
        ->middleware('permission:ver-caja_chica');
    Route::get('/movimientos-caja-chica/tipo/{tipo}', [MovimientoCajaChicaController::class, 'porTipo'])
        ->middleware('permission:ver-caja_chica');
    Route::get('/movimientos-caja-chica/resumen/totales', [MovimientoCajaChicaController::class, 'totalPorTipo'])
        ->middleware('permission:ver-caja_chica');

    // ------------------------------------------------------------------------
    // CUENTAS BANCARIAS Y MOVIMIENTOS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/cuentas-bancarias', [CuentaBancariaController::class, 'index'])
        ->middleware('permission:ver-cuentas_bancarias');
    Route::post('/cuentas-bancarias', [CuentaBancariaController::class, 'store'])
        ->middleware('permission:crear-cuentas_bancarias');
    Route::get('/cuentas-bancarias/{cuentaBancaria}', [CuentaBancariaController::class, 'show'])
        ->middleware('permission:ver-cuentas_bancarias');
    Route::put('/cuentas-bancarias/{cuentaBancaria}', [CuentaBancariaController::class, 'update'])
        ->middleware('permission:editar-cuentas_bancarias');
    Route::patch('/cuentas-bancarias/{cuentaBancaria}', [CuentaBancariaController::class, 'update'])
        ->middleware('permission:editar-cuentas_bancarias');
    Route::delete('/cuentas-bancarias/{cuentaBancaria}', [CuentaBancariaController::class, 'destroy'])
        ->middleware('permission:eliminar-cuentas_bancarias');

    // Movimientos Bancarios - Rate limiting en operaciones de escritura (60/min)
    Route::get('movimientos-bancarios', [MovimientoBancarioController::class, 'index'])
        ->middleware('permission:ver-movimientos_bancarios');
    Route::post('movimientos-bancarios', [MovimientoBancarioController::class, 'store'])
        ->middleware(['permission:crear-movimientos_bancarios', 'throttle:60,1']);
    Route::get('movimientos-bancarios/{movimientoBancario}', [MovimientoBancarioController::class, 'show'])
        ->middleware('permission:ver-movimientos_bancarios');
    Route::put('movimientos-bancarios/{movimientoBancario}', [MovimientoBancarioController::class, 'update'])
        ->middleware(['permission:editar-movimientos_bancarios', 'throttle:60,1']);
    Route::patch('movimientos-bancarios/{movimientoBancario}', [MovimientoBancarioController::class, 'update'])
        ->middleware(['permission:editar-movimientos_bancarios', 'throttle:60,1']);
    Route::delete('movimientos-bancarios/{movimientoBancario}', [MovimientoBancarioController::class, 'destroy'])
        ->middleware(['permission:eliminar-movimientos_bancarios', 'throttle:60,1']);

    // ------------------------------------------------------------------------
    // RETENCIONES Y DECLARACIONES TRIBUTARIAS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/retenciones-impuesto', [RetencionImpuestoController::class, 'index'])
        ->middleware('permission:ver-retenciones_impuestos');
    Route::post('/retenciones-impuesto', [RetencionImpuestoController::class, 'store'])
        ->middleware('permission:crear-retenciones_impuestos');
    Route::get('/retenciones-impuesto/{retencionImpuesto}', [RetencionImpuestoController::class, 'show'])
        ->middleware('permission:ver-retenciones_impuestos');
    Route::put('/retenciones-impuesto/{retencionImpuesto}', [RetencionImpuestoController::class, 'update'])
        ->middleware('permission:editar-retenciones_impuestos');
    Route::patch('/retenciones-impuesto/{retencionImpuesto}', [RetencionImpuestoController::class, 'update'])
        ->middleware('permission:editar-retenciones_impuestos');
    Route::delete('/retenciones-impuesto/{retencionImpuesto}', [RetencionImpuestoController::class, 'destroy'])
        ->middleware('permission:eliminar-retenciones_impuestos');

    Route::get('/declaraciones-tributarias', [DeclaracionTributariaController::class, 'index'])
        ->middleware('permission:ver-declaraciones_tributarias');
    Route::post('/declaraciones-tributarias', [DeclaracionTributariaController::class, 'store'])
        ->middleware('permission:crear-declaraciones_tributarias');
    Route::get('/declaraciones-tributarias/{declaracionTributaria}', [DeclaracionTributariaController::class, 'show'])
        ->middleware('permission:ver-declaraciones_tributarias');
    Route::put('/declaraciones-tributarias/{declaracionTributaria}', [DeclaracionTributariaController::class, 'update'])
        ->middleware('permission:editar-declaraciones_tributarias');
    Route::patch('/declaraciones-tributarias/{declaracionTributaria}', [DeclaracionTributariaController::class, 'update'])
        ->middleware('permission:editar-declaraciones_tributarias');
    Route::delete('/declaraciones-tributarias/{declaracionTributaria}', [DeclaracionTributariaController::class, 'destroy'])
        ->middleware('permission:eliminar-declaraciones_tributarias');

    // ------------------------------------------------------------------------
    // LOGS DE ACCESO AL SISTEMA Y ARCHIVOS ADJUNTOS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/logs-acceso-sistema', [LogAccesoSistemaController::class, 'index'])
        ->middleware('permission:ver-log_acceso_sistema');
    Route::post('/logs-acceso-sistema', [LogAccesoSistemaController::class, 'store'])
        ->middleware('permission:crear-log_acceso_sistema');
    Route::get('/logs-acceso-sistema/{logAccesoSistema}', [LogAccesoSistemaController::class, 'show'])
        ->middleware('permission:ver-log_acceso_sistema');
    Route::put('/logs-acceso-sistema/{logAccesoSistema}', [LogAccesoSistemaController::class, 'update'])
        ->middleware('permission:editar-log_acceso_sistema');
    Route::patch('/logs-acceso-sistema/{logAccesoSistema}', [LogAccesoSistemaController::class, 'update'])
        ->middleware('permission:editar-log_acceso_sistema');
    Route::delete('/logs-acceso-sistema/{logAccesoSistema}', [LogAccesoSistemaController::class, 'destroy'])
        ->middleware('permission:eliminar-log_acceso_sistema');

    Route::get('/archivos/{id}/descargar', [ArchivoController::class, 'descargar'])
        ->middleware('permission:ver-archivos');
    Route::get('/archivos', [ArchivoController::class, 'index'])
        ->middleware('permission:ver-archivos');
    Route::post('/archivos', [ArchivoController::class, 'store'])
        ->middleware('permission:crear-archivos');
    Route::get('/archivos/{archivo}', [ArchivoController::class, 'show'])
        ->middleware('permission:ver-archivos');
    Route::put('/archivos/{archivo}', [ArchivoController::class, 'update'])
        ->middleware('permission:editar-archivos');
    Route::patch('/archivos/{archivo}', [ArchivoController::class, 'update'])
        ->middleware('permission:editar-archivos');
    Route::delete('/archivos/{archivo}', [ArchivoController::class, 'destroy'])
        ->middleware('permission:eliminar-archivos');

    // ------------------------------------------------------------------------
    // URL SHORTENER (UTILIDAD - SOLO ADMIN)
    // ------------------------------------------------------------------------
    Route::get('/url-shortener', [UrlShortenerController::class, 'index'])
        ->middleware('permission:ver-configuraciones');
    Route::post('/url-shortener', [UrlShortenerController::class, 'store'])
        ->middleware('permission:crear-configuraciones');
    Route::get('/url-shortener/{id}', [UrlShortenerController::class, 'show'])
        ->middleware('permission:ver-configuraciones');
    Route::put('/url-shortener/{id}', [UrlShortenerController::class, 'update'])
        ->middleware('permission:editar-configuraciones');
    Route::patch('/url-shortener/{id}', [UrlShortenerController::class, 'update'])
        ->middleware('permission:editar-configuraciones');
    Route::delete('/url-shortener/{id}', [UrlShortenerController::class, 'destroy'])
        ->middleware('permission:eliminar-configuraciones');
    Route::get('/url-shortener/{id}/stats', [UrlShortenerController::class, 'stats'])
        ->middleware('permission:ver-configuraciones');

    // ------------------------------------------------------------------------
    // AUDITORÍA DE ACTIVIDADES (Decisión D4 FASE 52)
    // ------------------------------------------------------------------------
    Route::get('/auditoria-actividades', [AuditoriaActividadController::class, 'index'])
        ->middleware('permission:ver-auditoria_actividades');
    Route::get('/auditoria-actividades/estadisticas', [AuditoriaActividadController::class, 'estadisticas'])
        ->middleware('permission:ver-auditoria_actividades');
    Route::get('/auditoria-actividades/exportar', [AuditoriaActividadController::class, 'exportar'])
        ->middleware(['permission:ver-auditoria_actividades', 'throttle:exports']);
    Route::get('/auditoria-actividades/{id}', [AuditoriaActividadController::class, 'show'])
        ->middleware('permission:ver-auditoria_actividades');

    // ------------------------------------------------------------------------
    // NOTIFICACIONES DEL USUARIO / TENANT (Decisión D4 FASE 52)
    // ------------------------------------------------------------------------
    Route::get('/notificaciones', [NotificacionController::class, 'index']);
    Route::post('/notificaciones', [NotificacionController::class, 'store'])
        ->middleware('permission:crear-notificaciones');
    Route::post('/notificaciones/marcar-todas-leidas', [NotificacionController::class, 'marcarTodasLeidas']);
    Route::get('/notificaciones/{id}', [NotificacionController::class, 'show']);
    Route::post('/notificaciones/{id}/marcar-leida', [NotificacionController::class, 'marcarLeida']);
    Route::delete('/notificaciones/{id}', [NotificacionController::class, 'destroy']);
});
