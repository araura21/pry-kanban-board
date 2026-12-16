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

    public function archivadas(TareaService $servicio): JsonResponse
    {
        return response()->json(['tareas' => $servicio->listarArchivadas()]);
    }

    public function misTareas(TareaService $servicio): JsonResponse
    {
        return response()->json([
            'usuario' => auth('api')->user()->name,
            'tareas' => $servicio->listarPorUsuario(auth('api')->user()->id),
        ]);
    }

    public function crear(Request $request, TareaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:100'],
            'claseServicio' => ['nullable', 'string'],
            'fechaLimite' => ['nullable', 'date_format:Y-m-d'],
        ]);
        try {
            return response()->json(
                $servicio->crear(
                    auth('api')->user()->id,
                    $datos['titulo'],
                    $datos['claseServicio'] ?? 'estandar',
                    $datos['fechaLimite'] ?? null,
                ),
                201,
            );
        } catch (ReglaTableroException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }

    public function editar(Request $request, int $tarea, TareaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:100'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        try {
            return response()->json($servicio->editar($tarea, $datos['titulo'], auth('api')->user()->id, (int) $datos['version']));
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
            'motivo' => ['nullable', 'string'],
        ]);
        try {
            return response()->json(
                $servicio->mover(
                    $tarea,
                    $datos['estado'],
                    auth('api')->user()->id,
                    (int) $datos['version'],
                    $datos['motivo'] ?? null,
                ),
            );
        } catch (ReglaTableroException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }

    public function historial(int $tarea, TareaService $servicio): JsonResponse
    {
        try {
            return response()->json($servicio->historial($tarea));
        } catch (ReglaTableroException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }
}
