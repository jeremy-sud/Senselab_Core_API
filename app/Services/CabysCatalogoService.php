<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cabys;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CabysCatalogoService
{
    public function __construct(
        private readonly ?CostaRicaPublicApiService $publicApiService = null
    ) {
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
