<?php

namespace App\Exceptions;

use RuntimeException;

class ExternalServiceException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 503
    ) {
        parent::__construct($message);
    }
}
