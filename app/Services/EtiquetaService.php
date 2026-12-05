<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EntidadEtiqueta;
use App\Models\Etiqueta;
use Illuminate\Database\Eloquent\Collection;

class EtiquetaService
{
    /**
     * @return Collection<int, Etiqueta>
     */
    public function todas(): Collection
    {
        return Etiqueta::query()
            ->where('activo', true)
            ->where('eliminado', false)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * @return Collection<int, Etiqueta>
     */
    public function buscar(string $termino): Collection
    {
        $clean = trim($termino);

        return Etiqueta::query()
            ->where('eliminado', false)
            ->where('nombre', 'like', "%{$clean}%")
            ->orderBy('nombre')
            ->limit(50)
            ->get();
    }

    /**
     * Estadísticas de uso de etiquetas del tenant actual
     *
     * @return array<int, array{etiqueta_id: int, nombre: string, color_hex: ?string, total_asignaciones: int}>
     */
    public function estadisticas(): array
    {
        $etiquetas = Etiqueta::query()
            ->where('eliminado', false)
            ->orderBy('nombre')
            ->get();

        $conteos = EntidadEtiqueta::query()
            ->selectRaw('etiqueta_id, COUNT(*) as total')
            ->whereIn('etiqueta_id', $etiquetas->pluck('id')->all())
            ->groupBy('etiqueta_id')
            ->pluck('total', 'etiqueta_id');

        $resultado = [];
        foreach ($etiquetas as $etiqueta) {
            $resultado[] = [
                'etiqueta_id' => $etiqueta->id,
                'nombre' => (string) $etiqueta->nombre,
                'color_hex' => $etiqueta->color_hex,
                'total_asignaciones' => (int) ($conteos[$etiqueta->id] ?? 0),
            ];
        }

        usort($resultado, static fn (array $a, array $b): int => $b['total_asignaciones'] <=> $a['total_asignaciones']);

        return $resultado;
    }
}
