<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\TenantBillingCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantBillingCard>
 */
class TenantBillingCardFactory extends Factory
{
    protected $model = TenantBillingCard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'brand' => $this->faker->randomElement(['visa', 'mastercard', 'amex']),
            'last4' => $this->faker->numerify('####'),
            'exp_month' => str_pad((string) $this->faker->numberBetween(1, 12), 2, '0', STR_PAD_LEFT),
            'exp_year' => (string) $this->faker->numberBetween(2027, 2032),
            'holder' => $this->faker->name(),
            'stripe_payment_method_id' => null,
        ];
    }
}
