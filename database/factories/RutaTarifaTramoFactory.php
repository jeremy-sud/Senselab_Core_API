<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Ruta;
use App\Models\RutaParada;
use App\Models\RutaTarifaTramo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RutaTarifaTramo>
 */
class RutaTarifaTramoFactory extends Factory
{
    protected $model = RutaTarifaTramo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'ruta_id' => Ruta::factory(),
            'parada_origen_id' => RutaParada::factory(),
            'parada_destino_id' => RutaParada::factory(),
            'precio_general' => $this->faker->randomFloat(2, 500, 15000),
            'precio_adulto_mayor' => 0.00,
            'precio_estudiante' => $this->faker->randomFloat(2, 300, 10000),
            'precio_menor' => $this->faker->randomFloat(2, 250, 7500),
            'codigo_resolucion_aresep' => 'RE-' . $this->faker->numerify('####-IT-2026'),
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
