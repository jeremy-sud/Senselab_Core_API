<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RolUsuario;
use App\Models\Usuario;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Database\Eloquent\Model;

class RolUsuarioPolicy extends BasePolicy
{
    use HandlesAuthorization;

    protected string $permission = 'usuarios';

    private function sameTenantOrSuperAdmin(Usuario $actor, Model $model): bool
    {
        if ($actor->hasRole('Super Administrador')) {
            return true;
        }

        if (!$model instanceof RolUsuario) {
            return false;
        }

        $target = $model->relationLoaded('usuario') ? $model->usuario : Usuario::find($model->usuario_id);

        return $target !== null && (int) $target->empresa_id === (int) $actor->empresa_id;
    }

    public function viewAny(Usuario $user): bool
    {
        return $user->hasPermission('ver-usuarios');
    }

    public function view(Usuario $user, Model $model): bool
    {
        return $user->hasPermission('ver-usuarios') && $this->sameTenantOrSuperAdmin($user, $model);
    }

    public function create(Usuario $user): bool
    {
        return $user->hasPermission('editar-usuarios');
    }

    public function update(Usuario $user, Model $model): bool
    {
        if (!$user->hasPermission('editar-usuarios') || !$this->sameTenantOrSuperAdmin($user, $model)) {
            return false;
        }

        if ($model instanceof RolUsuario && (int) $model->usuario_id === (int) $user->id) {
            return false;
        }

        return true;
    }

    public function delete(Usuario $user, Model $model): bool
    {
        if (!$user->hasPermission('editar-usuarios') || !$this->sameTenantOrSuperAdmin($user, $model)) {
            return false;
        }

        if ($model instanceof RolUsuario) {
            if ((int) $model->usuario_id === (int) $user->id) {
                return false;
            }

            $targetUser = Usuario::find($model->usuario_id);
            if ($targetUser && $targetUser->hasRole('Super Administrador') && !$user->hasRole('Super Administrador')) {
                return false;
            }
        }

        return true;
    }

    public function restore(Usuario $user, Model $model): bool
    {
        return $user->hasPermission('editar-usuarios') && $this->sameTenantOrSuperAdmin($user, $model);
    }

    public function forceDelete(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador') && $user->hasPermission('editar-usuarios');
    }
}
