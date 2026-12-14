<?php

/**
 * Rutas Core del Sistema
 * - Empresas, Sucursales, Usuarios, Roles, Permisos
 * 
 * @package routes/api
 */

use App\Http\Controllers\API\EmpresaController;
use App\Http\Controllers\API\SucursalController;
use App\Http\Controllers\API\UsuarioController;
use App\Http\Controllers\API\RolController;
use App\Http\Controllers\API\PermisoController;
use App\Http\Controllers\RolPermisoController;
use App\Http\Controllers\RolUsuarioController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas Core - Empresas, Sucursales, Usuarios, Roles, Permisos
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: EMPRESAS
    // ------------------------------------------------------------------------
    Route::get('/empresas', [EmpresaController::class, 'index'])
        ->middleware('permission:ver-empresas');
    Route::post('/empresas', [EmpresaController::class, 'store'])
        ->middleware('permission:crear-empresas');
    Route::get('/empresas/{empresa}', [EmpresaController::class, 'show'])
        ->middleware('permission:ver-empresas');
    Route::put('/empresas/{empresa}', [EmpresaController::class, 'update'])
        ->middleware('permission:editar-empresas');
    Route::patch('/empresas/{empresa}', [EmpresaController::class, 'update'])
        ->middleware('permission:editar-empresas');
    Route::delete('/empresas/{empresa}', [EmpresaController::class, 'destroy'])
        ->middleware('permission:eliminar-empresas');

    // ------------------------------------------------------------------------
    // MÓDULO: SUCURSALES
    // ------------------------------------------------------------------------
    Route::get('/sucursales', [SucursalController::class, 'index'])
        ->middleware('permission:ver-sucursales');
    Route::post('/sucursales', [SucursalController::class, 'store'])
        ->middleware('permission:crear-sucursales');
    Route::get('/sucursales/{sucursal}', [SucursalController::class, 'show'])
        ->middleware('permission:ver-sucursales');
    Route::put('/sucursales/{sucursal}', [SucursalController::class, 'update'])
        ->middleware('permission:editar-sucursales');
    Route::patch('/sucursales/{sucursal}', [SucursalController::class, 'update'])
        ->middleware('permission:editar-sucursales');
    Route::delete('/sucursales/{sucursal}', [SucursalController::class, 'destroy'])
        ->middleware('permission:eliminar-sucursales');

    // ------------------------------------------------------------------------
    // MÓDULO: USUARIOS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/usuarios', [UsuarioController::class, 'index'])
        ->middleware('permission:ver-usuarios');
    Route::post('/usuarios', [UsuarioController::class, 'store'])
        ->middleware(['permission:crear-usuarios', 'enforce.limits:user']);
    Route::get('/usuarios/{usuario}', [UsuarioController::class, 'show'])
        ->middleware('permission:ver-usuarios');
    Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])
        ->middleware('permission:editar-usuarios');
    Route::patch('/usuarios/{usuario}', [UsuarioController::class, 'update'])
        ->middleware('permission:editar-usuarios');
    Route::delete('/usuarios/{usuario}', [UsuarioController::class, 'destroy'])
        ->middleware('permission:eliminar-usuarios');
    Route::post('/usuarios/{usuario}/cambiar-password', [UsuarioController::class, 'cambiarPassword'])
        ->middleware('permission:editar-usuarios');
    Route::post('/usuarios/{usuario}/toggle-activo', [UsuarioController::class, 'toggleActivo'])
        ->middleware('permission:editar-usuarios');

    // ------------------------------------------------------------------------
    // MÓDULO: ROLES Y PERMISOS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/roles', [RolController::class, 'index'])
        ->middleware('permission:ver-roles');
    Route::post('/roles', [RolController::class, 'store'])
        ->middleware('permission:crear-roles');
    Route::get('/roles/{role}', [RolController::class, 'show'])
        ->middleware('permission:ver-roles');
    Route::put('/roles/{role}', [RolController::class, 'update'])
        ->middleware('permission:editar-roles');
    Route::patch('/roles/{role}', [RolController::class, 'update'])
        ->middleware('permission:editar-roles');
    Route::delete('/roles/{role}', [RolController::class, 'destroy'])
        ->middleware('permission:eliminar-roles');

    // Ruta específica ANTES de {permiso} para evitar conflicto
    Route::get('/permisos/grouped', [PermisoController::class, 'grouped'])
        ->middleware('permission:ver-roles');
    Route::get('/permisos', [PermisoController::class, 'index'])
        ->middleware('permission:ver-permisos');
    Route::post('/permisos', [PermisoController::class, 'store'])
        ->middleware('permission:crear-permisos');
    Route::get('/permisos/{permiso}', [PermisoController::class, 'show'])
        ->middleware('permission:ver-permisos');
    Route::put('/permisos/{permiso}', [PermisoController::class, 'update'])
        ->middleware('permission:editar-permisos');
    Route::patch('/permisos/{permiso}', [PermisoController::class, 'update'])
        ->middleware('permission:editar-permisos');
    Route::delete('/permisos/{permiso}', [PermisoController::class, 'destroy'])
        ->middleware('permission:eliminar-permisos');
    
    // Asignación de permisos a roles
    Route::get('/roles/{rol}/permisos', [RolPermisoController::class, 'index'])
        ->middleware('permission:ver-roles');
    Route::post('/roles/{rol}/permisos', [RolPermisoController::class, 'store'])
        ->middleware('permission:editar-roles');
    Route::delete('/roles/{rol}/permisos/{permiso}', [RolPermisoController::class, 'destroy'])
        ->middleware('permission:editar-roles');
    
    // Asignación de roles a usuarios
    Route::get('/usuarios/{usuario}/roles', [RolUsuarioController::class, 'index'])
        ->middleware('permission:ver-usuarios');
    Route::post('/usuarios/{usuario}/roles', [RolUsuarioController::class, 'store'])
        ->middleware('permission:editar-usuarios');
    Route::delete('/usuarios/{usuario}/roles/{rol}', [RolUsuarioController::class, 'destroy'])
        ->middleware('permission:editar-usuarios');
});
