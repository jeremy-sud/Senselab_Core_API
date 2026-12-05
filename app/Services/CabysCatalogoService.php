<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cabys;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CabysCatalogoService
{
    /**
     * Listar códigos CAByS por prefijo de categoría CAByS (ej. 0..9, 43, etc.) o categoría de producto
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
}
