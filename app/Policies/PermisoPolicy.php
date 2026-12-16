<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * PermisoPolicy - Gestión de autorización para Permiso (tabla global de plataforma).
 *
 * Solo Super Administrador puede crear, modificar o eliminar permisos globales.
 */
class PermisoPolicy extends BasePolicy
{
    /**
     * Prefijo del permiso
     *
     * @var string
     */
    protected string $permission = 'permisos';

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
