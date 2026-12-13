<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Models\HaciendaComprobante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HaciendaComprobante>
 */
class HaciendaComprobanteFactory extends Factory
{
    protected $model = HaciendaComprobante::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'comprobante_id' => ComprobanteElectronicoFe::factory(),
            'empresa_id' => Empresa::factory(),
            'clave' => '506' . now()->format('dmy') . $this->faker->unique()->numerify('#########################################'),
            'tipo_comprobante' => '01',
            'estado' => 'pending',
            'xml_contenido' => null,
            'respuesta_hacienda' => null,
            'numero_secuencia' => '0010000101' . $this->faker->numerify('##########'),
            'fecha_respuesta' => null,
            'mensaje_error' => null,
            'metadatos' => [],
        ];
    }
}
