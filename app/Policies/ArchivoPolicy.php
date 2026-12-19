<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Archivo;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ArchivoPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-archivos')
            || $user->hasPermission('archivos.index');
    }

    public function view(User $user, Archivo $archivo): bool
    {
        return ($user->hasPermission('ver-archivos')
            || $user->hasPermission('archivos.show'))
            && $user->empresa_id === $archivo->empresa_id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-archivos')
            || $user->hasPermission('archivos.store');
    }

    public function update(User $user, Archivo $archivo): bool
    {
        return ($user->hasPermission('editar-archivos')
            || $user->hasPermission('archivos.update'))
            && $user->empresa_id === $archivo->empresa_id;
    }

    public function delete(User $user, Archivo $archivo): bool
    {
        if ($archivo->usuario_id === $user->id) {
            return true;
        }

        return ($user->hasPermission('eliminar-archivos')
            || $user->hasPermission('archivos.destroy'))
            && $user->empresa_id === $archivo->empresa_id
            && $user->hasAnyRole(['Administrador', 'Super Administrador']);
    }

    public function descargar(User $user, Archivo $archivo): bool
    {
        return ($user->hasPermission('ver-archivos')
            || $user->hasPermission('archivos.descargar'))
            && $user->empresa_id === $archivo->empresa_id;
    }
}
