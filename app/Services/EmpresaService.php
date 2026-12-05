<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

class EmpresaService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): Empresa
    {
        return DB::transaction(static fn (): Empresa => Empresa::create($data));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Empresa $empresa, array $data): Empresa
    {
        return DB::transaction(static function () use ($empresa, $data): Empresa {
            $empresa->update($data);

            return $empresa->fresh() ?? $empresa;
        });
    }

    public function eliminar(Empresa $empresa): bool
    {
        return DB::transaction(static function () use ($empresa): bool {
            $empresa->update([
                'activo' => false,
                'eliminado' => true,
            ]);

            return true;
        });
    }
}
