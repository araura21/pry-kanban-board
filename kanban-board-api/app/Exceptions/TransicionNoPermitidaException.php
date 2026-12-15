<?php

namespace App\Exceptions;

class TransicionNoPermitidaException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('Ese movimiento no está permitido según las reglas del flujo Kanban.');
    }
}
