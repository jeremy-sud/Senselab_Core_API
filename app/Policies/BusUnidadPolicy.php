<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BusUnidad;

/**
 * BusUnidadPolicy - Gestión de autorización para BusUnidad
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class BusUnidadPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'bus_unidad';
}
