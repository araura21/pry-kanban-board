<?php

namespace App\Services;

use App\Exceptions\CredencialesInvalidasException;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class AuthService
{
    /**
     * @param  array{name: string, email: string, password: string}  $datos
     * @return array{access_token: string, token_type: string, expires_in: int, usuario: array{id: int, name: string, email: string}}
     */
    public function registrar(array $datos): array
    {
        $usuario = User::create($datos);
        Log::channel('tablero')->info('Usuario registrado', [
            'usuario' => $usuario->id,
            'correo' => $usuario->email,
        ]);

        return $this->datosAcceso(auth('api')->login($usuario), $usuario);
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, usuario: array{id: int, name: string, email: string}}
     */
    public function entrar(string $correo, string $clave): array
    {
        $token = auth('api')->attempt(['email' => $correo, 'password' => $clave]);
        if (! $token) {
            Log::channel('tablero')->warning('Inicio de sesión fallido', [
                'correo' => $correo,
            ]);

            throw new CredencialesInvalidasException;
        }

        $usuario = auth('api')->user();
        Log::channel('tablero')->info('Inicio de sesión correcto', [
            'usuario' => $usuario->id,
            'correo' => $usuario->email,
        ]);

        return $this->datosAcceso($token, $usuario);
    }

    /**
     * Invalida el token actual: aunque alguien lo conserve, ya no sirve.
     */
    public function salir(): void
    {
        $usuarioId = auth('api')->id();
        auth('api')->logout();
        Log::channel('tablero')->info('Sesión cerrada', [
            'usuario' => $usuarioId,
        ]);
    }

    /**
     * Renueva el JWT actual emitiendo uno nuevo e invalidando el anterior.
     *
     * @return array{access_token: string, token_type: string, expires_in: int, usuario: array{id: int, name: string, email: string}}
     */
    public function refrescar(): array
    {
        $nuevoToken = auth('api')->refresh();
        $usuario = auth('api')->setToken($nuevoToken)->user();
        Log::channel('tablero')->info('Token renovado', [
            'usuario' => $usuario->id,
            'correo' => $usuario->email,
        ]);

        return $this->datosAcceso($nuevoToken, $usuario);
    }

    /**
     * @return array{id: int, name: string, email: string}
     */
    public function datosUsuario(User $usuario): array
    {
        return $usuario->only(['id', 'name', 'email']);
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, usuario: array{id: int, name: string, email: string}}
     */
    private function datosAcceso(string $token, User $usuario): array
    {
        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'usuario' => $this->datosUsuario($usuario),
        ];
    }
}
