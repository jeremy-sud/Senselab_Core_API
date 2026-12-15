<?php

namespace App\Policies;

use App\Models\MovimientoCajaChica;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MovimientoCajaChicaPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-caja_chica')
            || $user->hasPermission('ver-movimientos_caja_chica')
            || $user->hasPermission('movimientos_caja_chica.index');
    }

    public function view(User $user, MovimientoCajaChica $movimiento): bool
    {
        return ($user->hasPermission('ver-caja_chica')
            || $user->hasPermission('ver-movimientos_caja_chica')
            || $user->hasPermission('movimientos_caja_chica.show'))
            && $movimiento->cajaChica !== null
            && (int) $user->empresa_id === (int) $movimiento->cajaChica->getAttribute('empresa_id');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-caja_chica')
            || $user->hasPermission('crear-movimientos_caja_chica')
            || $user->hasPermission('movimientos_caja_chica.store');
    }

    public function update(User $user, MovimientoCajaChica $movimiento): bool
    {
        if ($movimiento->cajaChica === null || in_array($movimiento->cajaChica->getAttribute('estado'), ['Cerrada', 'Liquidada'], true)) {
            return false;
        }

        $fechaCreacion = $movimiento->creado_en;
        if ($fechaCreacion && !$fechaCreacion->isToday()) {
            return false;
        }

        return ($user->hasPermission('editar-caja_chica')
            || $user->hasPermission('editar-movimientos_caja_chica')
            || $user->hasPermission('movimientos_caja_chica.update'))
            && $movimiento->cajaChica !== null
            && (int) $user->empresa_id === (int) $movimiento->cajaChica->getAttribute('empresa_id');
    }

    public function delete(User $user, MovimientoCajaChica $movimiento): bool
    {
        if ($movimiento->cajaChica === null || in_array($movimiento->cajaChica->getAttribute('estado'), ['Cerrada', 'Liquidada'], true)) {
            return false;
        }

        $fechaCreacion = $movimiento->creado_en;
        if ($fechaCreacion && !$fechaCreacion->isToday()) {
            return false;
        }

        return ($user->hasPermission('eliminar-caja_chica')
            || $user->hasPermission('eliminar-movimientos_caja_chica')
            || $user->hasPermission('movimientos_caja_chica.destroy'))
            && $movimiento->cajaChica !== null
            && (int) $user->empresa_id === (int) $movimiento->cajaChica->getAttribute('empresa_id')
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Tesorero']);
    }
}
