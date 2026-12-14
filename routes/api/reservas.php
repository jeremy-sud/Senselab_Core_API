<?php

use App\Http\Controllers\API\ReservaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('/reservas', [ReservaController::class, 'index'])
        ->middleware('permission:ver-reservas');
    Route::post('/reservas', [ReservaController::class, 'store'])
        ->middleware('permission:crear-reservas');
    Route::get('/reservas/{reserva}', [ReservaController::class, 'show'])
        ->middleware('permission:ver-reservas');
    Route::put('/reservas/{reserva}', [ReservaController::class, 'update'])
        ->middleware('permission:editar-reservas');
    Route::patch('/reservas/{reserva}', [ReservaController::class, 'update'])
        ->middleware('permission:editar-reservas');
    Route::delete('/reservas/{reserva}', [ReservaController::class, 'destroy'])
        ->middleware('permission:eliminar-reservas');
});
