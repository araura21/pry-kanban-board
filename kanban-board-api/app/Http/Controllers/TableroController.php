<?php

namespace App\Http\Controllers;

use App\Services\TareaService;
use Illuminate\View\View;

class TableroController extends Controller
{
    /**
     * Entrega solo la página. Las tareas se piden después a /api/tareas con el token.
     */
    public function index(): View
    {
        return view('tablero', [
            'columnas' => TareaService::COLUMNAS,
            'transiciones' => TareaService::TRANSICIONES,
            'eliminables' => TareaService::ELIMINABLES,
            'editables' => TareaService::EDITABLES,
            'clasesServicio' => TareaService::CLASES_SERVICIO,
            'limiteWip' => (int) config('kanban.limite_wip', 3),
        ]);
    }
}
