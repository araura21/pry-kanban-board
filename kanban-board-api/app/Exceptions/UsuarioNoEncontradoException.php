<?php

namespace App\Exceptions;

class UsuarioNoEncontradoException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('El usuario indicado no existe.');
    }
}
