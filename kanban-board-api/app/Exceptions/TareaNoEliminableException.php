<?php

namespace App\Exceptions;

class TareaNoEliminableException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('Solo puedes eliminar tareas de Creado o Por hacer.');
    }
}
