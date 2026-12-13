<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\TenantDomain;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantDomain>
 */
class TenantDomainFactory extends Factory
{
    protected $model = TenantDomain::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'domain' => $this->faker->unique()->domainWord() . '-' . $this->faker->unique()->numerify('####') . '.senselab.test',
            'status' => 'pending',
            'ssl_enabled' => false,
            'type' => 'custom',
            'cname_target' => 'api.scisenselab.com',
            'verified_at' => null,
        ];
    }
}
