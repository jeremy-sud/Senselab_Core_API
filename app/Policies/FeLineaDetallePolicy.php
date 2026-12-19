<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FeLineaDetalle;
use App\Models\Usuario;
use Illuminate\Auth\Access\HandlesAuthorization;

class FeLineaDetallePolicy extends BasePolicy
{
    use HandlesAuthorization;

    protected string $module = 'facturacion_electronica';

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(Usuario $user): bool
    {
        return $user->hasPermission('ver-facturacion_electronica');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(Usuario $user, \Illuminate\Database\Eloquent\Model $model): bool
    {
        if (! $model instanceof FeLineaDetalle || $model->comprobante === null) {
            return false;
        }

        if (! $user->hasPermission('ver-facturacion_electronica')) {
            return false;
        }

        // Verificar a través del comprobante
        return $model->comprobante->empresa_id === $user->empresa_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(Usuario $user): bool
    {
        return $user->hasPermission('crear-facturacion_electronica');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(Usuario $user, \Illuminate\Database\Eloquent\Model $model): bool
    {
        if (! $model instanceof FeLineaDetalle || $model->comprobante === null) {
            return false;
        }

        if (! $user->hasPermission('editar-facturacion_electronica')) {
            return false;
        }

        // No se puede editar si el comprobante está aceptado
        if ($model->comprobante->estado === 'aceptado') {
            return false;
        }

        return $model->comprobante->empresa_id === $user->empresa_id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(Usuario $user, \Illuminate\Database\Eloquent\Model $model): bool
    {
        if (! $model instanceof FeLineaDetalle || $model->comprobante === null) {
            return false;
        }

        if (! $user->hasPermission('eliminar-facturacion_electronica')) {
            return false;
        }

        // Solo se pueden eliminar líneas de comprobantes en borrador
        if ($model->comprobante->estado !== 'borrador') {
            return false;
        }

        return $model->comprobante->empresa_id === $user->empresa_id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(Usuario $user, \Illuminate\Database\Eloquent\Model $model): bool
    {
        if (! $model instanceof FeLineaDetalle || $model->comprobante === null) {
            return false;
        }

        return $user->hasPermission('editar-facturacion_electronica')
            && $model->comprobante->empresa_id === $user->empresa_id;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(Usuario $user, \Illuminate\Database\Eloquent\Model $model): bool
    {
        if (! $model instanceof FeLineaDetalle || $model->comprobante === null) {
            return false;
        }

        return $user->hasPermission('eliminar-facturacion_electronica')
            && $user->hasRole('Administrador')
            && $model->comprobante->empresa_id === $user->empresa_id;
    }
}
