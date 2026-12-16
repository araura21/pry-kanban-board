<?php

namespace App\Exceptions;

class FechaLimiteInvalidaException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('Las tareas de Fecha fija necesitan una fecha límite de hoy en adelante.');
    }
}
