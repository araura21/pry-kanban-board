<?php

namespace App\Exceptions;

use RuntimeException;

class CredencialesInvalidasException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('El correo o la contraseña no son correctos.');
    }
}
