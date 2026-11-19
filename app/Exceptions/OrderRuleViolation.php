<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Una regla de la tienda impide crear o modificar el pedido. El mensaje es apto para mostrarlo al usuario.
 */
class OrderRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $heading = 'No se pudo crear el pedido')
    {
        parent::__construct($message);
    }
}
