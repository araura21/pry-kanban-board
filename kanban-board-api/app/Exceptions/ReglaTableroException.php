<?php

namespace App\Exceptions;

use RuntimeException;

class ReglaTableroException extends RuntimeException
{
    public function codigoHttp(): int
    {
        return 422;
    }
}
