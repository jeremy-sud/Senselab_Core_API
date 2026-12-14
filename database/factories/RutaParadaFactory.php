<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Ruta;
use App\Models\RutaParada;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RutaParada>
 */
class RutaParadaFactory extends Factory
{
    protected $model = RutaParada::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'ruta_id' => Ruta::factory(),
            'nombre' => 'Parada ' . $this->faker->city(),
            'codigo' => 'PAR-' . $this->faker->unique()->numerify('####'),
            'orden' => $this->faker->unique()->numberBetween(1, 50000),
            'ciudad' => $this->faker->city(),
            'direccion' => $this->faker->address(),
            'latitud' => $this->faker->latitude(8.0, 11.2),
            'longitud' => $this->faker->longitude(-85.9, -82.5),
            'distancia_km_origen' => $this->faker->randomFloat(2, 0, 250),
            'minutos_estimados_origen' => $this->faker->numberBetween(0, 300),
            'es_terminal' => false,
            'permite_abordaje' => true,
            'permite_bajada' => true,
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
