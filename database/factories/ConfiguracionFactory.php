<?php

namespace Database\Factories;

use App\Models\Configuracion;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

class ConfiguracionFactory extends Factory
{
    protected $model = Configuracion::class;

    public function definition(): array
    {
        $tipoDato = $this->faker->randomElement([
            Configuracion::TIPO_STRING,
            Configuracion::TIPO_INTEGER,
            Configuracion::TIPO_FLOAT,
            Configuracion::TIPO_BOOLEAN,
            Configuracion::TIPO_JSON,
        ]);

        $valor = match ($tipoDato) {
            Configuracion::TIPO_INTEGER => (string) $this->faker->numberBetween(1, 1000),
            Configuracion::TIPO_FLOAT => (string) $this->faker->randomFloat(2, 1, 999),
            Configuracion::TIPO_BOOLEAN => $this->faker->randomElement(['true', 'false']),
            Configuracion::TIPO_JSON => json_encode(['enabled' => true], JSON_THROW_ON_ERROR),
            default => $this->faker->word(),
        };

        return [
            'empresa_id' => Empresa::factory(),
            'clave' => $this->faker->unique()->slug(2),
            'valor' => $valor,
            'tipo_dato' => $tipoDato,
            'descripcion' => $this->faker->optional()->sentence(),
        ];
    }
}
