<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CajaChica;

/**
 * CajaChicaPolicy - Gestión de autorización para CajaChica
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class CajaChicaPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'cajas_chicas';
}
