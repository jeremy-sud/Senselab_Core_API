<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Etiqueta;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EtiquetaPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-etiquetas')
            || $user->hasPermission('etiquetas.index');
    }

    public function view(User $user, Etiqueta $etiqueta): bool
    {
        return ($user->hasPermission('ver-etiquetas')
            || $user->hasPermission('etiquetas.show'))
            && $user->empresa_id === $etiqueta->empresa_id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-etiquetas')
            || $user->hasPermission('etiquetas.store');
    }

    public function update(User $user, Etiqueta $etiqueta): bool
    {
        return ($user->hasPermission('editar-etiquetas')
            || $user->hasPermission('etiquetas.update'))
            && $user->empresa_id === $etiqueta->empresa_id;
    }

    public function delete(User $user, Etiqueta $etiqueta): bool
    {
        return ($user->hasPermission('eliminar-etiquetas')
            || $user->hasPermission('etiquetas.destroy'))
            && $user->empresa_id === $etiqueta->empresa_id;
    }
}
