<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para Configuraciones clave-valor por empresa (Regla 2).
 */
class ConfiguracionService
{
    /**
     * @return Collection<int, Configuracion>
     */
    public function listarPorEmpresa(int $empresaId): Collection
    {
        return Configuracion::where('empresa_id', $empresaId)
            ->orderBy('clave', 'asc')
            ->get();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): Configuracion
    {
        $config = new Configuracion();
        $config->fill([
            'clave' => $data['clave'],
            'valor' => $data['valor'],
            'tipo_dato' => $data['tipo_dato'],
            'descripcion' => $data['descripcion'] ?? null,
        ]);
        $config->empresa_id = max(0, $empresaId);
        $config->save();

        return $config;
    }

    public function obtener(int $empresaId, int $id): Configuracion
    {
        return Configuracion::where('empresa_id', $empresaId)->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Configuracion $configuracion, array $data): Configuracion
    {
        $configuracion->update($data);

        return $configuracion;
    }

    public function eliminar(Configuracion $configuracion): void
    {
        $configuracion->delete();
    }

    public function porClave(int $empresaId, string $clave): ?Configuracion
    {
        return Configuracion::where('empresa_id', $empresaId)
            ->where('clave', $clave)
            ->first();
    }

    /**
     * @return array{clave: string, valor: mixed, tipo_dato: string}|null
     */
    public function obtenerValorTipado(int $empresaId, string $clave): ?array
    {
        $configuracion = $this->porClave($empresaId, $clave);
        if ($configuracion === null) {
            return null;
        }

        $valor = $configuracion->valor;
        switch ($configuracion->tipo_dato) {
            case 'numero':
            case 'integer':
            case 'float':
                $valor = is_numeric($valor) ? (float) $valor : $valor;
                break;
            case 'booleano':
            case 'boolean':
                $valor = filter_var($valor, FILTER_VALIDATE_BOOLEAN);
                break;
            case 'json':
            case 'array':
                $valor = is_string($valor) ? json_decode($valor, true) : $valor;
                break;
        }

        return [
            'clave' => (string) $configuracion->clave,
            'valor' => $valor,
            'tipo_dato' => (string) $configuracion->tipo_dato,
        ];
    }

    /**
     * Actualiza o crea múltiples configuraciones de la empresa en una transacción atómica.
     *
     * @param array<int, array{clave: string, valor: mixed, tipo_dato?: string, descripcion?: string|null}> $configuraciones
     */
    public function actualizarMultiples(int $empresaId, array $configuraciones): int
    {
        return DB::transaction(static function () use ($empresaId, $configuraciones): int {
            $actualizadas = 0;

            foreach ($configuraciones as $config) {
                $existing = Configuracion::where('empresa_id', $empresaId)
                    ->where('clave', $config['clave'])
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'valor' => $config['valor'],
                        'tipo_dato' => $config['tipo_dato'] ?? $existing->tipo_dato,
                        'descripcion' => $config['descripcion'] ?? $existing->descripcion,
                    ]);
                } else {
                    $nueva = new Configuracion();
                    $nueva->fill([
                        'clave' => $config['clave'],
                        'valor' => $config['valor'],
                        'tipo_dato' => $config['tipo_dato'] ?? 'string',
                        'descripcion' => $config['descripcion'] ?? null,
                    ]);
                    $nueva->empresa_id = max(0, $empresaId);
                    $nueva->save();
                }

                $actualizadas++;
            }

            return $actualizadas;
        });
    }
}
