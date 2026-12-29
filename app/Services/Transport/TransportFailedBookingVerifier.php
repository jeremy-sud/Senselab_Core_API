<?php

declare(strict_types=1);

namespace App\Services\Transport;

use App\Exceptions\FailedBookingAuditException;
use App\Models\AsientoBloqueoTemporal;
use App\Models\HorarioRuta;
use App\Models\TiqueteDetalle;
use App\Models\Venta;
use App\Services\WebhookDispatcherService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Verificador y resolutor de reservas fallidas / pagos desincronizados TIG (FASE 61.4).
 */
class TransportFailedBookingVerifier
{
    public function __construct(
        private readonly WebhookDispatcherService $webhookDispatcher,
    ) {
    }

    /**
     * @param array{
     *     referencia_pasarela: string,
     *     action?: 'audit'|'reissue'|'refund'|null,
     *     session_id?: string|null,
     *     horario_ruta_id?: int|null,
     *     asiento_numero?: string|null
     * } $data
     * @return array<string, mixed>
     *
     * @throws FailedBookingAuditException
     */
    public function verifyFailedBooking(array $data, int $empresaId): array
    {
        $referencia = trim($data['referencia_pasarela']);
        $action = $data['action'] ?? 'audit';
        $sessionId = $data['session_id'] ?? null;
        $tripId = isset($data['horario_ruta_id']) ? (int) $data['horario_ruta_id'] : null;
        $seatNumber = isset($data['asiento_numero']) ? (string) $data['asiento_numero'] : null;

        $bloqueo = AsientoBloqueoTemporal::with(['horarioRuta.ruta'])
            ->where('empresa_id', $empresaId)
            ->where(function ($q) use ($referencia, $sessionId): void {
                $q->where('pasarela_referencia', $referencia)
                    ->orWhere('token_bloqueo', $referencia);
                if ($sessionId) {
                    $q->orWhere('session_id', $sessionId);
                }
            })
            ->latest('id')
            ->first();

        $tiquete = TiqueteDetalle::with(['horarioRuta.ruta'])
            ->where('empresa_id', $empresaId)
            ->where(function ($q) use ($referencia): void {
                $q->where('pasarela_referencia', $referencia)
                    ->orWhere('codigo_boleto', $referencia);
            })
            ->latest('id')
            ->first();

        $venta = Venta::where('empresa_id', $empresaId)
            ->where(function ($q) use ($referencia): void {
                $q->where('clave_referencia_doc', $referencia)
                    ->orWhere('numero_comprobante', $referencia);
            })
            ->first();

        $cobroEvidenciado = $venta !== null
            || ($tiquete !== null && $tiquete->estado_pago === 'pagado')
            || ($bloqueo !== null && $bloqueo->pasarela_referencia === $referencia && (float) ($bloqueo->getAttribute('monto_pago') ?? 0) > 0);

        $estadoCobro = $cobroEvidenciado ? 'verificado_en_sistema' : 'no_verificado';
        $estadoEmision = 'no_emitido';

        if ($tiquete && $tiquete->estado === 'Vendido') {
            $estadoEmision = 'emitido_correctamente';
            $diagnostico = "El boleto #{$tiquete->codigo_boleto} ya fue emitido y confirmado previamente para el asiento #{$tiquete->asiento_numero}.";
        } elseif ($tiquete && in_array($tiquete->estado, ['Pendiente', 'Fallido', 'PendientePago'], true)) {
            $estadoEmision = 'interrumpido';
            $diagnostico = "La emisión del boleto quedó en estado '{$tiquete->estado}' (estado de cobro: {$estadoCobro}).";
        } elseif ($bloqueo) {
            $estadoEmision = 'pendiente_de_emision';
            $diagnostico = "Se localizó el intento de reserva para el asiento #{$bloqueo->asiento_numero} (Viaje #{$bloqueo->horario_ruta_id}) sin boleto final generado.";
        } else {
            $diagnostico = 'No se encontró ningún registro de cobro, venta, bloqueo ni boleto asociado a la referencia proporcionada en esta empresa.';
        }

        $resultadoAccion = null;

        if ($action === 'reissue') {
            $resultadoAccion = $this->ejecutarReemision($empresaId, $referencia, $cobroEvidenciado, $tripId, $seatNumber, $bloqueo, $tiquete);
        } elseif ($action === 'refund') {
            $resultadoAccion = $this->ejecutarReembolso($empresaId, $referencia, $tripId, $seatNumber, $bloqueo, $tiquete, $venta);
        }

        return [
            'success' => true,
            'referencia_pasarela' => $referencia,
            'auditoria' => [
                'estado_cobro' => $estadoCobro,
                'estado_emision' => $estadoEmision,
                'diagnostico' => $diagnostico,
                'accion_ejecutada' => $action,
                'tiempo_auditoria' => now()->toIso8601String(),
            ],
            'datos_encontrados' => [
                'bloqueo_previo' => $bloqueo ? [
                    'id' => $bloqueo->id,
                    'token' => $bloqueo->token_bloqueo,
                    'viaje_id' => $bloqueo->horario_ruta_id,
                    'asiento' => $bloqueo->asiento_numero,
                    'estado' => $bloqueo->estado,
                ] : null,
                'tiquete_asociado' => $tiquete ? [
                    'id' => $tiquete->id,
                    'codigo_boleto' => $tiquete->codigo_boleto,
                    'asiento' => $tiquete->asiento_numero,
                    'estado' => $tiquete->estado,
                    'estado_pago' => $tiquete->estado_pago,
                ] : null,
                'venta_registrada' => $venta ? [
                    'id' => $venta->id,
                    'consecutivo' => $venta->numero_comprobante,
                    'monto' => $venta->monto_total_venta,
                    'estado' => $venta->estado_venta,
                ] : null,
            ],
            'resultado_accion' => $resultadoAccion,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ejecutarReemision(
        int $empresaId,
        string $referencia,
        bool $cobroEvidenciado,
        ?int $tripId,
        ?string $seatNumber,
        ?AsientoBloqueoTemporal $bloqueo,
        ?TiqueteDetalle $tiquete,
    ): array {
        if (! $cobroEvidenciado) {
            throw new FailedBookingAuditException(
                'No se puede reemitir un boleto sin un cobro verificado previamente registrado en el sistema para esta empresa.',
                422
            );
        }

        $targetTripId = $tripId ?? ($bloqueo ? $bloqueo->horario_ruta_id : ($tiquete ? $tiquete->horario_ruta_id : null));
        $targetSeat = $seatNumber ?? ($bloqueo ? $bloqueo->asiento_numero : ($tiquete ? $tiquete->asiento_numero : null));

        if (! $targetTripId || ! $targetSeat) {
            throw new FailedBookingAuditException('No es posible reemitir el boleto sin identificar el viaje y asiento solicitado.', 422);
        }

        return DB::transaction(static function () use (
            $empresaId,
            $referencia,
            $targetTripId,
            $targetSeat,
            $bloqueo
        ): array {
            $trip = HorarioRuta::with(['ruta'])
                ->where('empresa_id', $empresaId)
                ->where('id', $targetTripId)
                ->lockForUpdate()
                ->first();

            if (! $trip) {
                throw new FailedBookingAuditException("El viaje #{$targetTripId} no existe en esta empresa.", 404);
            }

            $seatTaken = TiqueteDetalle::where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $targetTripId)
                ->where('asiento_numero', $targetSeat)
                ->where('eliminado', false)
                ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
                ->where(static function ($q) use ($referencia): void {
                    $q->whereNull('pasarela_referencia')
                        ->orWhere('pasarela_referencia', '!=', $referencia);
                })
                ->lockForUpdate()
                ->exists();

            if ($seatTaken) {
                return [
                    'status' => 'conflicto_asiento_ocupado',
                    'mensaje' => "El asiento solicitado (#{$targetSeat}) fue tomado por otro usuario mientras se resolvía la transacción. Se recomienda activar el reembolso o seleccionar otro asiento disponible.",
                    'accion_sugerida' => 'refund',
                ];
            }

            $codigoBoleto = 'TIG-' . strtoupper(Str::random(8));
            $existingBoleto = TiqueteDetalle::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('pasarela_referencia', $referencia)
                ->where('horario_ruta_id', $targetTripId)
                ->where('asiento_numero', $targetSeat)
                ->lockForUpdate()
                ->first();

            $boletoPayload = [
                'codigo_boleto' => $codigoBoleto,
                'nombre_pasajero' => ($bloqueo && $bloqueo->cliente) ? (string) ($bloqueo->cliente->nombre ?? 'Pasajero TIG (Auditoría)') : 'Pasajero TIG (Auditoría)',
                'identificacion_pasajero' => ($bloqueo && $bloqueo->cliente) ? (string) ($bloqueo->cliente->getAttribute('identificacion') ?? $bloqueo->cliente->numero_identificacion ?? 'N/A') : 'N/A',
                'precio_final_tiquete' => (float) ($bloqueo ? ($bloqueo->getAttribute('monto_pago') ?? ($trip->ruta ? $trip->ruta->getAttribute('precio_general') : null) ?? 3500) : (($trip->ruta ? $trip->ruta->getAttribute('precio_general') : null) ?? 3500)),
                'estado' => 'Vendido',
                'estado_pago' => 'pagado',
                'motivo_cambio' => "Reemisión por resolución de reserva fallida (Ref: {$referencia})",
                'activo' => true,
                'eliminado' => false,
            ];

            if ($existingBoleto) {
                $existingBoleto->update($boletoPayload);
                $nuevoBoleto = $existingBoleto;
            } else {
                $nuevoBoleto = TiqueteDetalle::createForTenant($empresaId, array_merge($boletoPayload, [
                    'pasarela_referencia' => $referencia,
                    'horario_ruta_id' => $targetTripId,
                    'asiento_numero' => $targetSeat,
                ]));
            }

            if ($bloqueo) {
                $bloqueo->update(['estado' => 'comprado']);
            }

            return [
                'status' => 'reemitido_exitosamente',
                'boleto_id' => $nuevoBoleto->id,
                'codigo_boleto' => $codigoBoleto,
                'asiento_numero' => $targetSeat,
                'viaje_id' => $targetTripId,
                'mensaje' => 'Boleto reemitido y confirmado con éxito.',
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function ejecutarReembolso(
        int $empresaId,
        string $referencia,
        ?int $tripId,
        ?string $seatNumber,
        ?AsientoBloqueoTemporal $bloqueo,
        ?TiqueteDetalle $tiquete,
        ?Venta $venta,
    ): array {
        if (! $bloqueo && ! $tiquete && ! $venta) {
            throw new FailedBookingAuditException(
                'No existe registro previo asociado a esta referencia en la empresa para solicitar reembolso.',
                404
            );
        }

        $payloadReembolso = [
            'evento' => 'transport.booking.refund_triggered',
            'referencia_pasarela' => $referencia,
            'fecha_solicitud' => now()->toIso8601String(),
            'monto' => (float) ($bloqueo ? ($bloqueo->getAttribute('monto_pago') ?? ($tiquete ? $tiquete->precio_final_tiquete : 0)) : ($tiquete ? $tiquete->precio_final_tiquete : 0)),
            'motivo' => 'Reserva fallida / Fallo de sincronización en emisión de boleto',
            'viaje_id' => $tripId ?? $bloqueo?->horario_ruta_id,
            'asiento_numero' => $seatNumber ?? $bloqueo?->asiento_numero,
        ];

        $this->webhookDispatcher->despachar('transport.booking.refund_triggered', $empresaId, $payloadReembolso);

        if ($bloqueo) {
            $bloqueo->update(['estado' => 'liberado']);
        }
        if ($tiquete) {
            $tiquete->update(['estado' => 'Reembolsado', 'estado_pago' => 'reembolsado']);
        }

        return [
            'status' => 'reembolso_solicitado',
            'webhook_disparado' => true,
            'evento' => 'transport.booking.refund_triggered',
            'mensaje' => 'Se ha disparado el webhook de reembolso hacia la pasarela/banco correspondiente.',
        ];
    }
}
