<?php

namespace App\Exceptions;

class TituloInvalidoException extends ReglaTableroException
{
    public function __construct()
    {
        parent::__construct('Escribe un título de entre 1 y 100 caracteres.');
    }
}
