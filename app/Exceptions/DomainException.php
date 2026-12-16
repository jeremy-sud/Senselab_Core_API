<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

/**
 * Excepción base abstracta para errores de dominio.
 *
 * FASE 15: Todas las excepciones de dominio heredan de esta clase.
 * Permite mapeo centralizado a HTTP status codes en el Exception Handler.
 */
abstract class DomainException extends Exception
{
    protected int $httpStatusCode;
    protected ?string $errorCode;

    public function __construct(
        string $message = '',
        int $httpStatusCode = 422,
        int $code = 0,
        ?\Throwable $previous = null,
        ?string $errorCode = null
    ) {
        $this->httpStatusCode = $httpStatusCode;
        $this->errorCode = $errorCode;
        parent::__construct($message, $code, $previous);
    }

    public function getHttpStatusCode(): int
    {
        return $this->httpStatusCode;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }
}
