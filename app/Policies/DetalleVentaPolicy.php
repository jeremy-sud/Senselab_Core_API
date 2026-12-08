<?php

namespace App\Policies;

use App\Models\DetalleVenta;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class DetalleVentaPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-detalle_ventas')
            || $user->hasPermission('ver-ventas')
            || $user->hasPermission('detalle_ventas.index');
    }

    public function view(User $user, DetalleVenta $detalleVenta): bool
    {
        return ($user->hasPermission('ver-detalle_ventas')
            || $user->hasPermission('ver-ventas')
            || $user->hasPermission('detalle_ventas.show'))
            && $user->empresa_id === $detalleVenta->venta->empresa_id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-detalle_ventas')
            || $user->hasPermission('crear-ventas')
            || $user->hasPermission('detalle_ventas.store');
    }

    public function update(User $user, DetalleVenta $detalleVenta): bool
    {
        if ($detalleVenta->venta && $detalleVenta->venta->estado === 'Facturada') {
            return false;
        }

        return ($user->hasPermission('editar-detalle_ventas')
            || $user->hasPermission('editar-ventas')
            || $user->hasPermission('detalle_ventas.update'))
            && $user->empresa_id === $detalleVenta->venta->empresa_id;
    }

    public function delete(User $user, DetalleVenta $detalleVenta): bool
    {
        if ($detalleVenta->venta && $detalleVenta->venta->estado === 'Facturada') {
            return false;
        }

        return ($user->hasPermission('eliminar-detalle_ventas')
            || $user->hasPermission('eliminar-ventas')
            || $user->hasPermission('detalle_ventas.destroy'))
            && $user->empresa_id === $detalleVenta->venta->empresa_id;
    }
}
