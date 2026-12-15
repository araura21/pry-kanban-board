<?php

namespace App\Exceptions;

class LimiteWipAlcanzadoException extends ReglaTableroException
{
    public function __construct(int $limite)
    {
        parent::__construct("Capacidad máxima alcanzada (límite WIP: {$limite}).");
    }
}
