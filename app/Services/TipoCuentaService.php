<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TipoCuenta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Servicio para Tipos de Cuenta Contable con whitelist anti-SQLi en sort_by (Regla 2 + SEC-15).
 */
class TipoCuentaService
{
    /** @var array<int, string> */
    private const SORTABLE_FIELDS = ['id', 'nombre', 'naturaleza', 'activo', 'creado_en'];

    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, TipoCuenta>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = TipoCuenta::where('eliminado', 0)->with('cuentasContables');

        if (!empty($filtros['naturaleza'])) {
            $query->where('naturaleza', $filtros['naturaleza']);
        }
        if (isset($filtros['activo']) && $filtros['activo'] !== '') {
            $query->where('activo', $filtros['activo']);
        }
        if (!empty($filtros['buscar']) && is_string($filtros['buscar'])) {
            $query->where('nombre', 'like', '%' . $filtros['buscar'] . '%');
        }

        $requestedSort = is_string($filtros['sort_by'] ?? null) ? $filtros['sort_by'] : 'nombre';
        $sortBy = in_array($requestedSort, self::SORTABLE_FIELDS, true) ? $requestedSort : 'nombre';
        $sortOrder = strtolower((string) ($filtros['sort_order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): TipoCuenta
    {
        return TipoCuenta::create($data);
    }

    public function obtener(int $id): TipoCuenta
    {
        return TipoCuenta::where('id', $id)
            ->where('eliminado', 0)
            ->with(['cuentasContables' => static function ($query): void {
                $query->where('eliminado', 0);
            }])
            ->firstOrFail();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(TipoCuenta $tipo, array $data): TipoCuenta
    {
        $tipo->update($data);

        return $tipo;
    }

    /**
     * @return array{deleted: bool, cuentas_count: int}
     */
    public function eliminar(TipoCuenta $tipo): array
    {
        $cuentasCount = $tipo->cuentasContables()->where('eliminado', 0)->count();
        if ($cuentasCount > 0) {
            return ['deleted' => false, 'cuentas_count' => $cuentasCount];
        }

        $tipo->update(['eliminado' => 1, 'activo' => 0]);

        return ['deleted' => true, 'cuentas_count' => 0];
    }

    /**
     * @return Collection<int, TipoCuenta>
     */
    public function porNaturaleza(string $naturaleza): Collection
    {
        return TipoCuenta::where('eliminado', 0)
            ->where('activo', 1)
            ->where('naturaleza', $naturaleza)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * @return Collection<int, TipoCuenta>
     */
    public function activos(): Collection
    {
        return TipoCuenta::where('eliminado', 0)
            ->where('activo', 1)
            ->orderBy('nombre')
            ->get();
    }
}
