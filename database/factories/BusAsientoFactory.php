<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\BusAsiento;
use App\Models\BusPlantillaAsiento;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusAsiento>
 */
class BusAsientoFactory extends Factory
{
    protected $model = BusAsiento::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'plantilla_id' => BusPlantillaAsiento::factory(),
            'bus_id' => null,
            'piso' => 1,
            'fila' => $this->faker->numberBetween(1, 12),
            'columna' => $this->faker->numberBetween(1, 4),
            'tipo_elemento' => 'asiento',
            'numero_asiento' => str_pad((string) $this->faker->numberBetween(1, 60), 2, '0', STR_PAD_LEFT),
            'clase' => 'estandar',
            'ubicacion' => $this->faker->randomElement(['ventana', 'pasillo']),
            'es_asiento' => true,
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
