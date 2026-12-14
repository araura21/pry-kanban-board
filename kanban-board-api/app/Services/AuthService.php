<?php

namespace App\Services;

use App\Exceptions\CredencialesInvalidasException;
use App\Models\User;

class AuthService
{
    /**
     * @param  array{name: string, email: string, password: string}  $datos
     * @return array{access_token: string, token_type: string, expires_in: int, usuario: array{id: int, name: string, email: string}}
     */
    public function registrar(array $datos): array
    {
        $usuario = User::create($datos);

        return $this->datosAcceso(auth('api')->login($usuario), $usuario);
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, usuario: array{id: int, name: string, email: string}}
     */
    public function entrar(string $correo, string $clave): array
    {
        $token = auth('api')->attempt(['email' => $correo, 'password' => $clave]);
        if (! $token) {
            throw new CredencialesInvalidasException;
        }

        return $this->datosAcceso($token, auth('api')->user());
    }

    /**
     * Invalida el token actual: aunque alguien lo conserve, ya no sirve.
     */
    public function salir(): void
    {
        auth('api')->logout();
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
