<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TenantBillingCard;
use App\Models\Usuario;

/**
 * Servicio para gestión de metadatos PCI-DSS seguros de la tarjeta vinculada al tenant (Regla 2).
 */
class TenantBillingCardService
{
    /**
     * Obtiene los metadatos de la tarjeta vinculada al inquilino autenticado, o null si no existe.
     *
     * @return array{
     *     has_card: bool,
     *     brand: string,
     *     last4: string,
     *     expDate: string,
     *     exp_month: string,
     *     exp_year: string,
     *     holder: string
     * }|null
     */
    public function getCard(Usuario $user): ?array
    {
        /** @var TenantBillingCard|null $card */
        $card = TenantBillingCard::withoutGlobalScopes()
            ->where('empresa_id', (int) $user->empresa_id)
            ->first();

        if ($card === null) {
            return null;
        }

        return $this->formatCard($card);
    }

    /**
     * Registra o actualiza los metadatos de tarjeta del inquilino (nunca almacena PAN ni CVC).
     *
     * @param  array{
     *     brand: string,
     *     last4: string,
     *     expDate: string,
     *     holder: string,
     *     stripe_payment_method_id?: string|null
     * }  $validated
     * @return array{
     *     has_card: bool,
     *     brand: string,
     *     last4: string,
     *     expDate: string,
     *     exp_month: string,
     *     exp_year: string,
     *     holder: string
     * }
     */
    public function saveCard(Usuario $user, array $validated): array
    {
        $empresaId = (int) $user->empresa_id;
        [$expMonth, $expYear] = $this->parseExpiry($validated['expDate']);

        /** @var TenantBillingCard|null $card */
        $card = TenantBillingCard::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->first();

        $attributes = [
            'brand' => strtolower(trim($validated['brand'])),
            'last4' => $validated['last4'],
            'exp_month' => $expMonth,
            'exp_year' => $expYear,
            'holder' => trim($validated['holder']),
            'stripe_payment_method_id' => isset($validated['stripe_payment_method_id'])
                && trim($validated['stripe_payment_method_id']) !== ''
                ? trim($validated['stripe_payment_method_id'])
                : $card?->stripe_payment_method_id,
        ];

        if ($card !== null) {
            $card->fill($attributes)->save();
            $card->refresh();
        } else {
            $card = TenantBillingCard::createForTenant($empresaId, $attributes);
        }

        return $this->formatCard($card);
    }

    /**
     * Desvincula (elimina) la tarjeta registrada del inquilino autenticado.
     */
    public function deleteCard(Usuario $user): bool
    {
        $deleted = TenantBillingCard::withoutGlobalScopes()
            ->where('empresa_id', (int) $user->empresa_id)
            ->delete();

        return $deleted > 0;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseExpiry(string $expDate): array
    {
        $parts = explode('/', trim($expDate), 2);
        $month = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
        $rawYear = $parts[1] ?? '';
        $year = strlen($rawYear) === 2 ? '20' . $rawYear : $rawYear;

        return [$month, $year];
    }

    /**
     * @return array{
     *     has_card: bool,
     *     brand: string,
     *     last4: string,
     *     expDate: string,
     *     exp_month: string,
     *     exp_year: string,
     *     holder: string
     * }
     */
    private function formatCard(TenantBillingCard $card): array
    {
        return [
            'has_card' => true,
            'brand' => $card->brand,
            'last4' => $card->last4,
            'expDate' => $card->exp_month . '/' . substr($card->exp_year, -2),
            'exp_month' => $card->exp_month,
            'exp_year' => $card->exp_year,
            'holder' => $card->holder,
        ];
    }
}
