<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\AsientoContable;
use App\Models\Configuracion;
use App\Models\CuentaContable;
use App\Support\Cache\TenantCacheVersion;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para gestionar Asientos Contables (Endurecido en FASE 49 — DOM-06).
 *
 * Garantiza:
 * - Secuencias atómicas por (empresa_id, anio) con SELECT ... FOR UPDATE sobre `secuencias_contables`.
 * - Integridad de partida doble con aritmética exacta `bcmath` (escala 2).
 * - Validación de cuentas hoja activas pertenecientes al tenant.
 * - Bloqueo de mutación/eliminación en asientos `Mayorizado` o períodos cerrados (HTTP 409).
 * - Reverso contable formal mediante contra-asiento inmutable (`reversar()`).
 */
class AsientoContableService
{
    private const ESTADOS_INMUTABLES = ['Mayorizado', 'Anulado'];

    /**
     * Crear un nuevo asiento contable siempre en estado Borrador.
     *
     * @param array<string, mixed> $data
     */
    public function crear(array $data): AsientoContable
    {
        return DB::transaction(function () use ($data): AsientoContable {
            $empresaId = $this->resolverEmpresaId($data['empresa_id'] ?? null);

            // Nunca permitir inyectar estado 'Mayorizado' desde el payload de creación
            unset($data['estado'], $data['empresa_id'], $data['total_debe'], $data['total_haber']);

            $fechaAsiento = isset($data['fecha_asiento'])
                ? Carbon::parse((string) $data['fecha_asiento'])
                : now();

            $this->asegurarPeriodoAbierto($empresaId, $fechaAsiento);

            $detalles = is_array($data['detalles'] ?? null) ? array_values($data['detalles']) : [];
            unset($data['detalles']);

            [$totalDebe, $totalHaber, $detallesNormalizados] = $this->validarYCalcularDetalles($empresaId, $detalles, exigirBalanceo: true);

            $data['fecha_asiento'] = $fechaAsiento->toDateString();
            $data['total_debe'] = $totalDebe;
            $data['total_haber'] = $totalHaber;
            $data['estado'] = 'Borrador';

            if (empty($data['numero_asiento'])) {
                $data['numero_asiento'] = $this->generarNumeroAsiento($empresaId, (int) $fechaAsiento->year);
            }

            if (empty($data['usuario_id']) && Auth::check()) {
                $data['usuario_id'] = Auth::id();
            }

            /** @var AsientoContable $asiento */
            $asiento = AsientoContable::createForTenant($empresaId, $data);

            foreach ($detallesNormalizados as $detalle) {
                $asiento->detalles()->create($detalle);
            }

            return $asiento->load(['detalles.cuentaContable', 'empresa']);
        });
    }

    /**
     * Obtener asiento por ID con relaciones.
     */
    public function obtener(int $asientoId): ?AsientoContable
    {
        return AsientoContable::with(['detalles.cuentaContable', 'empresa'])
            ->where('eliminado', 0)
            ->find($asientoId);
    }

    /**
     * Listar asientos con paginación.
     *
     * @return LengthAwarePaginator<int, AsientoContable>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return AsientoContable::with(['detalles.cuentaContable', 'empresa'])
            ->where('eliminado', 0)
            ->orderByDesc('fecha_asiento')
            ->paginate($perPage);
    }

    /**
     * Asientos por estado.
     *
     * @return LengthAwarePaginator<int, AsientoContable>
     */
    public function porEstado(string $estado, int $perPage = 15): LengthAwarePaginator
    {
        return AsientoContable::where('estado', $estado)
            ->where('eliminado', 0)
            ->with(['detalles.cuentaContable'])
            ->orderByDesc('fecha_asiento')
            ->paginate($perPage);
    }

    /**
     * Asientos por cuenta contable.
     *
     * @return LengthAwarePaginator<int, AsientoContable>
     */
    public function porCuenta(int $cuentaContableId, int $perPage = 15): LengthAwarePaginator
    {
        return AsientoContable::whereHas('detalles', static function ($q) use ($cuentaContableId): void {
            $q->where('cuenta_contable_id', $cuentaContableId);
        })
            ->where('eliminado', 0)
            ->with(['detalles.cuentaContable'])
            ->orderByDesc('fecha_asiento')
            ->paginate($perPage);
    }

    /**
     * Asientos entre fechas.
     *
     * @return LengthAwarePaginator<int, AsientoContable>
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return AsientoContable::whereBetween('fecha_asiento', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
            ->where('eliminado', 0)
            ->with(['detalles.cuentaContable'])
            ->orderByDesc('fecha_asiento')
            ->paginate($perPage);
    }

    /**
     * Actualizar asiento en Borrador (rechaza Mayorizado o períodos cerrados con HTTP 409).
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(AsientoContable $asiento, array $data): AsientoContable
    {
        return DB::transaction(function () use ($asiento, $data): AsientoContable {
            /** @var AsientoContable $locked */
            $locked = AsientoContable::withoutGlobalScopes()
                ->whereKey($asiento->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array((string) $locked->estado, self::ESTADOS_INMUTABLES, true)) {
                throw new ContabilidadException(
                    "No se puede modificar un asiento en estado '{$locked->estado}'. Utilice reversar() para emitir un contra-asiento.",
                    409
                );
            }

            $empresaId = (int) $locked->empresa_id;
            $rawFechaLocked = $locked->getRawOriginal('fecha_asiento');
            $fechaObjetivo = isset($data['fecha_asiento'])
                ? Carbon::parse((string) $data['fecha_asiento'])
                : ($rawFechaLocked !== null ? Carbon::parse((string) $rawFechaLocked) : now());

            $this->asegurarPeriodoAbierto($empresaId, $fechaObjetivo);
            if ($rawFechaLocked !== null) {
                $this->asegurarPeriodoAbierto($empresaId, Carbon::parse((string) $rawFechaLocked));
            }

            // Bloquear mutación directa de estado y totales desde el payload
            unset($data['estado'], $data['empresa_id'], $data['total_debe'], $data['total_haber']);

            if (array_key_exists('detalles', $data) && is_array($data['detalles'])) {
                $detalles = array_values($data['detalles']);
                unset($data['detalles']);

                [$totalDebe, $totalHaber, $detallesNormalizados] = $this->validarYCalcularDetalles($empresaId, $detalles, exigirBalanceo: true);
                $data['total_debe'] = $totalDebe;
                $data['total_haber'] = $totalHaber;

                $locked->detalles()->update(['eliminado' => true, 'activo' => false]);
                foreach ($detallesNormalizados as $detalle) {
                    $locked->detalles()->create($detalle);
                }
            }

            $locked->update($data);

            return $locked->fresh(['detalles.cuentaContable', 'empresa']) ?? $locked;
        });
    }

    /**
     * Eliminar asiento en Borrador (rechaza Mayorizado o períodos cerrados con HTTP 409).
     */
    public function eliminar(AsientoContable $asiento): bool
    {
        return DB::transaction(function () use ($asiento): bool {
            /** @var AsientoContable|null $locked */
            $locked = AsientoContable::withoutGlobalScopes()
                ->whereKey($asiento->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                return false;
            }

            if (in_array((string) $locked->estado, self::ESTADOS_INMUTABLES, true)) {
                throw new ContabilidadException(
                    "No se puede eliminar un asiento en estado '{$locked->estado}'. Utilice reversar() para emitir un contra-asiento.",
                    409
                );
            }

            $rawFechaLocked = $locked->getRawOriginal('fecha_asiento');
            if ($rawFechaLocked !== null) {
                $this->asegurarPeriodoAbierto((int) $locked->empresa_id, Carbon::parse((string) $rawFechaLocked));
            }

            $locked->update(['eliminado' => true, 'activo' => false]);
            $locked->detalles()->update(['eliminado' => true, 'activo' => false]);

            return true;
        });
    }

    /**
     * Validar que el asiento esté balanceado en partida doble exacta (bcmath).
     */
    public function validarBalanceo(AsientoContable $asiento): bool
    {
        $detalles = $asiento->detalles()->where('eliminado', false)->get();

        if ($detalles->isNotEmpty()) {
            $debe = '0.00';
            $haber = '0.00';
            foreach ($detalles as $det) {
                $debe = bcadd($debe, $this->normalizarDecimal($det->debe), 2);
                $haber = bcadd($haber, $this->normalizarDecimal($det->haber), 2);
            }

            return $detalles->count() >= 2
                && bccomp($debe, '0.00', 2) > 0
                && bccomp($debe, $haber, 2) === 0;
        }

        $debe = $this->normalizarDecimal($asiento->total_debe);
        $haber = $this->normalizarDecimal($asiento->total_haber);

        return bccomp($debe, '0.00', 2) > 0 && bccomp($debe, $haber, 2) === 0;
    }

    /**
     * Mayorizar (aprobar definitivamente) un asiento contable recalculando líneas bajo lockForUpdate().
     */
    public function mayorizar(AsientoContable $asiento): AsientoContable
    {
        return DB::transaction(function () use ($asiento): AsientoContable {
            /** @var AsientoContable $locked */
            $locked = AsientoContable::withoutGlobalScopes()
                ->whereKey($asiento->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->estado === 'Mayorizado') {
                throw new ContabilidadException('El asiento contable ya se encuentra mayorizado.', 409);
            }

            $empresaId = (int) $locked->empresa_id;
            $rawFechaLocked = $locked->getRawOriginal('fecha_asiento');
            if ($rawFechaLocked !== null) {
                $this->asegurarPeriodoAbierto($empresaId, Carbon::parse((string) $rawFechaLocked));
            }

            $detalles = $locked->detalles()->where('eliminado', false)->get();
            if ($detalles->count() < 2) {
                throw new ContabilidadException('Un asiento contable debe tener al menos 2 líneas de detalle para ser mayorizado.', 422);
            }

            $detallesPayload = [];
            foreach ($detalles as $det) {
                $detallesPayload[] = [
                    'cuenta_contable_id' => $det->cuenta_contable_id,
                    'debe' => $det->debe,
                    'haber' => $det->haber,
                    'descripcion' => $det->descripcion,
                ];
            }

            [$totalDebe, $totalHaber] = $this->validarYCalcularDetalles($empresaId, $detallesPayload, exigirBalanceo: true);

            $locked->update([
                'total_debe' => $totalDebe,
                'total_haber' => $totalHaber,
                'estado' => 'Mayorizado',
            ]);

            $this->aplicarSaldosMayorizados($empresaId, $detallesPayload);
            TenantCacheVersion::bump($empresaId, 'reportes');

            return $locked->fresh(['detalles.cuentaContable', 'empresa']) ?? $locked;
        });
    }

    /**
     * Emitir contra-asiento de reverso para un asiento Mayorizado (inmutabilidad contable NIIF).
     */
    public function reversar(AsientoContable $asiento, ?string $motivo = null, ?string $fechaReverso = null): AsientoContable
    {
        return DB::transaction(function () use ($asiento, $motivo, $fechaReverso): AsientoContable {
            /** @var AsientoContable $locked */
            $locked = AsientoContable::withoutGlobalScopes()
                ->whereKey($asiento->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->estado !== 'Mayorizado') {
                throw new ContabilidadException(
                    "Solo se pueden reversar asientos en estado 'Mayorizado' (actual: '{$locked->estado}').",
                    409
                );
            }

            $empresaId = (int) $locked->empresa_id;

            $yaReversado = AsientoContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('origen', 'reverso')
                ->where('documento_origen_id', $locked->id)
                ->where('eliminado', false)
                ->exists();

            if ($yaReversado) {
                throw new ContabilidadException(
                    "El asiento {$locked->numero_asiento} ya cuenta con un contra-asiento de reverso.",
                    409
                );
            }

            $fecha = $fechaReverso !== null ? Carbon::parse($fechaReverso) : now();
            $this->asegurarPeriodoAbierto($empresaId, $fecha);

            $detallesOriginales = $locked->detalles()->where('eliminado', false)->get();
            if ($detallesOriginales->count() < 2) {
                throw new ContabilidadException('El asiento original no contiene líneas válidas para reversar.', 422);
            }

            $lineasInversas = [];
            foreach ($detallesOriginales as $det) {
                $lineasInversas[] = [
                    'cuenta_contable_id' => $det->cuenta_contable_id,
                    'debe' => $this->normalizarDecimal($det->haber),
                    'haber' => $this->normalizarDecimal($det->debe),
                    'descripcion' => 'Reverso: ' . (string) ($det->descripcion ?? $locked->concepto),
                ];
            }

            [$totalDebe, $totalHaber, $detallesNormalizados] = $this->validarYCalcularDetalles($empresaId, $lineasInversas, exigirBalanceo: true);

            $conceptoReverso = "Reverso de asiento {$locked->numero_asiento}";
            if ($motivo !== null && trim($motivo) !== '') {
                $conceptoReverso .= ': ' . trim($motivo);
            }

            /** @var AsientoContable $reverso */
            $reverso = AsientoContable::createForTenant($empresaId, [
                'numero_asiento' => $this->generarNumeroAsiento($empresaId, (int) $fecha->year),
                'fecha_asiento' => $fecha->toDateString(),
                'tipo_asiento' => $locked->tipo_asiento ?? 'Ajuste',
                'origen' => 'reverso',
                'documento_origen_id' => $locked->id,
                'concepto' => $conceptoReverso,
                'total_debe' => $totalDebe,
                'total_haber' => $totalHaber,
                'estado' => 'Mayorizado',
                'usuario_id' => Auth::check() ? Auth::id() : $locked->usuario_id,
                'activo' => true,
            ]);

            foreach ($detallesNormalizados as $detalle) {
                $reverso->detalles()->create($detalle);
            }

            $this->aplicarSaldosMayorizados($empresaId, $detallesNormalizados);
            TenantCacheVersion::bump($empresaId, 'reportes');

            return $reverso->load(['detalles.cuentaContable', 'empresa']);
        });
    }

    /**
     * Actualiza atómicamente `cuentas_contables.saldo_actual` en bcmath según naturaleza (FASE 66.1).
     *
     * @param list<array<string, mixed>> $detalles
     */
    public function aplicarSaldosMayorizados(int $empresaId, array $detalles): void
    {
        if ($detalles === []) {
            return;
        }

        $cuentaIds = array_values(array_unique(array_map(
            static fn (array $d): int => (int) ($d['cuenta_contable_id'] ?? 0),
            $detalles
        )));

        $cuentas = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereIn('id', $cuentaIds)
            ->with('tipoCuenta')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($detalles as $det) {
            $cuentaId = (int) ($det['cuenta_contable_id'] ?? 0);
            $cuenta = $cuentas->get($cuentaId);
            if (! $cuenta instanceof CuentaContable) {
                continue;
            }

            $debe = BcMath::decimal($det['debe'] ?? 0, 2);
            $haber = BcMath::decimal($det['haber'] ?? 0, 2);
            $naturaleza = strtolower((string) ($cuenta->tipoCuenta->naturaleza ?? 'Deudora'));
            $delta = $naturaleza === 'acreedora'
                ? bcsub($haber, $debe, 2)
                : bcsub($debe, $haber, 2);

            $cuenta->saldo_actual = bcadd(BcMath::decimal($cuenta->saldo_actual ?? 0, 2), $delta, 2);
            $cuenta->save();
        }
    }

    /**
     * Genera número correlativo atómico por (empresa_id, anio) usando `secuencias_contables` con lockForUpdate().
     */
    public function generarNumeroAsiento(int $empresaId, ?int $anio = null): string
    {
        if ($empresaId <= 0) {
            throw new ContabilidadException('Se requiere un empresa_id válido para generar la secuencia contable.', 422);
        }

        $year = $anio ?? (int) now()->year;

        DB::table('secuencias_contables')->insertOrIgnore([
            'empresa_id' => $empresaId,
            'anio' => $year,
            'ultimo_numero' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $secuencia = DB::table('secuencias_contables')
            ->where('empresa_id', $empresaId)
            ->where('anio', $year)
            ->lockForUpdate()
            ->first();

        $ultimo = $secuencia !== null ? (int) $secuencia->ultimo_numero : 0;

        // Sincronizar con asientos existentes si la tabla de secuencias arranca por detrás de datos migrados
        $prefix = "ASI-{$year}-";
        if ($ultimo === 0) {
            $maxExistente = AsientoContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('numero_asiento', 'like', $prefix . '%')
                ->orderByDesc('numero_asiento')
                ->value('numero_asiento');

            if (is_string($maxExistente) && $maxExistente !== '') {
                $parts = explode('-', $maxExistente);
                $ultimo = max($ultimo, (int) end($parts));
            }
        }

        $siguiente = $ultimo + 1;

        DB::table('secuencias_contables')
            ->where('empresa_id', $empresaId)
            ->where('anio', $year)
            ->update([
                'ultimo_numero' => $siguiente,
                'updated_at' => now(),
            ]);

        return $prefix . str_pad((string) $siguiente, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Valida líneas contables (mínimo 2, cuentas hoja activas del tenant, montos >= 0 y balance exacto bcmath).
     *
     * @param list<array<string, mixed>> $detalles
     * @return array{0: string, 1: string, 2: list<array<string, mixed>>}
     */
    private function validarYCalcularDetalles(int $empresaId, array $detalles, bool $exigirBalanceo): array
    {
        if (count($detalles) < 2) {
            throw new ContabilidadException('El asiento contable debe contener al menos 2 líneas de detalle.', 422);
        }

        $cuentaIds = array_values(array_unique(array_map(
            static fn (array $d): int => (int) ($d['cuenta_contable_id'] ?? 0),
            $detalles
        )));

        /** @var \Illuminate\Support\Collection<int, CuentaContable> $cuentas */
        $cuentas = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereIn('id', $cuentaIds)
            ->where('eliminado', false)
            ->get()
            ->keyBy('id');

        $totalDebe = '0.00';
        $totalHaber = '0.00';
        $normalizados = [];

        foreach ($detalles as $idx => $det) {
            $cuentaId = (int) ($det['cuenta_contable_id'] ?? 0);
            /** @var CuentaContable|null $cuenta */
            $cuenta = $cuentas->get($cuentaId);

            if ($cuenta === null) {
                throw new ContabilidadException("La cuenta contable #{$cuentaId} (línea " . ($idx + 1) . ') no existe o no pertenece a la empresa.', 422);
            }

            if (!(bool) $cuenta->activo) {
                throw ContabilidadException::cuentaContableInactiva((string) $cuenta->codigo);
            }

            if (!(bool) $cuenta->permite_movimientos) {
                throw new ContabilidadException("La cuenta contable '{$cuenta->codigo}' no acepta movimientos (debe utilizar una cuenta hoja).", 422);
            }

            $debe = $this->normalizarDecimal($det['debe'] ?? 0);
            $haber = $this->normalizarDecimal($det['haber'] ?? 0);

            if (bccomp($debe, '0.00', 2) < 0 || bccomp($haber, '0.00', 2) < 0) {
                throw new ContabilidadException('Los montos de debe y haber no pueden ser negativos.', 422);
            }

            if (bccomp($debe, '0.00', 2) === 0 && bccomp($haber, '0.00', 2) === 0) {
                throw new ContabilidadException('Cada línea del asiento debe registrar un monto mayor a cero en debe o haber.', 422);
            }

            if (bccomp($debe, '0.00', 2) > 0 && bccomp($haber, '0.00', 2) > 0) {
                throw new ContabilidadException('Una línea contable no puede registrar montos simultáneos en debe y haber.', 422);
            }

            $totalDebe = bcadd($totalDebe, $debe, 2);
            $totalHaber = bcadd($totalHaber, $haber, 2);

            $normalizados[] = [
                'cuenta_contable_id' => $cuentaId,
                'debe' => $debe,
                'haber' => $haber,
                'descripcion' => $det['descripcion'] ?? null,
                'activo' => true,
            ];
        }

        if ($exigirBalanceo && bccomp($totalDebe, $totalHaber, 2) !== 0) {
            throw ContabilidadException::asientoDesbalanceado((float) $totalDebe, (float) $totalHaber);
        }

        return [$totalDebe, $totalHaber, $normalizados];
    }

    /**
     * Verifica que la fecha del asiento no caiga dentro de un período contable cerrado.
     */
    private function asegurarPeriodoAbierto(int $empresaId, Carbon $fecha): void
    {
        $cierreHasta = Configuracion::obtenerPorClave($empresaId, 'contabilidad.periodo_cerrado_hasta');
        if (!is_string($cierreHasta) || trim($cierreHasta) === '') {
            return;
        }

        $fechaCierre = Carbon::parse($cierreHasta)->endOfDay();
        if ($fecha->lessThanOrEqualTo($fechaCierre)) {
            throw new ContabilidadException(
                "El período contable hasta '{$fechaCierre->toDateString()}' está cerrado; no se permiten cambios en la fecha {$fecha->toDateString()}.",
                409
            );
        }
    }

    private function resolverEmpresaId(mixed $empresaIdInput): int
    {
        if (is_numeric($empresaIdInput) && (int) $empresaIdInput > 0) {
            return (int) $empresaIdInput;
        }

        $userEmpresaId = Auth::user()?->empresa_id;
        if (is_numeric($userEmpresaId) && (int) $userEmpresaId > 0) {
            return (int) $userEmpresaId;
        }

        throw new ContabilidadException('Se requiere un contexto de empresa válido (empresa_id) para operar asientos contables.', 422);
    }

    /**
     * @return numeric-string
     */
    private function normalizarDecimal(mixed $valor): string
    {
        return \App\Support\Money\BcMath::decimal($valor, 2);
    }
}
