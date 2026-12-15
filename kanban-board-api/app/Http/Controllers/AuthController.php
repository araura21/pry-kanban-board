<?php

namespace App\Http\Controllers;

use App\Exceptions\CredencialesInvalidasException;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private AuthService $servicio) {}

    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        return response()->json($this->servicio->registrar($datos), 201);
    }

    public function entrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        try {
            return response()->json($this->servicio->entrar($datos['email'], $datos['password']));
        } catch (CredencialesInvalidasException $error) {
            return response()->json(['error' => $error->getMessage()], $error->codigoHttp());
        }
    }

    public function yo(): JsonResponse
    {
        return response()->json($this->servicio->datosUsuario(auth('api')->user()));
    }

    public function salir(): JsonResponse
    {
        $this->servicio->salir();

        return response()->json(['mensaje' => 'Sesión cerrada correctamente.']);
    }

    public function refrescar(): JsonResponse
    {
        return response()->json($this->servicio->refrescar());
    }
}
