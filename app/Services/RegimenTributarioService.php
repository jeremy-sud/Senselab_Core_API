<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RegimenTributario;
use Illuminate\Support\Facades\DB;

class RegimenTributarioService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): RegimenTributario
    {
        return DB::transaction(static fn (): RegimenTributario => RegimenTributario::create($data));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(RegimenTributario $regimen, array $data): RegimenTributario
    {
        return DB::transaction(static function () use ($regimen, $data): RegimenTributario {
            $regimen->update($data);

            return $regimen->fresh() ?? $regimen;
        });
    }

    public function eliminar(RegimenTributario $regimen): bool
    {
        return DB::transaction(static function () use ($regimen): bool {
            $regimen->update([
                'eliminado' => true,
                'activo' => false,
            ]);

            return true;
        });
    }
}
