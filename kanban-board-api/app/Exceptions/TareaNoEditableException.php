<?php

namespace App\Exceptions;

class TareaNoEditableException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('No puedes editar una tarea terminada.');
    }
}
