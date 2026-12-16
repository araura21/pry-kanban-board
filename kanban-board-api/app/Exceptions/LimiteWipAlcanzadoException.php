<?php

namespace App\Exceptions;

class LimiteWipAlcanzadoException extends ReglaTableroException
{
    public function __construct(int $limite)
    {
        parent::__construct("En progreso ya tiene el máximo de tareas ({$limite}). Termina o suspende una antes de pasar otra.");
    }
}
