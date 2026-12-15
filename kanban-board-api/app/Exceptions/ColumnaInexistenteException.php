<?php

namespace App\Exceptions;

class ColumnaInexistenteException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('La columna indicada no existe.');
    }
}
