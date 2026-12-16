<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PagoCuentaPagar;
use App\Models\Usuario as User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PagoCuentaPagarPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ver-cuentas_por_pagar')
            || $user->hasPermission('ver-pagos_cuentas_pagar')
            || $user->hasPermission('pagos_cuentas_pagar.index');
    }

    public function view(User $user, PagoCuentaPagar $pago): bool
    {
        return ($user->hasPermission('ver-cuentas_por_pagar')
            || $user->hasPermission('ver-pagos_cuentas_pagar')
            || $user->hasPermission('pagos_cuentas_pagar.show'))
            && $pago->cuentaPorPagar !== null
            && (int) $user->empresa_id === (int) $pago->cuentaPorPagar->getAttribute('empresa_id');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crear-cuentas_por_pagar')
            || $user->hasPermission('crear-pagos_cuentas_pagar')
            || $user->hasPermission('pagos_cuentas_pagar.store');
    }

    public function update(User $user, PagoCuentaPagar $pago): bool
    {
        if ($pago->getAttribute('estado') === 'Aplicado') {
            return false;
        }

        return ($user->hasPermission('editar-cuentas_por_pagar')
            || $user->hasPermission('editar-pagos_cuentas_pagar')
            || $user->hasPermission('pagos_cuentas_pagar.update'))
            && $pago->cuentaPorPagar !== null
            && (int) $user->empresa_id === (int) $pago->cuentaPorPagar->getAttribute('empresa_id');
    }

    public function delete(User $user, PagoCuentaPagar $pago): bool
    {
        $diasLimite = 30;
        $diasTranscurridos = abs((float) now()->diffInDays($pago->fecha_pago));

        if ($diasTranscurridos > $diasLimite) {
            return false;
        }

        return ($user->hasPermission('eliminar-cuentas_por_pagar')
            || $user->hasPermission('eliminar-pagos_cuentas_pagar')
            || $user->hasPermission('pagos_cuentas_pagar.destroy'))
            && $pago->cuentaPorPagar !== null
            && (int) $user->empresa_id === (int) $pago->cuentaPorPagar->getAttribute('empresa_id');
    }
}
