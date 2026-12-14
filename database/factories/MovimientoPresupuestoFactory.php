<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DetallePresupuesto;
use App\Models\Empresa;
use App\Models\MovimientoPresupuesto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MovimientoPresupuesto>
 */
class MovimientoPresupuestoFactory extends Factory
{
    protected $model = MovimientoPresupuesto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'sucursal_id' => null,
            'detalle_presupuesto_id' => DetallePresupuesto::factory(),
            'monto' => $this->faker->randomFloat(2, 1000, 500000),
            'fecha' => now()->toDateString(),
            'descripcion' => $this->faker->sentence(5),
            'tipo' => 'ejecucion',
            'referencia_tipo' => null,
            'referencia_id' => null,
            'activo' => true,
            'eliminado' => false,
        ];
    }
}
