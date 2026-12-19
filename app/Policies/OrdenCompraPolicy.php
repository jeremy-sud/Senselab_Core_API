<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OrdenCompra;

/**
 * OrdenCompraPolicy - Gestión de autorización para OrdenCompra
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class OrdenCompraPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'ordenes_compra';
}
