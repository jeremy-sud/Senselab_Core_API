<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ConciliacionBancaria;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConciliacionBancaria>
 */
class ConciliacionBancariaFactory extends Factory
{
    protected $model = ConciliacionBancaria::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'cuenta_bancaria_id' => CuentaBancaria::factory(),
            'usuario_id' => null,
            'banco' => $this->faker->randomElement(['SINPE', 'BAC', 'BCR', 'BNCR']),
            'periodo_inicio' => now()->startOfMonth()->toDateString(),
            'periodo_fin' => now()->endOfMonth()->toDateString(),
            'saldo_banco' => '100000.00',
            'saldo_libros' => '100000.00',
            'diferencia' => '0.00',
            'total_extracto' => 0,
            'total_conciliados' => 0,
            'total_pendientes' => 0,
            'estado' => 'en_proceso',
            'resumen_matching' => [],
        ];
    }
}
