<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Usuario;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Database\Eloquent\Model;

/**
 * RolPermisoPolicy - Solo Super Administrador puede alterar la matriz global roles_permisos.
 */
class RolPermisoPolicy extends BasePolicy
{
    use HandlesAuthorization;

    protected string $permission = 'roles';

    public function viewAny(Usuario $user): bool
    {
        return $user->hasPermission('ver-roles');
    }

    public function view(Usuario $user, Model $model): bool
    {
        return $user->hasPermission('ver-roles');
    }

    public function create(Usuario $user): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-roles');
    }

    public function update(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-roles');
    }

    public function delete(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-roles');
    }

    public function restore(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-roles');
    }

    public function forceDelete(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador');
    }

    public function assignPermissions(Usuario $user): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-roles');
    }

    public function syncPermissions(Usuario $user): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-roles');
    }
}
