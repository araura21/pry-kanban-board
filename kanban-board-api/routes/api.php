<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\TareaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

require __DIR__.'/channels.php';

// Rutas públicas: aquí se obtiene el token.
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/login', [AuthController::class, 'entrar']);
    Route::post('/registro', [AuthController::class, 'registrar']);
});

// Rutas protegidas: sin un token válido responden 401.
Route::middleware('auth:api')->group(function () {
    Route::get('/me', [AuthController::class, 'yo']);
    Route::post('/logout', [AuthController::class, 'salir']);
    Route::post('/refresh', [AuthController::class, 'refrescar']);
    Route::get('/tareas', [TareaController::class, 'listar']);
    Route::get('/tareas/archivadas', [TareaController::class, 'archivadas']);
    Route::get('/mis-tareas', [TareaController::class, 'misTareas']);
    Route::post('/tareas', [TareaController::class, 'crear']);
    Route::patch('/tareas/{tarea}', [TareaController::class, 'editar'])->whereNumber('tarea');
    Route::delete('/tareas/{tarea}', [TareaController::class, 'eliminar'])->whereNumber('tarea');
    Route::patch('/tareas/{tarea}/mover', [TareaController::class, 'mover'])->whereNumber('tarea');
    Route::get('/tareas/{tarea}/movimientos', [TareaController::class, 'historial'])->whereNumber('tarea');
    Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request));
});
