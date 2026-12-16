<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SesionUsuario;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SesionUsuarioPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SesionUsuario $sesion): bool
    {
        if ($sesion->usuario_id === $user->id) {
            return true;
        }

        return ($user->hasPermission('ver-sesiones_usuarios')
            || $user->hasPermission('ver-usuarios')
            || $user->hasPermission('sesiones_usuarios.show'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador'])
            && $sesion->usuario !== null
            && (int) $user->empresa_id === (int) $sesion->usuario->empresa_id;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SesionUsuario $sesion): bool
    {
        return false;
    }

    public function delete(User $user, SesionUsuario $sesion): bool
    {
        if ($sesion->usuario_id === $user->id) {
            return true;
        }

        return ($user->hasPermission('eliminar-sesiones_usuarios')
            || $user->hasPermission('eliminar-usuarios')
            || $user->hasPermission('sesiones_usuarios.destroy'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador'])
            && $sesion->usuario !== null
            && (int) $user->empresa_id === (int) $sesion->usuario->empresa_id;
    }
}
