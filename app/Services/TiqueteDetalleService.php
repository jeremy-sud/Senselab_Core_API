<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Exceptions\SeatHoldConflictException;
use App\Models\AsientoBloqueoTemporal;
use App\Models\BusUnidad;
use App\Models\HorarioRuta;
use App\Models\TiqueteDetalle;
use Illuminate\Support\Facades\DB;

class TiqueteDetalleService
{
    /**
     * Crea un tiquete de transporte bajo transacción atómica con lock pesimista
     * sobre el horario, verificando disponibilidad, ocupación real y retenciones temporales (DOM-13).
     *
     * @param array<string, mixed> $data
     * @throws BusinessException
     * @throws SeatHoldConflictException
     */
    public function crear(array $data, ?int $userId = null, ?string $sessionId = null): TiqueteDetalle
    {
        return DB::transaction(static function () use ($data, $userId, $sessionId): TiqueteDetalle {
            $horarioRutaId = (int) $data['horario_ruta_id'];
            $asientoNumero = (string) $data['asiento_numero'];

            /** @var HorarioRuta $horario */
            $horario = HorarioRuta::with('bus')
                ->where('id', $horarioRutaId)
                ->lockForUpdate()
                ->firstOrFail();

            $empresaId = (int) $horario->empresa_id;
            $bus = $horario->bus;
            $capacidad = $bus instanceof BusUnidad ? (int) ($bus->capacidad_asientos ?? 40) : 40;

            $vendidosActivos = TiqueteDetalle::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $horario->id)
                ->where('eliminado', 0)
                ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
                ->count();

            $disponiblesActuales = $horario->asientos_disponibles !== null
                ? (int) $horario->asientos_disponibles
                : max(0, $capacidad - $vendidosActivos);

            if ($disponiblesActuales <= 0) {
                throw new BusinessException('No hay asientos disponibles para este viaje.');
            }

            // Verificar que ningún tiquete activo ocupe ya el asiento bajo lock pesimista
            $asientoOcupado = TiqueteDetalle::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $horario->id)
                ->where('asiento_numero', $asientoNumero)
                ->where('eliminado', 0)
                ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
                ->lockForUpdate()
                ->exists();

            if ($asientoOcupado) {
                throw new BusinessException("El asiento #{$asientoNumero} ya está ocupado en este horario.");
            }

            // Verificar retención temporal activa (AsientoBloqueoTemporal) de otro usuario o sesión
            $bloqueoActivo = AsientoBloqueoTemporal::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $horario->id)
                ->where('asiento_numero', $asientoNumero)
                ->where('estado', 'bloqueado')
                ->where('expira_en', '>', now())
                ->lockForUpdate()
                ->first();

            $bloqueoConsumidoId = null;
            if ($bloqueoActivo !== null) {
                $esMismoUsuario = $userId !== null
                    && $bloqueoActivo->usuario_id !== null
                    && (int) $bloqueoActivo->usuario_id === $userId;
                $esMismaSesion = $sessionId !== null
                    && $sessionId !== ''
                    && $bloqueoActivo->session_id === $sessionId;

                if (! $esMismoUsuario && ! $esMismaSesion) {
                    throw new SeatHoldConflictException(
                        "El asiento #{$asientoNumero} se encuentra retenido temporalmente por otro usuario."
                    );
                }

                $bloqueoActivo->update(['estado' => 'comprado']);
                $bloqueoConsumidoId = $bloqueoActivo->id;
            }

            $tiquete = TiqueteDetalle::createForTenant($empresaId, [
                'detalle_venta_id' => $data['detalle_venta_id'],
                'horario_ruta_id' => $horario->id,
                'asiento_numero' => $asientoNumero,
                'nombre_pasajero' => $data['nombre_pasajero'] ?? null,
                'identificacion_pasajero' => $data['identificacion_pasajero'] ?? null,
                'precio_final_tiquete' => $data['precio_final_tiquete'],
                'estado' => $data['estado'] ?? 'Vendido',
                'bloqueo_temporal_id' => $bloqueoConsumidoId ?? ($data['bloqueo_temporal_id'] ?? null),
                'activo' => $data['activo'] ?? 1,
                'eliminado' => 0,
            ]);

            $horario->update([
                'asientos_disponibles' => max(0, $disponiblesActuales - 1),
            ]);

            return $tiquete->load(['horarioRuta.ruta', 'horarioRuta.bus']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(TiqueteDetalle $tiquete, array $data): TiqueteDetalle
    {
        return DB::transaction(static function () use ($tiquete, $data): TiqueteDetalle {
            /** @var TiqueteDetalle $locked */
            $locked = TiqueteDetalle::withoutGlobalScopes()
                ->where('id', $tiquete->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->estado === 'Usado') {
                throw new BusinessException('No se puede modificar un tiquete que ya ha sido usado.');
            }

            $locked->update($data);

            return $locked->load(['horarioRuta.ruta', 'horarioRuta.bus']);
        });
    }

    /**
     * Cancela un tiquete de forma atómica e idempotente bajo lock pesimista:
     * bloquea tiquetes 'Usado', evita doble incremento si ya fue liberado y
     * respeta el tope de capacidad física del bus (DOM-13).
     *
     * @throws BusinessException
     */
    public function cancelar(TiqueteDetalle $tiquete): TiqueteDetalle
    {
        return DB::transaction(static function () use ($tiquete): TiqueteDetalle {
            /** @var TiqueteDetalle $locked */
            $locked = TiqueteDetalle::withoutGlobalScopes()
                ->where('id', $tiquete->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->estado === 'Usado') {
                throw new BusinessException('No se puede cancelar un tiquete que ya ha sido usado.');
            }

            // Idempotencia: si ya estaba en estado liberado, no volver a incrementar disponibilidad
            if (in_array($locked->estado, TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO, true)) {
                return $locked->fresh(['horarioRuta.ruta', 'horarioRuta.bus']) ?? $locked;
            }

            $locked->update(['estado' => 'Cancelado']);

            /** @var HorarioRuta|null $horario */
            $horario = HorarioRuta::withoutGlobalScopes()
                ->with('bus')
                ->where('id', $locked->horario_ruta_id)
                ->lockForUpdate()
                ->first();

            if ($horario !== null) {
                $bus = $horario->bus;
                $capacidad = $bus instanceof BusUnidad ? (int) ($bus->capacidad_asientos ?? 0) : 0;
                $actual = (int) ($horario->asientos_disponibles ?? 0);
                $nuevo = $capacidad > 0 ? min($capacidad, $actual + 1) : ($actual + 1);
                $horario->update(['asientos_disponibles' => $nuevo]);
            }

            return $locked->fresh(['horarioRuta.ruta', 'horarioRuta.bus']) ?? $locked;
        });
    }

    public function marcarUsado(TiqueteDetalle $tiquete): TiqueteDetalle
    {
        return DB::transaction(static function () use ($tiquete): TiqueteDetalle {
            /** @var TiqueteDetalle $locked */
            $locked = TiqueteDetalle::withoutGlobalScopes()
                ->where('id', $tiquete->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->estado !== 'Vendido') {
                throw new BusinessException('Solo se pueden marcar como usados los tiquetes en estado Vendido.');
            }

            $locked->update(['estado' => 'Usado']);

            return $locked->load(['horarioRuta.ruta', 'horarioRuta.bus']);
        });
    }

    /**
     * Construye el mapa de ocupación real de un horario excluyendo estados liberados (DOM-13).
     *
     * @return array{
     *     horario_id: int,
     *     capacidad_total: int,
     *     asientos_ocupados: array<int, string>,
     *     total_ocupados: int,
     *     total_disponibles: int
     * }
     */
    public function mapaAsientos(int $horarioRutaId): array
    {
        /** @var HorarioRuta $horario */
        $horario = HorarioRuta::with(['bus'])->findOrFail($horarioRutaId);

        /** @var array<int, string> $asientosOcupados */
        $asientosOcupados = $horario->tiquetesDetalle()
            ->where('eliminado', 0)
            ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
            ->pluck('asiento_numero')
            ->map(static fn (mixed $num): string => (string) $num)
            ->values()
            ->all();

        $bus = $horario->bus;
        $capacidad = $bus instanceof BusUnidad ? (int) ($bus->capacidad_asientos ?? 0) : 0;
        $disponibles = $horario->asientos_disponibles !== null
            ? max(0, (int) $horario->asientos_disponibles)
            : max(0, $capacidad - count($asientosOcupados));

        return [
            'horario_id' => $horario->id,
            'capacidad_total' => $capacidad,
            'asientos_ocupados' => $asientosOcupados,
            'total_ocupados' => count($asientosOcupados),
            'total_disponibles' => $disponibles,
        ];
    }
}
