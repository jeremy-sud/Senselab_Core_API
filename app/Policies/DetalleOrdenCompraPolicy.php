<?php

namespace App\Policies;

use App\Models\DetalleOrdenCompra;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class DetalleOrdenCompraPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-detalle_ordenes_compra')
            || $user->hasPermission('ver-ordenes_compra')
            || $user->hasPermission('detalle_ordenes_compra.index');
    }

    public function view(User $user, DetalleOrdenCompra $detalleOrden): bool
    {
        return ($user->hasPermission('ver-detalle_ordenes_compra')
            || $user->hasPermission('ver-ordenes_compra')
            || $user->hasPermission('detalle_ordenes_compra.show'))
            && $user->empresa_id === $detalleOrden->ordenCompra->empresa_id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-detalle_ordenes_compra')
            || $user->hasPermission('crear-ordenes_compra')
            || $user->hasPermission('detalle_ordenes_compra.store');
    }

    public function update(User $user, DetalleOrdenCompra $detalleOrden): bool
    {
        if ($detalleOrden->ordenCompra &&
            in_array($detalleOrden->ordenCompra->estado, ['Aprobada', 'Recibida', 'Cancelada'], true)) {
            return false;
        }

        return ($user->hasPermission('editar-detalle_ordenes_compra')
            || $user->hasPermission('editar-ordenes_compra')
            || $user->hasPermission('detalle_ordenes_compra.update'))
            && $user->empresa_id === $detalleOrden->ordenCompra->empresa_id;
    }

    public function delete(User $user, DetalleOrdenCompra $detalleOrden): bool
    {
        if ($detalleOrden->ordenCompra &&
            in_array($detalleOrden->ordenCompra->estado, ['Aprobada', 'Recibida', 'Cancelada'], true)) {
            return false;
        }

        return ($user->hasPermission('eliminar-detalle_ordenes_compra')
            || $user->hasPermission('eliminar-ordenes_compra')
            || $user->hasPermission('detalle_ordenes_compra.destroy'))
            && $user->empresa_id === $detalleOrden->ordenCompra->empresa_id;
    }
}
