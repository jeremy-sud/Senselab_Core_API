<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TiqueteDetalle;

/**
 * TiqueteDetallePolicy - Gestión de autorización para TiqueteDetalle
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class TiqueteDetallePolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'tiquete_detalle';
}
