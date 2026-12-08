<?php

namespace App\Policies;

use App\Models\TipoCambioHistorial;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TipoCambioHistorialPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Administrador', 'Super Administrador'])
            || $user->hasPermission('ver-tipos_cambio')
            || $user->hasPermission('tipos_cambio_historial.index');
    }

    public function view(User $user, TipoCambioHistorial $tipoCambio): bool
    {
        return $user->hasPermission('ver-tipos_cambio')
            || $user->hasPermission('tipos_cambio_historial.show');
    }

    public function create(User $user): bool
    {
        return ($user->hasPermission('crear-tipos_cambio')
            || $user->hasPermission('tipos_cambio_historial.store'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Tesorero']);
    }

    public function update(User $user, TipoCambioHistorial $tipoCambio): bool
    {
        $fechaCreacion = $tipoCambio->creado_en;
        if ($fechaCreacion && !$fechaCreacion->isToday()) {
            return false;
        }

        return ($user->hasPermission('editar-tipos_cambio')
            || $user->hasPermission('tipos_cambio_historial.update'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Tesorero']);
    }

    public function delete(User $user, TipoCambioHistorial $tipoCambio): bool
    {
        $fechaCreacion = $tipoCambio->creado_en;
        if ($fechaCreacion && !$fechaCreacion->isToday()) {
            return false;
        }

        return ($user->hasPermission('eliminar-tipos_cambio')
            || $user->hasPermission('tipos_cambio_historial.destroy'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }
}
