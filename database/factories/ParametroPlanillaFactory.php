<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ParametroPlanilla;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ParametroPlanilla>
 */
class ParametroPlanillaFactory extends Factory
{
    protected $model = ParametroPlanilla::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vigente_desde' => '2026-01-01',
            'vigente_hasta' => null,
            'tipo' => $this->faker->randomElement([
                ParametroPlanilla::TIPO_CCSS_OBRERO,
                ParametroPlanilla::TIPO_CCSS_PATRONAL,
                ParametroPlanilla::TIPO_INS_RIESGOS,
                ParametroPlanilla::TIPO_LISR_TRAMO,
                ParametroPlanilla::TIPO_LISR_CREDITO,
                ParametroPlanilla::TIPO_PRESTACION,
                ParametroPlanilla::TIPO_CESANTIA_TRAMO,
            ]),
            'clave' => 'param_' . $this->faker->unique()->lexify('??????') . '_' . $this->faker->numberBetween(1, 9999),
            'nombre' => $this->faker->words(3, true),
            'porcentaje' => $this->faker->randomFloat(4, 0.5, 26.67),
            'monto_desde' => null,
            'monto_hasta' => null,
            'monto_fijo' => null,
            'orden' => $this->faker->numberBetween(1, 50),
            'descripcion' => $this->faker->optional()->sentence(),
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(fn (): array => ['activo' => false]);
    }
}
