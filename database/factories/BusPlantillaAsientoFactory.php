<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\BusPlantillaAsiento;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusPlantillaAsiento>
 */
class BusPlantillaAsientoFactory extends Factory
{
    protected $model = BusPlantillaAsiento::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nombre' => 'Plantilla ' . $this->faker->word() . ' ' . $this->faker->word(),
            'descripcion' => $this->faker->sentence(),
            'pisos' => 1,
            'total_asientos' => 40,
            'filas_piso_1' => 10,
            'columnas_piso_1' => 4,
            'filas_piso_2' => 0,
            'columnas_piso_2' => 0,
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
