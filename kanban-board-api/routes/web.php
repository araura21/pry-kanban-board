<?php

use App\Http\Controllers\TableroController;
use Illuminate\Support\Facades\Route;

// Solo páginas, sin datos: el navegador no envía el token al abrir una dirección.
// Todo lo que lee o cambia información está en routes/api.php, protegido con JWT.
Route::view('/login', 'auth.login')->name('login');
Route::view('/registro', 'auth.registro')->name('registro');
Route::get('/', [TableroController::class, 'index'])->name('tablero');
Route::view('/sala', 'sala')->name('sala');
