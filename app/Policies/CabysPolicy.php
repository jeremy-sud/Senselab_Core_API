<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Cabys;

/**
 * CabysPolicy - Gestión de autorización para Cabys
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class CabysPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'cabys';
}
