<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DetalleEntradaInventario;

/**
 * DetalleEntradaInventarioPolicy - Gestión de autorización para DetalleEntradaInventario
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class DetalleEntradaInventarioPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'detalle_entrada_inventario';
}
