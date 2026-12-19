<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Notificacion;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class NotificacionPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Notificacion $notificacion): bool
    {
        return $notificacion->usuario_id === $user->id;
    }

    public function create(User $user): bool
    {
        return ($user->hasPermission('crear-notificaciones')
            || $user->hasPermission('notificaciones.store'))
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function update(User $user, Notificacion $notificacion): bool
    {
        return false;
    }

    public function delete(User $user, Notificacion $notificacion): bool
    {
        return $notificacion->usuario_id === $user->id;
    }

    public function marcarLeida(User $user, Notificacion $notificacion): bool
    {
        return $notificacion->usuario_id === $user->id;
    }
}
