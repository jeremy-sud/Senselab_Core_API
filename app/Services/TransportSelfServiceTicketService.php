<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\FailedBookingAuditException;
use App\Exceptions\SeatHoldConflictException;
use App\Exceptions\TripChangeNotAllowedException;
use App\Models\AsientoBloqueoTemporal;
use App\Models\BusPlantillaAsiento;
use App\Models\BusUnidad;
use App\Models\Configuracion;
use App\Models\HorarioRuta;
use App\Models\TiqueteDetalle;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Services\Transport\TransportCreditNoteIssuer;
use App\Services\Transport\TransportFailedBookingVerifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Servicio de autoservicio de boletos TIG (FASE 56 / FASE 61.4).
 *
 * Delega emisión de Nota de Crédito Electrónica tipo '03' a `TransportCreditNoteIssuer`
 * y auditoría/reemisión/reembolso de reservas fallidas a `TransportFailedBookingVerifier`.
 */
class TransportSelfServiceTicketService
{
    public const int DEFAULT_MIN_HOURS_BEFORE_DEPARTURE = 2;

    private readonly TransportCreditNoteIssuer $creditNoteIssuer;

    private readonly TransportFailedBookingVerifier $failedBookingVerifier;

    public function __construct(
        private readonly WebhookDispatcherService $webhookDispatcher,
        private readonly ConsecutivoFeService $consecutivoFeService,
        private readonly ClaveNumericaGenerator $claveNumericaGenerator,
        ?TransportCreditNoteIssuer $creditNoteIssuer = null,
        ?TransportFailedBookingVerifier $failedBookingVerifier = null,
    ) {
        $this->creditNoteIssuer = $creditNoteIssuer ?? new TransportCreditNoteIssuer(
            $this->consecutivoFeService,
            $this->claveNumericaGenerator,
        );
        $this->failedBookingVerifier = $failedBookingVerifier ?? new TransportFailedBookingVerifier(
            $this->webhookDispatcher,
        );
    }

    /**
     * @param array{
     *     codigo_boleto: string,
     *     identificacion_pasajero: string,
     *     nuevo_horario_ruta_id: int,
     *     nuevo_asiento_numero: string,
     *     motivo?: string|null,
     *     horas_minimas_anticipacion?: int|null
     * } $data
     * @return array<string, mixed>
     *
     * @throws TripChangeNotAllowedException
     * @throws SeatHoldConflictException
     */
    public function changeTrip(array $data): array
    {
        $codigoBoleto = trim($data['codigo_boleto']);
        $identificacion = trim($data['identificacion_pasajero']);
        $cleanId = preg_replace('/[^0-9A-Za-z]/', '', $identificacion) ?? '';
        $newTripId = (int) $data['nuevo_horario_ruta_id'];
        $newSeatNumber = trim((string) $data['nuevo_asiento_numero']);
        $motivo = $data['motivo'] ?? 'Cambio voluntario de viaje (Autoservicio TIG)';

        /** @var array<string, mixed> $resultadoCambio */
        $resultadoCambio = DB::transaction(function () use (
            $codigoBoleto,
            $identificacion,
            $cleanId,
            $newTripId,
            $newSeatNumber,
            $motivo
        ): array {
            /** @var TiqueteDetalle|null $ticket */
            $ticket = TiqueteDetalle::withoutGlobalScopes()
                ->where('codigo_boleto', $codigoBoleto)
                ->where(function ($query) use ($identificacion, $cleanId): void {
                    $query->where('identificacion_pasajero', $identificacion)
                        ->orWhereRaw("REPLACE(REPLACE(identificacion_pasajero, '-', ''), ' ', '') = ?", [$cleanId]);
                })
                ->where('eliminado', false)
                ->lockForUpdate()
                ->first();

            if (! $ticket) {
                throw new TripChangeNotAllowedException(
                    "No se encontró ningún boleto activo para el código '{$codigoBoleto}' asociado a la identificación proporcionada.",
                    404
                );
            }

            if (in_array($ticket->estado, ['Cancelado', 'Usado', 'Cambiado', 'Reembolsado', 'PendientePago'], true)) {
                throw new TripChangeNotAllowedException(
                    "El boleto #{$codigoBoleto} se encuentra en estado '{$ticket->estado}' y no admite cambios de viaje.",
                    422
                );
            }

            $empresaId = (int) $ticket->empresa_id;
            $oldTripId = (int) $ticket->horario_ruta_id;

            $tripIds = array_values(array_unique([$oldTripId, $newTripId]));
            sort($tripIds);

            $lockedTrips = HorarioRuta::withoutGlobalScopes()
                ->whereIn('id', $tripIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var HorarioRuta|null $horarioActual */
            $horarioActual = $lockedTrips->get($oldTripId);
            if (! $horarioActual) {
                throw new TripChangeNotAllowedException('El boleto no tiene un horario de ruta válido asociado.', 422);
            }

            /** @var HorarioRuta|null $newTrip */
            $newTrip = $lockedTrips->get($newTripId);
            if (! $newTrip) {
                throw new TripChangeNotAllowedException("El nuevo viaje seleccionado (ID {$newTripId}) no existe.", 404);
            }

            if ((int) $newTrip->empresa_id !== $empresaId) {
                throw new TripChangeNotAllowedException(
                    'No es posible cambiar el boleto hacia un viaje perteneciente a otra empresa transportista.',
                    403
                );
            }

            if ($newTrip->id === $horarioActual->id && $newSeatNumber === (string) $ticket->asiento_numero) {
                throw new TripChangeNotAllowedException('El nuevo viaje y asiento seleccionados son idénticos a los actuales.', 422);
            }

            $horarioActual->load([
                'ruta' => static fn ($q) => $q->withoutGlobalScopes(),
                'bus' => static fn ($q) => $q->withoutGlobalScopes(),
            ]);
            $newTrip->load([
                'ruta' => static fn ($q) => $q->withoutGlobalScopes(),
                'bus' => static fn ($q) => $q->withoutGlobalScopes()->with([
                    'asientos' => static fn ($aq) => $aq->withoutGlobalScopes(),
                    'plantilla' => static fn ($pq) => $pq->withoutGlobalScopes()->with([
                        'asientos' => static fn ($aq) => $aq->withoutGlobalScopes(),
                    ]),
                ]),
            ]);

            $configuredMinHours = Configuracion::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('clave', 'transporte_horas_minimas_cambio_viaje')
                ->value('valor');
            $minHours = is_numeric($configuredMinHours) && (int) $configuredMinHours >= 1
                ? (int) $configuredMinHours
                : self::DEFAULT_MIN_HOURS_BEFORE_DEPARTURE;

            $fechaSalidaStr = $horarioActual->fecha_salida->format('Y-m-d');
            $horaSalidaStr = $horarioActual->hora_salida ?: '00:00:00';
            $salidaOriginal = Carbon::parse("{$fechaSalidaStr} {$horaSalidaStr}");
            $horasRestantes = now()->diffInHours($salidaOriginal, false);

            if ($horasRestantes < $minHours) {
                throw new TripChangeNotAllowedException(
                    "Política de autoservicio no superada: El viaje original sale en {$horasRestantes} hora(s). Se requiere un mínimo de {$minHours} horas de anticipación a la salida para autorizar cambios.",
                    422
                );
            }

            $destBus = $newTrip->bus instanceof BusUnidad ? $newTrip->bus : null;
            $this->validarAsientoFisicoEnBus($destBus, $newSeatNumber);

            $occupiedInNewTrip = TiqueteDetalle::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $newTrip->id)
                ->where('asiento_numero', $newSeatNumber)
                ->where('eliminado', false)
                ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
                ->lockForUpdate()
                ->exists();

            if ($occupiedInNewTrip) {
                throw new SeatHoldConflictException("El asiento #{$newSeatNumber} en el nuevo viaje ya ha sido adquirido por otro pasajero.", 409);
            }

            $heldInNewTrip = AsientoBloqueoTemporal::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $newTrip->id)
                ->where('asiento_numero', $newSeatNumber)
                ->where('estado', 'bloqueado')
                ->where('expira_en', '>', now())
                ->lockForUpdate()
                ->exists();

            if ($heldInNewTrip) {
                throw new SeatHoldConflictException("El asiento #{$newSeatNumber} en el nuevo viaje se encuentra retenido temporalmente por otro cliente.", 409);
            }

            $destCapacidad = $destBus !== null ? (int) ($destBus->capacidad_asientos ?? 40) : 40;
            $destDisponibles = null;
            if ($newTrip->id !== $horarioActual->id) {
                if ($newTrip->asientos_disponibles !== null) {
                    $destDisponibles = (int) $newTrip->asientos_disponibles;
                } else {
                    $destVendidos = TiqueteDetalle::withoutGlobalScopes()
                        ->where('empresa_id', $empresaId)
                        ->where('horario_ruta_id', $newTrip->id)
                        ->where('eliminado', false)
                        ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
                        ->count();
                    $destDisponibles = max(0, $destCapacidad - $destVendidos);
                }

                if ($destDisponibles <= 0) {
                    throw new TripChangeNotAllowedException(
                        'El nuevo viaje seleccionado no cuenta con asientos disponibles.',
                        422
                    );
                }
            }

            $precioAnteriorStr = AresepTransportService::parseFloat((float) $ticket->precio_final_tiquete, 2);
            $rutaNueva = $newTrip->ruta;
            $precioNuevoFloat = (float) ($rutaNueva
                ? ($rutaNueva->getAttribute('precio_general')
                    ?? $rutaNueva->getAttribute('precio')
                    ?? $rutaNueva->getAttribute('tarifa_base')
                    ?? (float) $precioAnteriorStr)
                : (float) $precioAnteriorStr);
            $precioNuevoStr = AresepTransportService::parseFloat($precioNuevoFloat, 2);
            $diferenciaStr = bcsub($precioNuevoStr, $precioAnteriorStr, 2);

            $cmpDiferencia = bccomp($diferenciaStr, '0.00', 2);
            $requierePagoAdicional = $cmpDiferencia > 0;
            $estadoNuevoTiquete = $requierePagoAdicional ? 'PendientePago' : 'Vendido';
            $estadoPagoNuevoTiquete = $requierePagoAdicional ? 'pendiente' : 'pagado';

            $nuevoCodigoBoleto = 'TIG-' . strtoupper(Str::random(8));

            $nuevoTiquete = TiqueteDetalle::createForTenant($empresaId, [
                'detalle_venta_id' => $ticket->detalle_venta_id,
                'horario_ruta_id' => $newTrip->id,
                'parada_origen_id' => $ticket->parada_origen_id,
                'parada_destino_id' => $ticket->parada_destino_id,
                'asiento_numero' => $newSeatNumber,
                'codigo_boleto' => $nuevoCodigoBoleto,
                'pasarela_referencia' => $ticket->pasarela_referencia,
                'nombre_pasajero' => $ticket->nombre_pasajero,
                'identificacion_pasajero' => $ticket->identificacion_pasajero,
                'precio_final_tiquete' => $precioNuevoStr,
                'tipo_tarifa' => $ticket->tipo_tarifa ?? 'general',
                'estado' => $estadoNuevoTiquete,
                'estado_pago' => $estadoPagoNuevoTiquete,
                'motivo_cambio' => "Emitido en sustitución de boleto #{$ticket->codigo_boleto} (Asiento #{$ticket->asiento_numero})",
                'diferencia_tarifa_cambio' => $diferenciaStr,
                'activo' => true,
                'eliminado' => false,
            ]);

            $ticket->update([
                'estado' => 'Cambiado',
                'cambiado_a_tiquete_id' => $nuevoTiquete->id,
                'motivo_cambio' => $motivo,
                'diferencia_tarifa_cambio' => $diferenciaStr,
            ]);

            if ($newTrip->id !== $horarioActual->id) {
                $srcBus = $horarioActual->bus instanceof BusUnidad ? $horarioActual->bus : null;
                $srcCapacidad = $srcBus !== null ? (int) ($srcBus->capacidad_asientos ?? 40) : 40;
                if ($horarioActual->asientos_disponibles !== null) {
                    $srcNuevo = min($srcCapacidad, (int) $horarioActual->asientos_disponibles + 1);
                } else {
                    $srcVendidos = TiqueteDetalle::withoutGlobalScopes()
                        ->where('empresa_id', $empresaId)
                        ->where('horario_ruta_id', $horarioActual->id)
                        ->where('eliminado', false)
                        ->whereNotIn('estado', TiqueteDetalle::ESTADOS_ASIENTO_LIBERADO)
                        ->count();
                    $srcNuevo = max(0, $srcCapacidad - $srcVendidos);
                }

                $horarioActual->update(['asientos_disponibles' => $srcNuevo]);
                $newTrip->update(['asientos_disponibles' => max(0, ((int) $destDisponibles) - 1)]);
            }

            AsientoBloqueoTemporal::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $horarioActual->id)
                ->where('asiento_numero', $ticket->asiento_numero)
                ->where('estado', 'bloqueado')
                ->update(['estado' => 'liberado']);

            $comprobanteCambioId = 'COMP-CAMBIO-' . strtoupper(Str::random(10));
            $notaCredito = null;

            if ($cmpDiferencia < 0) {
                $montoFavorStr = bcmul($diferenciaStr, '-1', 2);
                $notaCredito = $this->creditNoteIssuer->emitirNotaCreditoElectronica(
                    $empresaId,
                    $ticket,
                    $nuevoTiquete,
                    $montoFavorStr,
                    $motivo
                );
            }

            $diferenciaFloat = (float) $diferenciaStr;
            $precioAnteriorFloat = (float) $precioAnteriorStr;

            Log::info('[Autoservicio TIG] Cambio de viaje completado exitosamente', [
                'boleto_original' => $ticket->codigo_boleto,
                'boleto_nuevo' => $nuevoCodigoBoleto,
                'viaje_anterior' => $horarioActual->id,
                'viaje_nuevo' => $newTrip->id,
                'diferencia' => $diferenciaStr,
                'nota_credito_fe_id' => $notaCredito['comprobante_fe_id'] ?? null,
            ]);

            return [
                'success' => true,
                'mensaje' => 'Cambio de viaje procesado con éxito.',
                'comprobante_cambio' => [
                    'comprobante_id' => $comprobanteCambioId,
                    'fecha_cambio' => now()->toIso8601String(),
                    'motivo' => $motivo,
                    'tarifa_original' => $precioAnteriorFloat,
                    'tarifa_nueva' => $precioNuevoFloat,
                    'diferencia_tarifa' => $diferenciaFloat,
                    'tipo_liquidacion' => $cmpDiferencia > 0 ? 'cobro_adicional' : ($cmpDiferencia < 0 ? 'saldo_a_favor' : 'sin_diferencia'),
                    'monto_adicional_a_pagar' => $cmpDiferencia > 0 ? $diferenciaFloat : 0.0,
                    'saldo_a_favor' => $cmpDiferencia < 0 ? (float) bcmul($diferenciaStr, '-1', 2) : 0.0,
                    'nota_credito' => $notaCredito,
                ],
                'boleto_anterior' => [
                    'id' => $ticket->id,
                    'codigo_boleto' => $ticket->codigo_boleto ?? (string) $ticket->id,
                    'asiento_numero' => $ticket->asiento_numero,
                    'horario_ruta_id' => $horarioActual->id,
                    'salida_original' => $salidaOriginal->toIso8601String(),
                    'estado' => 'Cambiado (Asiento liberado)',
                ],
                'boleto_nuevo' => [
                    'id' => $nuevoTiquete->id,
                    'codigo_boleto' => $nuevoCodigoBoleto,
                    'asiento_numero' => $nuevoTiquete->asiento_numero,
                    'horario_ruta_id' => $newTrip->id,
                    'ruta' => ($rutaNueva ? (string) ($rutaNueva->origen ?? 'Origen') : 'Origen') . ' - ' . ($rutaNueva ? (string) ($rutaNueva->destino ?? 'Destino') : 'Destino'),
                    'fecha_salida' => $newTrip->fecha_salida->format('Y-m-d'),
                    'hora_salida' => $newTrip->hora_salida,
                    'pasajero' => $nuevoTiquete->nombre_pasajero,
                    'identificacion' => $nuevoTiquete->identificacion_pasajero,
                    'precio_final' => $nuevoTiquete->precio_final_tiquete,
                    'estado' => $nuevoTiquete->estado,
                ],
            ];
        });

        return $resultadoCambio;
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
        return $this->failedBookingVerifier->verifyFailedBooking($data, $empresaId);
    }

    private function validarAsientoFisicoEnBus(?BusUnidad $bus, string $seatNumber): void
    {
        if ($seatNumber === '') {
            throw new TripChangeNotAllowedException('Debe indicar un número de asiento válido.', 422);
        }

        $seatsConfig = collect();
        if ($bus !== null && $bus->asientos->isNotEmpty()) {
            $seatsConfig = $bus->asientos;
        } elseif ($bus !== null && $bus->plantilla instanceof BusPlantillaAsiento && $bus->plantilla->asientos->isNotEmpty()) {
            $seatsConfig = $bus->plantilla->asientos;
        }

        if ($seatsConfig->isNotEmpty()) {
            $seatFound = $seatsConfig->first(
                static fn ($celda): bool => (string) ($celda->numero_asiento ?? '') === $seatNumber
                    && (bool) $celda->es_asiento
                    && (bool) $celda->activo
            );

            if ($seatFound === null) {
                throw new TripChangeNotAllowedException(
                    "El asiento #{$seatNumber} no existe o no está habilitado en el bus asignado al nuevo viaje.",
                    422
                );
            }

            return;
        }

        $capacidad = $bus !== null ? (int) ($bus->capacidad_asientos ?? 40) : 40;
        if (! ctype_digit($seatNumber) || (int) $seatNumber < 1 || (int) $seatNumber > $capacidad) {
            throw new TripChangeNotAllowedException(
                "El asiento #{$seatNumber} excede la capacidad física del bus ({$capacidad} asientos).",
                422
            );
        }
    }
}
