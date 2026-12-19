<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FormaPago;

/**
 * FormaPagoPolicy - Gestión de autorización para FormaPago
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class FormaPagoPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'forma_pago';
}
