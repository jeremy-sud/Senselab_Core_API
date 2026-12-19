<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Excepción para violaciones de reglas de negocio genéricas.
 *
 * FASE 16: Para lógica de dominio que no encaja en excepciones específicas
 * (ej: eliminar IVA, catálogos protegidos, restricciones de negocio).
 */
class BusinessException extends DomainException
{
    public function __construct(
        string $message = 'Operación no permitida por reglas de negocio',
        int $code = 0,
        ?\Throwable $previous = null,
        int $httpStatusCode = 422,
        ?string $errorCode = null
    ) {
        parent::__construct($message, $httpStatusCode, $code, $previous, $errorCode);
    }

    /**
     * Crea una excepción de regla de negocio con código de error tipado y código HTTP específico.
     */
    public static function withCode(string $message, string $errorCode, int $httpStatusCode = 422): self
    {
        return new self($message, 0, null, $httpStatusCode, $errorCode);
    }
}
