<?php

declare(strict_types=1);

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
            && $detalleVenta->venta !== null
            && (int) $user->empresa_id === (int) $detalleVenta->venta->getAttribute('empresa_id');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-detalle_ventas')
            || $user->hasPermission('crear-ventas')
            || $user->hasPermission('detalle_ventas.store');
    }

    public function update(User $user, DetalleVenta $detalleVenta): bool
    {
        if ($detalleVenta->venta !== null && in_array($detalleVenta->venta->getAttribute('estado_venta') ?? $detalleVenta->venta->getAttribute('estado'), ['Facturada', 'facturada'], true)) {
            return false;
        }

        return ($user->hasPermission('editar-detalle_ventas')
            || $user->hasPermission('editar-ventas')
            || $user->hasPermission('detalle_ventas.update'))
            && $detalleVenta->venta !== null
            && (int) $user->empresa_id === (int) $detalleVenta->venta->getAttribute('empresa_id');
    }

    public function delete(User $user, DetalleVenta $detalleVenta): bool
    {
        if ($detalleVenta->venta !== null && in_array($detalleVenta->venta->getAttribute('estado_venta') ?? $detalleVenta->venta->getAttribute('estado'), ['Facturada', 'facturada'], true)) {
            return false;
        }

        return ($user->hasPermission('eliminar-detalle_ventas')
            || $user->hasPermission('eliminar-ventas')
            || $user->hasPermission('detalle_ventas.destroy'))
            && $detalleVenta->venta !== null
            && (int) $user->empresa_id === (int) $detalleVenta->venta->getAttribute('empresa_id');
    }
}
