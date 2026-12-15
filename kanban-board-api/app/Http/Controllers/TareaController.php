<?php

namespace App\Http\Controllers;

use App\Exceptions\ReglaTableroException;
use App\Services\TareaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TareaController extends Controller
{
    public function listar(TareaService $servicio): JsonResponse
    {
        return response()->json(['tareas' => $servicio->listar()]);
    }

    public function crear(Request $request, TareaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:100'],
            'creadaEn' => ['nullable', 'string', 'date'],
        ]);
        try {
            return response()->json($servicio->crear(auth('api')->user()->id, $datos['titulo'], $datos['creadaEn'] ?? null), 201);
        } catch (ReglaTableroException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }

    public function eliminar(int $tarea, TareaService $servicio): JsonResponse
    {
        try {
            return response()->json($servicio->eliminar($tarea, auth('api')->user()->id));
        } catch (ReglaTableroException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }

    public function mover(Request $request, int $tarea, TareaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['required', 'string'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        try {
            return response()->json($servicio->mover($tarea, $datos['estado'], auth('api')->user()->id, (int) $datos['version']));
        } catch (ReglaTableroException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }
}
