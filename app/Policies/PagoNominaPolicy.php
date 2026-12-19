<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PagoNomina;

/**
 * PagoNominaPolicy - Gestión de autorización para PagoNomina
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class PagoNominaPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'pago_nomina';
}
