<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * RolPolicy - Gestión de autorización para Rol (tabla global de plataforma).
 *
 * Solo Super Administrador puede crear, modificar o eliminar roles globales.
 */
class RolPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'roles';

    public function create(Usuario $user): bool
    {
        return $user->hasRole('Super Administrador') && $this->hasPermission($user, 'crear');
    }

    public function update(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador') && $this->hasPermission($user, 'editar');
    }

    public function delete(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador') && $this->hasPermission($user, 'eliminar');
    }

    public function forceDelete(Usuario $user, Model $model): bool
    {
        return $user->hasRole('Super Administrador');
    }
}
