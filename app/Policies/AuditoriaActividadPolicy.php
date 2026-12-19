<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AuditoriaActividad;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AuditoriaActividadPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return ($user->hasPermission('ver-auditoria_actividades')
            || $user->hasPermission('ver-configuracion')
            || $user->hasPermission('auditoria_actividades.index'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Auditor']);
    }

    public function view(User $user, AuditoriaActividad $auditoria): bool
    {
        return ($user->hasPermission('ver-auditoria_actividades')
            || $user->hasPermission('ver-configuracion')
            || $user->hasPermission('auditoria_actividades.show'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Auditor'])
            && $user->empresa_id === $auditoria->empresa_id;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AuditoriaActividad $auditoria): bool
    {
        return false;
    }

    public function delete(User $user, AuditoriaActividad $auditoria): bool
    {
        return false;
    }

    public function exportar(User $user): bool
    {
        return ($user->hasPermission('ver-auditoria_actividades')
            || $user->hasPermission('auditoria_actividades.exportar'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Auditor']);
    }

    public function estadisticas(User $user): bool
    {
        return ($user->hasPermission('ver-auditoria_actividades')
            || $user->hasPermission('auditoria_actividades.estadisticas'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador', 'Auditor']);
    }
}
