<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DetalleSalidaInventario;

/**
 * DetalleSalidaInventarioPolicy - Gestión de autorización para DetalleSalidaInventario
 *
 * @package App\Policies
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class DetalleSalidaInventarioPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'detalle_salida_inventario';
}
