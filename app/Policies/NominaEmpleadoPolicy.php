<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\NominaEmpleado;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class NominaEmpleadoPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-nomina')
            || $user->hasPermission('ver-nomina_empleados')
            || $user->hasPermission('nomina_empleados.index');
    }

    public function view(User $user, NominaEmpleado $nomina): bool
    {
        $empleado = $user->getAttribute('empleado');
        if ($empleado instanceof \App\Models\Empleado && $empleado->id === $nomina->empleado_id) {
            return true;
        }

        return ($user->hasPermission('ver-nomina')
            || $user->hasPermission('ver-nomina_empleados')
            || $user->hasPermission('nomina_empleados.show'))
            && $nomina->empleado
            && $user->empresa_id === $nomina->empleado->empresa_id;
    }

    public function create(User $user): bool
    {
        return ($user->hasPermission('crear-nomina')
            || $user->hasPermission('crear-nomina_empleados')
            || $user->hasPermission('nomina_empleados.store'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'RRHH']);
    }

    public function update(User $user, NominaEmpleado $nomina): bool
    {
        if ($nomina->getAttribute('estado') === 'Pagada') {
            return false;
        }

        return ($user->hasPermission('editar-nomina')
            || $user->hasPermission('editar-nomina_empleados')
            || $user->hasPermission('nomina_empleados.update'))
            && $nomina->empleado
            && $user->empresa_id === $nomina->empleado->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'RRHH']);
    }

    public function delete(User $user, NominaEmpleado $nomina): bool
    {
        if ($nomina->getAttribute('estado') === 'Pagada') {
            return false;
        }

        return ($user->hasPermission('eliminar-nomina')
            || $user->hasPermission('eliminar-nomina_empleados')
            || $user->hasPermission('nomina_empleados.destroy'))
            && $nomina->empleado
            && $user->empresa_id === $nomina->empleado->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }
}
