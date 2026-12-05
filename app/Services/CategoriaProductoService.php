<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoriaProducto;
use Illuminate\Support\Facades\DB;

class CategoriaProductoService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): CategoriaProducto
    {
        return DB::transaction(static fn (): CategoriaProducto => CategoriaProducto::create($data));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(CategoriaProducto $categoria, array $data): CategoriaProducto
    {
        return DB::transaction(static function () use ($categoria, $data): CategoriaProducto {
            $categoria->update($data);

            return $categoria->fresh() ?? $categoria;
        });
    }

    public function eliminar(CategoriaProducto $categoria): bool
    {
        return DB::transaction(static fn (): bool => (bool) $categoria->delete());
    }
}
