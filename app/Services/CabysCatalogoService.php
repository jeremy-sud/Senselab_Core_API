<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cabys;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CabysCatalogoService
{
    /** @var array<int, string> */
    private const SORTABLE_FIELDS = ['id', 'codigo', 'descripcion', 'impuesto_iva_predeterminado', 'activo', 'creado_en'];

    public function __construct(
        private readonly ?CostaRicaPublicApiService $publicApiService = null
    ) {
    }

    /**
     * Listado paginado con filtros y ordenamiento estrictamente whitelisted (SEC-15).
     *
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, Cabys>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Cabys::where('eliminado', 0);

        if (!empty($filtros['buscar']) && is_string($filtros['buscar'])) {
            $buscar = $filtros['buscar'];
            $query->where(function ($q) use ($buscar): void {
                $q->where('codigo', 'like', "%{$buscar}%")
                    ->orWhere('descripcion', 'like', "%{$buscar}%");
            });
        }

        if (!empty($filtros['codigo'])) {
            $query->where('codigo', $filtros['codigo']);
        }

        if (isset($filtros['impuesto_iva']) && $filtros['impuesto_iva'] !== '') {
            $query->where('impuesto_iva_predeterminado', $filtros['impuesto_iva']);
        }

        if (isset($filtros['activo']) && $filtros['activo'] !== '') {
            $query->where('activo', $filtros['activo']);
        }

        $requestedSort = is_string($filtros['sort_by'] ?? null) ? $filtros['sort_by'] : 'codigo';
        $sortBy = in_array($requestedSort, self::SORTABLE_FIELDS, true) ? $requestedSort : 'codigo';
        $sortOrder = strtolower((string) ($filtros['sort_order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): Cabys
    {
        return Cabys::create($data);
    }

    public function obtenerPorId(int $id): Cabys
    {
        return Cabys::where('id', $id)->where('eliminado', 0)->firstOrFail();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Cabys $caby, array $data): Cabys
    {
        $caby->update($data);

        return $caby;
    }

    /**
     * @return array{deleted: bool, productos_count: int}
     */
    public function eliminar(Cabys $caby): array
    {
        $productosCount = $caby->productos()->count();
        if ($productosCount > 0) {
            return ['deleted' => false, 'productos_count' => $productosCount];
        }

        $caby->update(['eliminado' => 1, 'activo' => 0]);

        return ['deleted' => true, 'productos_count' => 0];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Cabys>
     */
    public function buscar(string $termino, int $limit = 50): \Illuminate\Database\Eloquent\Collection
    {
        return Cabys::where('eliminado', 0)
            ->where('activo', 1)
            ->where(function ($q) use ($termino): void {
                $q->where('codigo', 'like', "%{$termino}%")
                    ->orWhere('descripcion', 'like', "%{$termino}%");
            })
            ->orderBy('codigo')
            ->limit($limit)
            ->get();
    }

    /**
     * Listar códigos CAByS por prefijo de categoría CAByS (ej. 0..9, 43, etc.) o categoría de producto.
     *
     * @return LengthAwarePaginator<int, Cabys>
     */
    public function porCategoria(string $categoriaId, int $perPage = 25): LengthAwarePaginator
    {
        $prefix = trim($categoriaId);

        return Cabys::query()
            ->where('activo', true)
            ->where('eliminado', false)
            ->where('codigo', 'like', "{$prefix}%")
            ->orderBy('codigo')
            ->paginate($perPage);
    }

    /**
     * Buscar un CAByS por ID local o código CAByS. Si recibe un código de 13 dígitos ausente
     * en la tabla local, realiza fallback en vivo contra Hacienda (/fe/cabys) e hidrata `cabys`.
     */
    public function obtenerOHidratar(string $identificador): ?Cabys
    {
        $clean = trim($identificador);
        if ($clean === '') {
            return null;
        }

        // 1. Buscar primero por código exacto si tiene longitud de código CAByS (>= 9 dígitos)
        if (ctype_digit($clean) && strlen($clean) >= 9) {
            $localByCode = Cabys::where('codigo', $clean)
                ->where('eliminado', 0)
                ->first();

            if ($localByCode instanceof Cabys) {
                return $localByCode;
            }

            // Fallback vivo contra Hacienda (/fe/cabys) para códigos de 13 dígitos
            if (strlen($clean) === 13) {
                $api = $this->publicApiService ?? app(CostaRicaPublicApiService::class);
                $consulta = $api->consultarCabys(null, $clean, 1, true);
                if (($consulta['found'] ?? false) === true) {
                    return Cabys::where('codigo', $clean)->where('eliminado', 0)->first();
                }
            }

            return null;
        }

        // 2. Buscar por ID primario o código corto
        return Cabys::where('eliminado', 0)
            ->where(static function ($query) use ($clean): void {
                if (ctype_digit($clean)) {
                    $query->where('id', (int) $clean)->orWhere('codigo', $clean);
                } else {
                    $query->where('codigo', $clean);
                }
            })
            ->first();
    }
}
