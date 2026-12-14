<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AsientoBloqueoTemporal;
use App\Models\Empresa;
use App\Models\HorarioRuta;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AsientoBloqueoTemporal>
 */
class AsientoBloqueoTemporalFactory extends Factory
{
    protected $model = AsientoBloqueoTemporal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'horario_ruta_id' => HorarioRuta::factory(),
            'asiento_numero' => (string) $this->faker->numberBetween(1, 50),
            'bus_asiento_id' => null,
            'parada_origen_id' => null,
            'parada_destino_id' => null,
            'token_bloqueo' => (string) Str::uuid(),
            'session_id' => Str::random(32),
            'usuario_id' => null,
            'cliente_id' => null,
            'ip_address' => $this->faker->ipv4(),
            'estado' => 'bloqueado',
            'bloqueado_en' => now(),
            'expira_en' => now()->addMinutes(10),
        ];
    }
}
