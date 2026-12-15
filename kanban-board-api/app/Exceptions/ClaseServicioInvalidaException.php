<?php

namespace App\Exceptions;

class ClaseServicioInvalidaException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('La clase de servicio indicada no es válida.');
    }
}
