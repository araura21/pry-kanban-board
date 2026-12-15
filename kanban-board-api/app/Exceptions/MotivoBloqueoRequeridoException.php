<?php

namespace App\Exceptions;

class MotivoBloqueoRequeridoException extends ReglaTableroException
{
    public function __construct(string $mensaje = 'Escribe el motivo del bloqueo (entre 1 y 255 caracteres).')
    {
        parent::__construct($mensaje);
    }
}
