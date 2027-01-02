<?php

/**
 * Rutas de Facturación Electrónica
 * - Comprobantes, Consecutivos FE, Integración Hacienda CR
 *
 * @package routes/api
 */

use App\Http\Controllers\API\ComprobanteRecibidoElectronicoController;
use App\Http\Controllers\API\FeCertificadoDigitalController;
use App\Http\Controllers\ConsecutivoFeController;
use App\Http\Controllers\ComprobanteElectronicoController;
use App\Http\Controllers\API\MensajeHaciendaController;
use App\Http\Controllers\API\TipoComprobanteFeController;
use App\Http\Controllers\API\HaciendaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Facturación Electrónica
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: COMPROBANTES ELECTRÓNICOS RECIBIDOS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/comprobantes-recibidos-electronicos/proveedor/{proveedorId}', [ComprobanteRecibidoElectronicoController::class, 'porProveedor'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/comprobantes-recibidos-electronicos/pendientes/list', [ComprobanteRecibidoElectronicoController::class, 'pendientes'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/comprobantes-recibidos-electronicos/resumen/por-estado', [ComprobanteRecibidoElectronicoController::class, 'resumenPorEstado'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/comprobantes-recibidos-electronicos', [ComprobanteRecibidoElectronicoController::class, 'index'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::post('/comprobantes-recibidos-electronicos', [ComprobanteRecibidoElectronicoController::class, 'store'])
        ->middleware('permission:crear-facturacion_electronica');
    Route::get('/comprobantes-recibidos-electronicos/{comprobante}', [ComprobanteRecibidoElectronicoController::class, 'show'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::put('/comprobantes-recibidos-electronicos/{comprobante}', [ComprobanteRecibidoElectronicoController::class, 'update'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::patch('/comprobantes-recibidos-electronicos/{comprobante}', [ComprobanteRecibidoElectronicoController::class, 'update'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::delete('/comprobantes-recibidos-electronicos/{comprobante}', [ComprobanteRecibidoElectronicoController::class, 'destroy'])
        ->middleware('permission:eliminar-facturacion_electronica');
    Route::post('/comprobantes-recibidos-electronicos/{id}/confirmar', [ComprobanteRecibidoElectronicoController::class, 'confirmar'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::post('/comprobantes-recibidos-electronicos/{id}/rechazar', [ComprobanteRecibidoElectronicoController::class, 'rechazar'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::put('/comprobantes-recibidos-electronicos/{id}/actualizar-respuesta-hacienda', [ComprobanteRecibidoElectronicoController::class, 'actualizarRespuestaHacienda'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::post('/comprobantes-recibidos-electronicos/{id}/enviar-mensaje-receptor', [ComprobanteRecibidoElectronicoController::class, 'enviarMensajeReceptor'])
        ->middleware(['permission:editar-facturacion_electronica', 'throttle:30,1']);

    // ------------------------------------------------------------------------
    // MÓDULO: CONSECUTIVOS DE FACTURACIÓN ELECTRÓNICA (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/consecutivos-fe/tipo/{tipoDocumentoDgt}', [ConsecutivoFeController::class, 'porTipoDocumento'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/consecutivos-fe/resumen/por-estado', [ConsecutivoFeController::class, 'resumenPorEstado'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::post('/consecutivos-fe/obtener-siguiente', [ConsecutivoFeController::class, 'obtenerSiguiente'])
        ->middleware(['permission:editar-facturacion_electronica', 'throttle:30,1']);
    Route::get('/consecutivos-fe', [ConsecutivoFeController::class, 'index'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::post('/consecutivos-fe', [ConsecutivoFeController::class, 'store'])
        ->middleware('permission:crear-facturacion_electronica');
    Route::get('/consecutivos-fe/{consecutivoFe}', [ConsecutivoFeController::class, 'show'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::put('/consecutivos-fe/{consecutivoFe}', [ConsecutivoFeController::class, 'update'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::patch('/consecutivos-fe/{consecutivoFe}', [ConsecutivoFeController::class, 'update'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::delete('/consecutivos-fe/{consecutivoFe}', [ConsecutivoFeController::class, 'destroy'])
        ->middleware('permission:eliminar-facturacion_electronica');
    Route::post('/consecutivos-fe/{consecutivoFe}/resetear', [ConsecutivoFeController::class, 'resetear'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::post('/consecutivos-fe/{consecutivoFe}/marcar-agotado', [ConsecutivoFeController::class, 'marcarAgotado'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::post('/consecutivos-fe/{consecutivoFe}/activar', [ConsecutivoFeController::class, 'activar'])
        ->middleware('permission:editar-facturacion_electronica');

    // ------------------------------------------------------------------------
    // MÓDULO: COMPROBANTES ELECTRÓNICOS (EMISIÓN)
    // ------------------------------------------------------------------------
    Route::get('/comprobantes', [ComprobanteElectronicoController::class, 'index'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::post('/comprobantes', [ComprobanteElectronicoController::class, 'store'])
        ->middleware(['permission:crear-facturacion_electronica', 'throttle:30,1', 'idempotency']);
    Route::post('/comprobantes/validar-exoneracion', [ComprobanteElectronicoController::class, 'validarExoneracion'])
        ->middleware(['permission:ver-facturacion_electronica', 'throttle:60,1']);
    Route::get('/comprobantes/{id}', [ComprobanteElectronicoController::class, 'show'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/comprobantes/{id}/xml', [ComprobanteElectronicoController::class, 'downloadXml'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::post('/comprobantes/{id}/reenviar', [ComprobanteElectronicoController::class, 'reenviar'])
        ->middleware(['permission:editar-facturacion_electronica', 'throttle:20,1']);
    Route::post('/comprobantes/{id}/anular', [ComprobanteElectronicoController::class, 'anular'])
        ->middleware(['permission:crear-facturacion_electronica', 'throttle:20,1']);
    Route::get('/comprobantes/estadisticas/resumen', [ComprobanteElectronicoController::class, 'estadisticas'])
        ->middleware('permission:ver-facturacion_electronica');

    // ------------------------------------------------------------------------
    // MÓDULO: HACIENDA COSTA RICA - FACTURACIÓN ELECTRÓNICA (v4.4)
    // Integración con Ministerio de Hacienda
    // ------------------------------------------------------------------------
    Route::prefix('v1/hacienda')->group(function () {
        // Listar comprobantes con filtrado y paginación
        Route::get('/', [HaciendaController::class, 'index'])
            ->name('api.hacienda.index')
            ->middleware('permission:ver-hacienda');

        // Generar nuevo comprobante
        Route::post('/generar', [HaciendaController::class, 'generar'])
            ->name('api.hacienda.generar')
            ->middleware(['permission:crear-hacienda', 'throttle:hacienda', 'idempotency']);

        // Generar XML del comprobante
        Route::post('/{id}/generar-xml', [HaciendaController::class, 'generarXml'])
            ->name('api.hacienda.generar-xml')
            ->middleware(['permission:editar-hacienda', 'throttle:hacienda']);

        // Firmar comprobante con certificado
        Route::post('/{id}/firmar', [HaciendaController::class, 'firmar'])
            ->name('api.hacienda.firmar')
            ->middleware(['permission:editar-hacienda', 'throttle:hacienda']);

        // Enviar a Hacienda
        Route::post('/{id}/enviar', [HaciendaController::class, 'enviar'])
            ->name('api.hacienda.enviar')
            ->middleware(['permission:editar-hacienda', 'throttle:hacienda']);

        // Obtener estado actual
        Route::get('/{id}/estado', [HaciendaController::class, 'getEstado'])
            ->name('api.hacienda.estado')
            ->middleware('permission:ver-hacienda');

        // Estadísticas de comprobantes
        Route::get('/estadisticas/resumen', [HaciendaController::class, 'estadisticas'])
            ->name('api.hacienda.estadisticas')
            ->middleware('permission:ver-hacienda');

        // Ver detalle de comprobante
        Route::get('/{id}', [HaciendaController::class, 'show'])
            ->name('api.hacienda.show')
            ->middleware('permission:ver-hacienda');
    });

    // ------------------------------------------------------------------------
    // MÓDULO: CERTIFICADOS DIGITALES FE (.p12 Hacienda — Decisión D4 FASE 52)
    // ------------------------------------------------------------------------
    Route::get('/fe-certificados-digitales', [FeCertificadoDigitalController::class, 'index'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::post('/fe-certificados-digitales', [FeCertificadoDigitalController::class, 'store'])
        ->middleware(['permission:crear-facturacion_electronica', 'step_up.mfa']);
    Route::get('/fe-certificados-digitales/activo', [FeCertificadoDigitalController::class, 'activo'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/fe-certificados-digitales/proximos-vencer', [FeCertificadoDigitalController::class, 'proximosVencer'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::get('/fe-certificados-digitales/{certificado}', [FeCertificadoDigitalController::class, 'show'])
        ->middleware('permission:ver-facturacion_electronica');
    Route::put('/fe-certificados-digitales/{certificado}', [FeCertificadoDigitalController::class, 'update'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::patch('/fe-certificados-digitales/{certificado}', [FeCertificadoDigitalController::class, 'update'])
        ->middleware('permission:editar-facturacion_electronica');
    Route::delete('/fe-certificados-digitales/{certificado}', [FeCertificadoDigitalController::class, 'destroy'])
        ->middleware('permission:eliminar-facturacion_electronica');
    Route::post('/fe-certificados-digitales/{certificado}/activar', [FeCertificadoDigitalController::class, 'activar'])
        ->middleware(['permission:editar-facturacion_electronica', 'step_up.mfa']);
    Route::post('/fe-certificados-digitales/{certificado}/desactivar', [FeCertificadoDigitalController::class, 'desactivar'])
        ->middleware('permission:editar-facturacion_electronica');

    // Mensajes Hacienda (RBAC granular — SEC-13)
    Route::get('/mensajes-hacienda', [MensajeHaciendaController::class, 'index'])
        ->middleware('permission:ver-mensaje_hacienda');
    Route::post('/mensajes-hacienda', [MensajeHaciendaController::class, 'store'])
        ->middleware('permission:crear-mensaje_hacienda');
    Route::get('/mensajes-hacienda/{mensajeHacienda}', [MensajeHaciendaController::class, 'show'])
        ->middleware('permission:ver-mensaje_hacienda');
    Route::put('/mensajes-hacienda/{mensajeHacienda}', [MensajeHaciendaController::class, 'update'])
        ->middleware('permission:editar-mensaje_hacienda');
    Route::patch('/mensajes-hacienda/{mensajeHacienda}', [MensajeHaciendaController::class, 'update'])
        ->middleware('permission:editar-mensaje_hacienda');
    Route::delete('/mensajes-hacienda/{mensajeHacienda}', [MensajeHaciendaController::class, 'destroy'])
        ->middleware('permission:eliminar-mensaje_hacienda');

    // Tipos Comprobantes FE (RBAC granular — SEC-13)
    Route::get('/tipos-comprobantes-fe', [TipoComprobanteFeController::class, 'index'])
        ->middleware('permission:ver-tipo_comprobante_fe');
    Route::post('/tipos-comprobantes-fe', [TipoComprobanteFeController::class, 'store'])
        ->middleware('permission:crear-tipo_comprobante_fe');
    Route::get('/tipos-comprobantes-fe/{tipoComprobanteFe}', [TipoComprobanteFeController::class, 'show'])
        ->middleware('permission:ver-tipo_comprobante_fe');
    Route::put('/tipos-comprobantes-fe/{tipoComprobanteFe}', [TipoComprobanteFeController::class, 'update'])
        ->middleware('permission:editar-tipo_comprobante_fe');
    Route::patch('/tipos-comprobantes-fe/{tipoComprobanteFe}', [TipoComprobanteFeController::class, 'update'])
        ->middleware('permission:editar-tipo_comprobante_fe');
    Route::delete('/tipos-comprobantes-fe/{tipoComprobanteFe}', [TipoComprobanteFeController::class, 'destroy'])
        ->middleware('permission:eliminar-tipo_comprobante_fe');
});
