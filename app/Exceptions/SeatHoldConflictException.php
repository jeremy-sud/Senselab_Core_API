<?php

declare(strict_types=1);

namespace App\Exceptions;

class SeatHoldConflictException extends DomainException
{
    public function __construct(
        string $message = 'El asiento solicitado no se encuentra disponible.',
        int $httpStatusCode = 409,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatusCode, $code, $previous);
    }
}
