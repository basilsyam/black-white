<?php

namespace App\Exceptions;

use RuntimeException;

class OrderQuoteChangedException extends RuntimeException
{
    public function __construct(public readonly array $quote)
    {
        parent::__construct('The order quote changed.');
    }
}
