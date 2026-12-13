<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\ExtractoBancarioLinea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExtractoBancarioLinea>
 */
class ExtractoBancarioLineaFactory extends Factory
{
    protected $model = ExtractoBancarioLinea::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fecha = now()->toDateString();
        $monto = number_format($this->faker->randomFloat(2, 1000, 250000), 2, '.', '');
        $ref = 'SINPE-' . $this->faker->unique()->numerify('######');

        return [
            'empresa_id' => Empresa::factory(),
            'cuenta_bancaria_id' => CuentaBancaria::factory(),
            'conciliacion_bancaria_id' => null,
            'movimiento_bancario_id' => null,
            'banco' => 'BAC',
            'fecha_movimiento' => $fecha,
            'tipo_movimiento' => 'transferencia_entrada',
            'numero_referencia' => $ref,
            'descripcion' => $this->faker->sentence(4),
            'monto' => $monto,
            'line_seq' => 1,
            'dedupe_hash' => hash('sha256', $ref . '|' . $monto . '|' . uniqid('', true)),
            'conciliado' => false,
            'fecha_conciliacion' => null,
        ];
    }
}
