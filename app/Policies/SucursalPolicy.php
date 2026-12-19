<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Sucursal;

/**
 * SucursalPolicy - Gestión de autorización para Sucursal
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class SucursalPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'sucursales';
}
