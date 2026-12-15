<?php

namespace App\Exceptions;

class TareaNoEncontradaException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('La tarea ya no existe. Recarga el tablero.');
    }

    public function codigoHttp(): int
    {
        return 404;
    }
}
