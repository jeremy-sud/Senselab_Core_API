<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ConsecutivoFe;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** @extends BaseService<ConsecutivoFe> */
class ConsecutivoFeService extends BaseService
{
    /**
     * Tope máximo oficial de Hacienda CR para los 10 dígitos de secuencia de consecutivo
     */
    public const MAX_CONSECUTIVO_DGT = 9999999999;

    protected string $modelClass = ConsecutivoFe::class;

    protected array $defaultRelations = ['sucursal'];

    protected string $defaultOrderBy = 'tipo_comprobante';

    /**
     * @param Builder<ConsecutivoFe> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        $query->where('eliminado', false);

        if (!empty($filtros['sucursal_id'])) {
            $query->where('sucursal_id', $filtros['sucursal_id']);
        }

        $tipo = $filtros['tipo_comprobante'] ?? $filtros['tipo_documento_dgt'] ?? null;
        if (!empty($tipo)) {
            $query->where('tipo_comprobante', $tipo);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }
    }

    /**
     * @param Builder<ConsecutivoFe> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyOrdering(Builder $query, array $filtros): void
    {
        $query->orderBy('tipo_comprobante')->orderBy('prefijo');
    }

    /**
     * No permite modificar consecutivo_actual manualmente en actualizaciones regulares.
     *
     * @param ConsecutivoFe $model
     * @param array<string, mixed> $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        unset($data['consecutivo_actual']);
    }

    /**
     * Obtiene el siguiente consecutivo DGT de 20 dígitos de forma atómica (lockForUpdate).
     *
     * Valida tope máximo oficial 9999999999 (y consecutivo_final si se configuró) y marca
     * automáticamente el consecutivo como 'Agotado' al agotarse el rango.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function obtenerSiguiente(int $empresaId, array $params): array
    {
        $tipoComprobante = (string) ($params['tipo_comprobante'] ?? $params['tipo_documento_dgt'] ?? '01');
        $sucursalId = isset($params['sucursal_id']) ? (int) $params['sucursal_id'] : null;
        $prefijoFiltro = isset($params['prefijo']) && $params['prefijo'] !== '' ? (string) $params['prefijo'] : null;
        $autoCrear = (bool) ($params['auto_crear'] ?? false);

        return DB::transaction(function () use ($empresaId, $tipoComprobante, $sucursalId, $prefijoFiltro, $autoCrear): array {
            $query = ConsecutivoFe::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('tipo_comprobante', $tipoComprobante)
                ->where('activo', true)
                ->where('estado', ConsecutivoFe::ESTADO_ACTIVO)
                ->where('eliminado', false)
                ->lockForUpdate();

            if ($sucursalId !== null && $sucursalId > 0) {
                $query->where('sucursal_id', $sucursalId);
            }

            if ($prefijoFiltro !== null) {
                $query->where('prefijo', $prefijoFiltro);
            }

            /** @var ConsecutivoFe|null $consecutivo */
            $consecutivo = $query->first();

            if (!$consecutivo && $autoCrear) {
                $consecutivo = $this->asegurarConsecutivoInicial($empresaId, $tipoComprobante, $sucursalId);
            }

            if (!$consecutivo) {
                throw new BusinessException(
                    "No hay consecutivo activo disponible para el tipo de documento {$tipoComprobante}"
                );
            }

            $siguienteNumero = max(1, (int) $consecutivo->consecutivo_actual);
            $limiteMaximo = self::MAX_CONSECUTIVO_DGT;
            if ($consecutivo->consecutivo_final !== null && (int) $consecutivo->consecutivo_final > 0) {
                $limiteMaximo = min($limiteMaximo, (int) $consecutivo->consecutivo_final);
            }

            // Si ya excedió el tope permitido, marcar como Agotado y bloquear emisión
            if ($siguienteNumero > $limiteMaximo) {
                $consecutivo->update([
                    'estado' => ConsecutivoFe::ESTADO_AGOTADO,
                    'activo' => false,
                ]);

                throw HaciendaException::consecutivoAgotado($tipoComprobante);
            }

            $nuevoActual = $siguienteNumero + 1;
            $updates = ['consecutivo_actual' => $nuevoActual];

            // Si acabamos de emitir el último número válido del rango, auto-marcar Agotado
            if ($siguienteNumero >= $limiteMaximo) {
                $updates['estado'] = ConsecutivoFe::ESTADO_AGOTADO;
                $updates['activo'] = false;
            }

            DB::table('consecutivos_fe')
                ->where('id', $consecutivo->id)
                ->update($updates);

            $consecutivoCompleto = $this->formatearConsecutivoDgt20($consecutivo, $tipoComprobante, $siguienteNumero);

            return [
                'consecutivo_id' => $consecutivo->id,
                'tipo_comprobante' => $consecutivo->tipo_comprobante,
                'tipo_documento_dgt' => $consecutivo->tipo_comprobante,
                'prefijo' => $consecutivo->prefijo,
                'numero' => $siguienteNumero,
                'consecutivo_completo' => $consecutivoCompleto,
            ];
        });
    }

    /**
     * Formatear consecutivo oficial de 20 dígitos DGT:
     * BBB (3 dígitos sucursal) + TTTTT (5 dígitos terminal) + TT (2 dígitos tipo) + CCCCCCCCCC (10 dígitos secuencia)
     */
    protected function formatearConsecutivoDgt20(ConsecutivoFe $consecutivo, string $tipoComprobante, int $numero): string
    {
        $prefijo = trim((string) ($consecutivo->prefijo ?? ''));
        $secuencia10 = str_pad((string) $numero, 10, '0', STR_PAD_LEFT);

        if (strlen($prefijo) === 10 && ctype_digit($prefijo)) {
            return $prefijo . $secuencia10;
        }

        $sucursal3 = str_pad((string) max(1, ((int) $consecutivo->sucursal_id) % 1000), 3, '0', STR_PAD_LEFT);
        $terminal5 = '00001';
        $tipo2 = str_pad(substr(preg_replace('/\D/', '', $tipoComprobante) ?? '01', 0, 2), 2, '0', STR_PAD_LEFT);

        return $sucursal3 . $terminal5 . $tipo2 . $secuencia10;
    }

    /**
     * Aprovisiona un registro ConsecutivoFe inicial bajo lock cuando una empresa aún no tiene serie configurada.
     */
    protected function asegurarConsecutivoInicial(int $empresaId, string $tipoComprobante, ?int $sucursalId): ConsecutivoFe
    {
        $resolvedSucursalId = $sucursalId;
        if ($resolvedSucursalId === null || $resolvedSucursalId <= 0) {
            $resolvedSucursalId = (int) (Sucursal::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->value('id') ?? 0);
        }

        if ($resolvedSucursalId <= 0) {
            $sucursal = Sucursal::createForTenant($empresaId, [
                'nombre' => 'Sucursal Principal',
                'codigo_sucursal' => '001',
                'activo' => true,
            ]);
            $resolvedSucursalId = (int) $sucursal->id;
        }

        // Determinar el mayor consecutivo ya emitido en BD para no colisionar nunca con comprobantes existentes
        $ultimoEmitido = $this->obtenerUltimoNumeroEmitido($empresaId, $tipoComprobante);
        $inicio = max(1, $ultimoEmitido + 1);

        $sucursal3 = str_pad((string) max(1, $resolvedSucursalId % 1000), 3, '0', STR_PAD_LEFT);
        $tipo2 = str_pad(substr(preg_replace('/\D/', '', $tipoComprobante) ?? '01', 0, 2), 2, '0', STR_PAD_LEFT);

        // Revisar si ya existe un registro inactivo/eliminado para esa llave única (empresa, sucursal, tipo)
        $existente = ConsecutivoFe::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('sucursal_id', $resolvedSucursalId)
            ->where('tipo_comprobante', $tipoComprobante)
            ->lockForUpdate()
            ->first();

        if ($existente) {
            if ($existente->estado === ConsecutivoFe::ESTADO_AGOTADO) {
                throw HaciendaException::consecutivoAgotado($tipoComprobante);
            }

            $existente->update([
                'consecutivo_actual' => max((int) $existente->consecutivo_actual, $inicio),
                'activo' => true,
                'estado' => ConsecutivoFe::ESTADO_ACTIVO,
                'eliminado' => false,
            ]);

            return $existente;
        }

        return ConsecutivoFe::createForTenant($empresaId, [
            'sucursal_id' => $resolvedSucursalId,
            'tipo_comprobante' => $tipoComprobante,
            'prefijo' => "{$sucursal3}00001{$tipo2}",
            'consecutivo_actual' => $inicio,
            'consecutivo_inicial' => 1,
            'consecutivo_final' => self::MAX_CONSECUTIVO_DGT,
            'activo' => true,
            'estado' => ConsecutivoFe::ESTADO_ACTIVO,
            'eliminado' => false,
        ]);
    }

    /**
     * Obtener el máximo número de secuencia (últimos 10 dígitos) ya emitido para empresa + tipo
     */
    protected function obtenerUltimoNumeroEmitido(int $empresaId, string $tipoComprobante): int
    {
        $consecutivos = ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('tipo_documento', $tipoComprobante)
            ->pluck('consecutivo');

        $max = 0;
        foreach ($consecutivos as $valor) {
            $digitos = preg_replace('/\D/', '', (string) $valor) ?? '';
            if ($digitos === '') {
                continue;
            }
            $seq = (int) substr($digitos, -10);
            if ($seq > $max) {
                $max = $seq;
            }
        }

        return $max;
    }

    /**
     * Avanzar el consecutivo actual (prohíbe retroceder por debajo del actual o del último emitido en BD)
     */
    public function resetear(ConsecutivoFe $consecutivo, int $nuevoConsecutivo): ConsecutivoFe
    {
        return DB::transaction(function () use ($consecutivo, $nuevoConsecutivo): ConsecutivoFe {
            /** @var ConsecutivoFe $locked */
            $locked = ConsecutivoFe::withoutGlobalScopes()
                ->where('id', $consecutivo->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($nuevoConsecutivo < 1 || $nuevoConsecutivo > self::MAX_CONSECUTIVO_DGT) {
                throw new BusinessException(
                    'El nuevo consecutivo debe estar entre 1 y ' . self::MAX_CONSECUTIVO_DGT . '.'
                );
            }

            $ultimoEmitido = $this->obtenerUltimoNumeroEmitido((int) $locked->empresa_id, (string) $locked->tipo_comprobante);
            $pisoMinimo = max((int) $locked->consecutivo_actual, $ultimoEmitido + 1);

            if ($nuevoConsecutivo < $pisoMinimo) {
                throw new BusinessException(
                    "No se permite retroceder el consecutivo por debajo del último número autorizado/emitido ({$pisoMinimo})."
                );
            }

            if ($locked->consecutivo_final !== null && $nuevoConsecutivo > (int) $locked->consecutivo_final) {
                throw new BusinessException(
                    'El nuevo consecutivo supera el consecutivo_final autorizado.'
                );
            }

            $locked->update(['consecutivo_actual' => $nuevoConsecutivo]);

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * @return Collection<int, ConsecutivoFe>
     */
    public function porTipoDocumento(int $empresaId, string $tipoDocumentoDgt): Collection
    {
        /** @var Collection<int, ConsecutivoFe> */
        return ConsecutivoFe::where('empresa_id', $empresaId)
            ->where('tipo_comprobante', $tipoDocumentoDgt)
            ->where('eliminado', false)
            ->orderBy('prefijo')
            ->get();
    }

    public function marcarAgotado(ConsecutivoFe $consecutivo): ConsecutivoFe
    {
        $consecutivo->update([
            'estado' => ConsecutivoFe::ESTADO_AGOTADO,
            'activo' => false,
        ]);

        return $consecutivo;
    }

    public function activar(ConsecutivoFe $consecutivo): ConsecutivoFe
    {
        $consecutivo->update([
            'estado' => ConsecutivoFe::ESTADO_ACTIVO,
            'activo' => true,
        ]);

        return $consecutivo;
    }

    /**
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function resumenPorEstado(int $empresaId): \Illuminate\Support\Collection
    {
        return ConsecutivoFe::where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->select('estado', DB::raw('count(*) as total'))
            ->groupBy('estado')
            ->get();
    }
}
