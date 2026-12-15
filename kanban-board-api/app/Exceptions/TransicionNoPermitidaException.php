<?php

namespace App\Exceptions;

class TransicionNoPermitidaException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('Ese movimiento no está permitido. En esta entrega solo puedes pasar de Creado a Por hacer.');
    }
}
