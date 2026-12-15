<?php

namespace App\Exceptions;

class CredencialesInvalidasException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('El correo o la contraseña no son correctos.');
    }

    public function codigoHttp(): int
    {
        return 401;
    }
}
