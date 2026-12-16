<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * InventarioPolicy - Gestión de autorización para Inventario
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class InventarioPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'inventario';
}
