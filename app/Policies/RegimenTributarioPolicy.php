<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RegimenTributario;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class RegimenTributarioPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-regimenes_tributarios')
            || $user->hasPermission('ver-catalogos')
            || $user->hasPermission('regimenes_tributarios.index');
    }

    public function view(User $user, RegimenTributario $regimen): bool
    {
        return $user->hasPermission('ver-regimenes_tributarios')
            || $user->hasPermission('ver-catalogos')
            || $user->hasPermission('regimenes_tributarios.show');
    }

    public function create(User $user): bool
    {
        return ($user->hasPermission('crear-regimenes_tributarios')
            || $user->hasPermission('crear-catalogos')
            || $user->hasPermission('regimenes_tributarios.store'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function update(User $user, RegimenTributario $regimen): bool
    {
        return ($user->hasPermission('editar-regimenes_tributarios')
            || $user->hasPermission('editar-catalogos')
            || $user->hasPermission('regimenes_tributarios.update'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function delete(User $user, RegimenTributario $regimen): bool
    {
        return ($user->hasPermission('eliminar-regimenes_tributarios')
            || $user->hasPermission('eliminar-catalogos')
            || $user->hasPermission('regimenes_tributarios.destroy'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }
}
