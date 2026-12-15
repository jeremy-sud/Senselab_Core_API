<?php

namespace Database\Factories;

use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\HorarioRuta;
use App\Models\TiqueteDetalle;
use Illuminate\Database\Eloquent\Factories\Factory;

class TiqueteDetalleFactory extends Factory
{
    protected $model = TiqueteDetalle::class;

    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'detalle_venta_id' => DetalleVenta::factory(),
            'horario_ruta_id' => HorarioRuta::factory(),
            'asiento_numero' => (string) $this->faker->numberBetween(1, 50),
            'nombre_pasajero' => $this->faker->name(),
            'identificacion_pasajero' => $this->faker->numerify('#########'),
            'precio_final_tiquete' => $this->faker->randomFloat(2, 500, 15000),
            'estado' => $this->faker->randomElement(['Vendido', 'Usado', 'Cancelado']),
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
