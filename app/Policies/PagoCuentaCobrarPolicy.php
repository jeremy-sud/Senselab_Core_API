<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PagoCuentaCobrar;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PagoCuentaCobrarPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-cuentas_por_cobrar')
            || $user->hasPermission('ver-pagos_cuentas_cobrar')
            || $user->hasPermission('pagos_cuentas_cobrar.index');
    }

    public function view(User $user, PagoCuentaCobrar $pago): bool
    {
        return ($user->hasPermission('ver-cuentas_por_cobrar')
            || $user->hasPermission('ver-pagos_cuentas_cobrar')
            || $user->hasPermission('pagos_cuentas_cobrar.show'))
            && $pago->cuentaPorCobrar !== null
            && (int) $user->empresa_id === (int) $pago->cuentaPorCobrar->getAttribute('empresa_id');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-cuentas_por_cobrar')
            || $user->hasPermission('crear-pagos_cuentas_cobrar')
            || $user->hasPermission('pagos_cuentas_cobrar.store');
    }

    public function update(User $user, PagoCuentaCobrar $pago): bool
    {
        if ($pago->getAttribute('estado') === 'Aplicado') {
            return false;
        }

        return ($user->hasPermission('editar-cuentas_por_cobrar')
            || $user->hasPermission('editar-pagos_cuentas_cobrar')
            || $user->hasPermission('pagos_cuentas_cobrar.update'))
            && $pago->cuentaPorCobrar !== null
            && (int) $user->empresa_id === (int) $pago->cuentaPorCobrar->getAttribute('empresa_id');
    }

    public function delete(User $user, PagoCuentaCobrar $pago): bool
    {
        $diasLimite = 30;
        $diasTranscurridos = abs((float) now()->diffInDays($pago->fecha_pago));

        if ($diasTranscurridos > $diasLimite) {
            return false;
        }

        return ($user->hasPermission('eliminar-cuentas_por_cobrar')
            || $user->hasPermission('eliminar-pagos_cuentas_cobrar')
            || $user->hasPermission('pagos_cuentas_cobrar.destroy'))
            && $pago->cuentaPorCobrar !== null
            && (int) $user->empresa_id === (int) $pago->cuentaPorCobrar->getAttribute('empresa_id');
    }
}
