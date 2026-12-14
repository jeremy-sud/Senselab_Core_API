<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\EntidadEtiqueta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Servicio transaccional para relaciones Entidad-Etiqueta (Regla 2).
 */
class EntidadEtiquetaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, EntidadEtiqueta>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = EntidadEtiqueta::where('eliminado', 0)
            ->with('etiqueta')
            ->whereHas('etiqueta', static function ($q) use ($empresaId): void {
                $q->where('empresa_id', $empresaId);
            });

        if (!empty($filtros['etiqueta_id'])) {
            $query->where('etiqueta_id', $filtros['etiqueta_id']);
        }
        if (!empty($filtros['entidad_tipo'])) {
            $query->where('entidad_tipo', $filtros['entidad_tipo']);
        }
        if (!empty($filtros['entidad_id'])) {
            $query->where('entidad_id', $filtros['entidad_id']);
        }

        return $query->paginate($perPage);
    }

    public function crear(int $etiquetaId, string $entidadTipo, int $entidadId): EntidadEtiqueta
    {
        return DB::transaction(static function () use ($etiquetaId, $entidadTipo, $entidadId): EntidadEtiqueta {
            $existente = EntidadEtiqueta::where('etiqueta_id', $etiquetaId)
                ->where('entidad_tipo', $entidadTipo)
                ->where('entidad_id', $entidadId)
                ->where('eliminado', 0)
                ->first();

            if ($existente !== null) {
                throw BusinessException::withCode('Esta etiqueta ya está asignada a esta entidad', 'ETIQUETA_DUPLICADA', 422);
            }

            return EntidadEtiqueta::create([
                'etiqueta_id' => $etiquetaId,
                'entidad_tipo' => $entidadTipo,
                'entidad_id' => $entidadId,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(EntidadEtiqueta $entidadEtiqueta, array $data): EntidadEtiqueta
    {
        $entidadEtiqueta->update($data);

        return $entidadEtiqueta;
    }

    public function eliminar(EntidadEtiqueta $entidadEtiqueta): void
    {
        $entidadEtiqueta->update(['eliminado' => 1, 'activo' => 0]);
    }

    /**
     * @param array<int, int> $etiquetaIds
     * @return array{asignadas: array<int, EntidadEtiqueta>, ya_existentes: array<int, int>}
     */
    public function asignarMultiples(array $etiquetaIds, string $entidadTipo, int $entidadId): array
    {
        return DB::transaction(static function () use ($etiquetaIds, $entidadTipo, $entidadId): array {
            $asignadas = [];
            $yaExistentes = [];

            foreach ($etiquetaIds as $etiquetaId) {
                $existente = EntidadEtiqueta::where('etiqueta_id', $etiquetaId)
                    ->where('entidad_tipo', $entidadTipo)
                    ->where('entidad_id', $entidadId)
                    ->where('eliminado', 0)
                    ->first();

                if ($existente !== null) {
                    $yaExistentes[] = (int) $etiquetaId;
                } else {
                    $asignadas[] = EntidadEtiqueta::create([
                        'etiqueta_id' => (int) $etiquetaId,
                        'entidad_tipo' => $entidadTipo,
                        'entidad_id' => $entidadId,
                    ]);
                }
            }

            return [
                'asignadas' => $asignadas,
                'ya_existentes' => $yaExistentes,
            ];
        });
    }

    /**
     * @param array<int, int> $etiquetaIds
     */
    public function removerMultiples(array $etiquetaIds, string $entidadTipo, int $entidadId): int
    {
        return DB::transaction(static function () use ($etiquetaIds, $entidadTipo, $entidadId): int {
            return EntidadEtiqueta::whereIn('etiqueta_id', $etiquetaIds)
                ->where('entidad_tipo', $entidadTipo)
                ->where('entidad_id', $entidadId)
                ->where('eliminado', 0)
                ->update(['eliminado' => 1, 'activo' => 0]);
        });
    }

    /**
     * @return Collection<int, EntidadEtiqueta>
     */
    public function porEntidad(int $empresaId, string $entidadTipo, int $entidadId): Collection
    {
        return EntidadEtiqueta::where('entidad_tipo', $entidadTipo)
            ->where('entidad_id', $entidadId)
            ->where('eliminado', 0)
            ->whereHas('etiqueta', static fn ($q) => $q->where('empresa_id', $empresaId))
            ->with('etiqueta')
            ->get();
    }

    /**
     * @return Collection<int, EntidadEtiqueta>
     */
    public function porEtiqueta(int $empresaId, int $etiquetaId, ?string $entidadTipo = null): Collection
    {
        $query = EntidadEtiqueta::where('etiqueta_id', $etiquetaId)
            ->where('eliminado', 0)
            ->whereHas('etiqueta', static fn ($q) => $q->where('empresa_id', $empresaId));

        if ($entidadTipo !== null && $entidadTipo !== '') {
            $query->where('entidad_tipo', $entidadTipo);
        }

        return $query->get();
    }

    /**
     * Sincroniza etiquetas de una entidad de forma atómica (DB::transaction).
     *
     * @param array<int, int> $etiquetaIds
     * @return array<int, EntidadEtiqueta>
     */
    public function sincronizar(array $etiquetaIds, string $entidadTipo, int $entidadId): array
    {
        return DB::transaction(static function () use ($etiquetaIds, $entidadTipo, $entidadId): array {
            EntidadEtiqueta::where('entidad_tipo', $entidadTipo)
                ->where('entidad_id', $entidadId)
                ->where('eliminado', 0)
                ->update(['eliminado' => 1, 'activo' => 0]);

            $nuevasEtiquetas = [];
            foreach ($etiquetaIds as $etiquetaId) {
                $nuevasEtiquetas[] = EntidadEtiqueta::create([
                    'etiqueta_id' => (int) $etiquetaId,
                    'entidad_tipo' => $entidadTipo,
                    'entidad_id' => $entidadId,
                ]);
            }

            return $nuevasEtiquetas;
        });
    }
}
