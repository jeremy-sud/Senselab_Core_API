<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Cabys;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cabys>
 */
class CabysFactory extends Factory
{
    protected $model = Cabys::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'codigo' => $this->faker->unique()->numerify('#############'),
            'descripcion' => $this->faker->sentence(6),
            'impuesto_iva_predeterminado' => $this->faker->randomElement([0.00, 1.00, 2.00, 4.00, 13.00]),
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
