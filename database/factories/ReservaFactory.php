<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Reserva;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Reserva>
 */
class ReservaFactory extends Factory
{
    protected $model = Reserva::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = now()->addDays($this->faker->numberBetween(1, 30));

        return [
            'empresa_id' => Empresa::factory(),
            'cliente_id' => Cliente::factory(),
            'usuario_id' => Usuario::factory(),
            'servicio' => $this->faker->randomElement(['Consultoría ERP', 'Soporte Técnico', 'Capacitación DGT', 'Transporte Privado']),
            'fecha_inicio' => $inicio,
            'fecha_fin' => (clone $inicio)->addHours(2),
            'estado' => $this->faker->randomElement(['pendiente', 'confirmada', 'cancelada', 'completada']),
            'monto_total' => $this->faker->randomFloat(2, 10000, 150000),
            'notas' => $this->faker->optional()->sentence(),
        ];
    }
}
