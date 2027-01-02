<?php

/**
 * Rutas de Inteligencia Artificial
 * - OCR, Chatbot, Predicciones, Anomalías, CABYS, Credit Scoring
 *
 * @package routes/api
 */

use App\Http\Controllers\API\AI\AiPlatformController;
use App\Http\Controllers\API\AI\OCRController;
use App\Http\Controllers\API\AI\ChatbotController;
use App\Http\Controllers\API\AI\PredictionController;
use App\Http\Controllers\API\AI\AnomalyController;
use App\Http\Controllers\API\AI\ContentController;
use App\Http\Controllers\API\AI\CabysController;
use App\Http\Controllers\API\AI\CreditController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Inteligencia Artificial (IA)
| Endpoints para OCR, Chatbot y Predicciones con IA
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1', 'enforce.limits:ai'])->prefix('ai')->group(function () {

    // ------------------------------------------------------------------------
    // OCR - Escaneo de Facturas con IA Vision (RBAC — SEC-13)
    // ------------------------------------------------------------------------
    Route::post('/ocr/scan', [OCRController::class, 'scan'])
        ->middleware(['permission:crear-ia', 'throttle:30,1']);
    Route::post('/ocr/invoice', [OCRController::class, 'scan'])
        ->middleware(['permission:crear-ia', 'throttle:30,1']);
    Route::post('/ocr/scan-multiple', [OCRController::class, 'scanMultiple'])
        ->middleware(['permission:crear-ia', 'throttle:10,1']);
    Route::post('/ocr/batch', [OCRController::class, 'scanMultiple'])
        ->middleware(['permission:crear-ia', 'throttle:10,1']);
    Route::get('/ocr/schema', [OCRController::class, 'schema'])
        ->middleware('permission:ver-ia');
    Route::get('/ocr/status', [OCRController::class, 'status'])
        ->middleware('permission:ver-ia');
    Route::get('/ocr/capabilities', [OCRController::class, 'status'])
        ->middleware('permission:ver-ia');

    // ------------------------------------------------------------------------
    // Chatbot - Asistente Virtual ERP
    // ------------------------------------------------------------------------
    Route::post('/chat', [ChatbotController::class, 'chat'])
        ->middleware(['permission:crear-ia', 'throttle:60,1']);
    Route::get('/chat/suggestions', [ChatbotController::class, 'suggestions'])
        ->middleware('permission:ver-ia');
    Route::get('/chat/quick-stats', [ChatbotController::class, 'quickStats'])
        ->middleware('permission:ver-ia');
    Route::get('/chat/status', [ChatbotController::class, 'status'])
        ->middleware('permission:ver-ia');
    Route::delete('/chat/history', [ChatbotController::class, 'clearHistory'])
        ->middleware('permission:eliminar-ia');

    // ------------------------------------------------------------------------
    // Predicciones - Demanda e Inventario
    // ------------------------------------------------------------------------
    Route::get('/predictions/product/{productoId}', [PredictionController::class, 'predictProduct'])
        ->middleware('permission:ver-ia');
    Route::get('/predictions/alerts', [PredictionController::class, 'alerts'])
        ->middleware('permission:ver-ia');
    Route::get('/predictions/recommendations', [PredictionController::class, 'recommendations'])
        ->middleware('permission:ver-ia');
    Route::get('/predictions/trends', [PredictionController::class, 'trends'])
        ->middleware('permission:ver-ia');
    Route::get('/predictions/revenue', [PredictionController::class, 'revenue'])
        ->middleware('permission:ver-ia');
    Route::get('/predictions/dashboard', [PredictionController::class, 'dashboard'])
        ->middleware('permission:ver-ia');

    // ------------------------------------------------------------------------
    // Detección de Anomalías - Auditoría Financiera
    // ------------------------------------------------------------------------
    Route::post('/anomalies/sales', [AnomalyController::class, 'detectSalesAnomalies'])
        ->middleware(['permission:crear-ia', 'throttle:20,1']);
    Route::post('/anomalies/cash-flow', [AnomalyController::class, 'detectCashFlowAnomalies'])
        ->middleware(['permission:crear-ia', 'throttle:20,1']);
    Route::post('/anomalies/accounting', [AnomalyController::class, 'detectAccountingAnomalies'])
        ->middleware(['permission:crear-ia', 'throttle:20,1']);
    Route::post('/anomalies/audit', [AnomalyController::class, 'runFullAudit'])
        ->middleware(['permission:crear-ia', 'throttle:10,1']);

    // ------------------------------------------------------------------------
    // Generación de Contenido - Emails y Reportes
    // ------------------------------------------------------------------------
    Route::post('/content/payment-reminder', [ContentController::class, 'generatePaymentReminder'])
        ->middleware(['permission:crear-ia', 'throttle:30,1']);
    Route::post('/content/thank-you', [ContentController::class, 'generateThankYouEmail'])
        ->middleware(['permission:crear-ia', 'throttle:30,1']);
    Route::post('/content/invoice-email', [ContentController::class, 'generateInvoiceEmail'])
        ->middleware(['permission:crear-ia', 'throttle:30,1']);
    Route::post('/content/report', [ContentController::class, 'generateReport'])
        ->middleware(['permission:crear-ia', 'throttle:20,1']);
    Route::post('/content/custom', [ContentController::class, 'generateCustomContent'])
        ->middleware(['permission:crear-ia', 'throttle:20,1']);

    // ------------------------------------------------------------------------
    // Clasificación CABYS - Códigos de Bienes y Servicios CR
    // ------------------------------------------------------------------------
    Route::post('/cabys/classify', [CabysController::class, 'classifyProduct'])
        ->middleware(['permission:crear-ia', 'throttle:30,1']);
    Route::post('/cabys/batch', [CabysController::class, 'batchClassify'])
        ->middleware(['permission:crear-ia', 'throttle:10,1']);
    Route::get('/cabys/search', [CabysController::class, 'searchByDescription'])
        ->middleware('permission:ver-ia');
    Route::get('/cabys/validate/{code}', [CabysController::class, 'validateCode'])
        ->middleware('permission:ver-ia');
    Route::get('/cabys/suggest/{productoId}', [CabysController::class, 'suggestForProduct'])
        ->middleware('permission:ver-ia');

    // ------------------------------------------------------------------------
    // Credit Scoring - Análisis de Riesgo de Clientes
    // ------------------------------------------------------------------------
    Route::get('/credit/score/{clienteId}', [CreditController::class, 'calculateScore'])
        ->middleware('permission:ver-ia');
    Route::get('/credit/analysis/{clienteId}', [CreditController::class, 'getDetailedAnalysis'])
        ->middleware('permission:ver-ia');
    Route::get('/credit/limit/{clienteId}', [CreditController::class, 'recommendCreditLimit'])
        ->middleware('permission:ver-ia');
    Route::post('/credit/batch', [CreditController::class, 'batchCalculate'])
        ->middleware(['permission:crear-ia', 'throttle:10,1']);
    Route::get('/credit/ranking', [CreditController::class, 'getRanking'])
        ->middleware('permission:ver-ia');
    Route::post('/credit/evaluate', [CreditController::class, 'evaluateTransaction'])
        ->middleware(['permission:crear-ia', 'throttle:60,1']);

    // ------------------------------------------------------------------------
    // FASE 71 — FinOps Durable, Polling de Lotes Asíncronos y Auto-Conciliación IA
    // ------------------------------------------------------------------------
    Route::get('/finops/usage', [AiPlatformController::class, 'finopsUsage'])
        ->middleware('permission:ver-ia');
    Route::get('/jobs/{jobUuid}', [AiPlatformController::class, 'showBatchJob'])
        ->middleware('permission:ver-ia');
    Route::post('/reconciliation/bank-suggestions', [AiPlatformController::class, 'suggestBankReconciliation'])
        ->middleware(['permission:ver-ia', 'throttle:20,1']);
    Route::post('/reconciliation/fe-categorize/{comprobanteRecibidoId}', [AiPlatformController::class, 'suggestFeCategorization'])
        ->middleware(['permission:ver-ia', 'throttle:30,1'])
        ->whereNumber('comprobanteRecibidoId');
});
