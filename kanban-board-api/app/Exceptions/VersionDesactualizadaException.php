<?php

namespace App\Exceptions;

class VersionDesactualizadaException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('La tarea cambió mientras la movías. Recarga el tablero.');
    }

    public function codigoHttp(): int
    {
        return 409;
    }
}
