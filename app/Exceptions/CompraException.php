<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Excepción para operaciones de compras.
 *
 * FASE 15 + FASE 26.2: Excepciones tipadas para módulo de compras B2B y recepción de inventario.
 */
class CompraException extends DomainException
{
    public static function ordenYaAprobada(int $ordenId): self
    {
        return new self("La orden de compra #{$ordenId} ya fue aprobada", 409);
    }

    public static function ordenYaAnulada(int $ordenId): self
    {
        return new self("La orden de compra #{$ordenId} ya fue anulada", 409);
    }

    public static function proveedorInactivo(int $proveedorId): self
    {
        return new self("El proveedor #{$proveedorId} está inactivo", 422);
    }

    public static function estadoInvalidoParaAprobar(int $ordenId, string $estado): self
    {
        return new self("La orden de compra #{$ordenId} en estado '{$estado}' no puede ser aprobada", 409);
    }

    public static function estadoInvalidoParaRecibir(int $ordenId, string $estado): self
    {
        return new self("La orden de compra #{$ordenId} en estado '{$estado}' no admite recepción física", 409);
    }

    public static function estadoInvalidoParaCancelar(int $ordenId, string $estado): self
    {
        return new self("La orden de compra #{$ordenId} en estado '{$estado}' no puede cancelarse", 409);
    }

    public static function almacenNoPerteneceAEmpresa(int $almacenId): self
    {
        return new self("El almacén #{$almacenId} no existe o no pertenece a la empresa activa", 422);
    }

    public static function cantidadRecibidaExcedeOrdenada(int $productoId, float $solicitada, float $pendiente): self
    {
        return new self(
            "La cantidad a recibir ({$solicitada}) para el producto #{$productoId} excede la cantidad pendiente ({$pendiente})",
            422
        );
    }

    public static function sinItemsParaRecibir(int $ordenId): self
    {
        return new self("La orden de compra #{$ordenId} no tiene líneas pendientes por recibir", 422);
    }
}
