<?php

namespace App\Policies;

use App\Models\Caja;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class CajaPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-cajas')
            || $user->hasPermission('cajas.index');
    }

    public function view(User $user, Caja $caja): bool
    {
        return ($user->hasPermission('ver-cajas')
            || $user->hasPermission('cajas.show'))
            && $user->empresa_id === $caja->sucursal->empresa_id;
    }

    public function create(User $user): bool
    {
        return ($user->hasPermission('crear-cajas')
            || $user->hasPermission('cajas.store'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Gerente']);
    }

    public function update(User $user, Caja $caja): bool
    {
        return ($user->hasPermission('editar-cajas')
            || $user->hasPermission('cajas.update'))
            && $user->empresa_id === $caja->sucursal->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Gerente']);
    }

    public function delete(User $user, Caja $caja): bool
    {
        return ($user->hasPermission('eliminar-cajas')
            || $user->hasPermission('cajas.destroy'))
            && $user->empresa_id === $caja->sucursal->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }
}
