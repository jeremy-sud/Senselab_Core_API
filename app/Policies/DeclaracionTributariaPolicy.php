<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DeclaracionTributaria;

/**
 * DeclaracionTributariaPolicy - Gestión de autorización para DeclaracionTributaria
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class DeclaracionTributariaPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'declaraciones_tributarias';
}
