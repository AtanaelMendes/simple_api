<?php

namespace App\Core;

use InvalidArgumentException;

/** Indica uma falha de validação em um campo da requisição. */
class ValidationException extends InvalidArgumentException
{
    public function __construct(private string $field, string $message)
    {
        parent::__construct($message, 400);
    }

    /** Retorna a chave do campo para montar a resposta de erro. */
    public function getField(): string
    {
        return $this->field;
    }
}
