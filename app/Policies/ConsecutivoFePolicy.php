<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ConsecutivoFe;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ConsecutivoFePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-facturacion_electronica')
            || $user->hasPermission('ver-consecutivos_fe')
            || $user->hasPermission('consecutivos_fe.index');
    }

    public function view(User $user, ConsecutivoFe $consecutivo): bool
    {
        return ($user->hasPermission('ver-facturacion_electronica')
            || $user->hasPermission('ver-consecutivos_fe')
            || $user->hasPermission('consecutivos_fe.show'))
            && $user->empresa_id === $consecutivo->empresa_id;
    }

    public function create(User $user): bool
    {
        return ($user->hasPermission('crear-facturacion_electronica')
            || $user->hasPermission('crear-consecutivos_fe')
            || $user->hasPermission('consecutivos_fe.store'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function update(User $user, ConsecutivoFe $consecutivo): bool
    {
        return ($user->hasPermission('editar-facturacion_electronica')
            || $user->hasPermission('editar-consecutivos_fe')
            || $user->hasPermission('consecutivos_fe.update'))
            && $user->empresa_id === $consecutivo->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function delete(User $user, ConsecutivoFe $consecutivo): bool
    {
        if ($consecutivo->consecutivo_actual > $consecutivo->consecutivo_inicial) {
            return false;
        }

        return ($user->hasPermission('eliminar-facturacion_electronica')
            || $user->hasPermission('eliminar-consecutivos_fe')
            || $user->hasPermission('consecutivos_fe.destroy'))
            && $user->empresa_id === $consecutivo->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function obtenerSiguiente(User $user, ConsecutivoFe $consecutivo): bool
    {
        return ($user->hasPermission('crear-facturacion_electronica')
            || $user->hasPermission('consecutivos_fe.siguiente'))
            && $user->empresa_id === $consecutivo->empresa_id
            && $consecutivo->activo === true;
    }
}
