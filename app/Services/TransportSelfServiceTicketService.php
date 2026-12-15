<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\FailedBookingAuditException;
use App\Exceptions\SeatHoldConflictException;
use App\Exceptions\TripChangeNotAllowedException;
use App\Models\AsientoBloqueoTemporal;
use App\Models\BusPlantillaAsiento;
use App\Models\BusUnidad;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Configuracion;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDetalle;
use App\Models\HorarioRuta;
use App\Models\TiqueteDetalle;
use App\Models\Venta;
use App\Services\Hacienda\ClaveNumericaGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TransportSelfServiceTicketService
{
    /**
     * Mínimo de horas previas a la salida para permitir cambios de viaje.
     */
    public const DEFAULT_MIN_HOURS_BEFORE_DEPARTURE = 2;

    public function __construct(
        private readonly WebhookDispatcherService $webhookDispatcher,
        private readonly ConsecutivoFeService $consecutivoFeService,
        private readonly ClaveNumericaGenerator $claveNumericaGenerator,
    ) {
    }

    /**
     * Procesa la solicitud de autoservicio 'Cambia tu viaje' de forma 100% atómica bajo locks pesimistas:
     * - Bloquea el tiquete origen antes de validar su estado (previene clonación concurrente).
     * - Bloquea ambos HorarioRuta en orden determinístico ascendente (previene deadlocks).
     * - Valida existencia física del asiento en el bus destino y disponibilidad real.
     * - Ajusta `asientos_disponibles` atómicamente en origen (+1) y destino (-1).
     * - Emite y persiste una Nota de Crédito Electrónica real (ComprobanteElectronicoFe tipo '03')
     *   cuando existe saldo a favor del pasajero (FASE 56 — DOM-13).
     *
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
            // 1. Adquirir lock pesimista sobre el boleto origen ANTES de validar su estado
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

            // 2. Re-validar estado del boleto ya protegido por lockForUpdate
            if (in_array($ticket->estado, ['Cancelado', 'Usado', 'Cambiado', 'Reembolsado', 'PendientePago'], true)) {
                throw new TripChangeNotAllowedException(
                    "El boleto #{$codigoBoleto} se encuentra en estado '{$ticket->estado}' y no admite cambios de viaje.",
                    422
                );
            }

            $empresaId = (int) $ticket->empresa_id;
            $oldTripId = (int) $ticket->horario_ruta_id;

            // 3. Adquirir locks pesimistas sobre ambos HorarioRuta en orden determinístico ascendente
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

            // Cargar relaciones de ruta, bus y layout físico de asientos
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

            // 4. Política de anticipación controlada por configuración de la empresa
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

            // 5. Validar existencia física del asiento destino en la unidad/plantilla del bus
            $destBus = $newTrip->bus instanceof BusUnidad ? $newTrip->bus : null;
            $this->validarAsientoFisicoEnBus($destBus, $newSeatNumber);

            // 6. Verificar ocupación real en viaje destino (excluyendo Cancelado, Cambiado y Reembolsado)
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

            // Verificar si el nuevo asiento está en hold vigente por otro usuario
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

            // Verificar cupo disponible cuando el destino es un viaje diferente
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

            // 7. Cálculo exacto de diferencia tarifaria con bcmath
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

            // 8. Crear nuevo tiquete emitido para el nuevo viaje (misma empresa)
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

            // 9. Actualizar y liberar boleto original
            $ticket->update([
                'estado' => 'Cambiado',
                'cambiado_a_tiquete_id' => $nuevoTiquete->id,
                'motivo_cambio' => $motivo,
                'diferencia_tarifa_cambio' => $diferenciaStr,
            ]);

            // 10. Ajustar atómicamente asientos_disponibles en origen (+1) y destino (-1)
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

            // Si existía un bloqueo temporal para el tiquete original, liberarlo
            AsientoBloqueoTemporal::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('horario_ruta_id', $horarioActual->id)
                ->where('asiento_numero', $ticket->asiento_numero)
                ->where('estado', 'bloqueado')
                ->update(['estado' => 'liberado']);

            // 11. Emitir Nota de Crédito Electrónica REAL (ComprobanteElectronicoFe tipo '03') si hay saldo a favor
            $comprobanteCambioId = 'COMP-CAMBIO-' . strtoupper(Str::random(10));
            $notaCredito = null;

            if ($cmpDiferencia < 0) {
                $montoFavorStr = bcmul($diferenciaStr, '-1', 2);
                $notaCredito = $this->emitirNotaCreditoElectronica(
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
     * Valida que el número de asiento solicitado exista físicamente y esté activo en el bus.
     *
     * @throws TripChangeNotAllowedException
     */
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

    /**
     * Persiste una Nota de Crédito Electrónica real (ComprobanteElectronicoFe tipo '03')
     * junto con su línea de detalle y referencia al documento original (FASE 56 — DOM-13).
     *
     * @param numeric-string $montoFavorStr
     * @return array<string, mixed>
     */
    private function emitirNotaCreditoElectronica(
        int $empresaId,
        TiqueteDetalle $ticketOriginal,
        TiqueteDetalle $nuevoTiquete,
        string $montoFavorStr,
        string $motivo
    ): array {
        $fechaEmision = now();
        $empresa = Empresa::withoutGlobalScopes()->find($empresaId);
        $cedulaEmisorRaw = $empresa instanceof Empresa ? (string) ($empresa->num_identificacion_dgt ?? '') : '';
        $cedulaEmisorDigits = preg_replace('/\D/', '', $cedulaEmisorRaw) ?? '';
        $cedulaEmisor = $cedulaEmisorDigits !== '' ? substr($cedulaEmisorDigits, 0, 12) : '3101000001';

        $consecutivoData = $this->consecutivoFeService->obtenerSiguiente($empresaId, [
            'tipo_comprobante' => '03',
            'auto_crear' => true,
        ]);
        $consecutivoCompleto = (string) $consecutivoData['consecutivo_completo'];

        $clave = $this->claveNumericaGenerator->generar(
            $fechaEmision,
            $cedulaEmisor,
            $consecutivoCompleto,
            ClaveNumericaGenerator::SITUACION_NORMAL
        );

        $receptorDigits = preg_replace('/\D/', '', (string) ($ticketOriginal->identificacion_pasajero ?? '')) ?? '';
        $receptorNumId = $receptorDigits !== '' ? substr($receptorDigits, 0, 12) : null;
        $receptorTipoId = match (strlen($receptorDigits)) {
            9 => '01',
            10 => '02',
            11, 12 => '03',
            default => $receptorDigits !== '' ? '04' : null,
        };

        $ticketOriginal->loadMissing([
            'detalleVenta' => static fn ($q) => $q->withoutGlobalScopes(),
        ]);
        $detalleVenta = $ticketOriginal->detalleVenta;
        $ventaId = $detalleVenta instanceof DetalleVenta ? (int) $detalleVenta->venta_id : null;

        /** @var ComprobanteElectronicoFe|null $comprobanteOriginal */
        $comprobanteOriginal = $ventaId !== null
            ? ComprobanteElectronicoFe::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('venta_id', $ventaId)
                ->whereIn('tipo_documento', ['01', '04'])
                ->latest('id')
                ->first()
            : null;

        /** @var ComprobanteElectronicoFe $notaCreditoFe */
        $notaCreditoFe = ComprobanteElectronicoFe::createForTenant($empresaId, [
            'venta_id' => $ventaId,
            'tipo_documento' => '03',
            'clave' => $clave,
            'consecutivo' => $consecutivoCompleto,
            'fecha_emision' => $fechaEmision,
            'receptor_tipo_identificacion' => $receptorTipoId,
            'receptor_numero_identificacion' => $receptorNumId,
            'receptor_nombre' => mb_substr((string) ($ticketOriginal->nombre_pasajero ?? 'Pasajero'), 0, 200),
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'total_servicios_exentos' => $montoFavorStr,
            'total_exento' => $montoFavorStr,
            'total_venta' => $montoFavorStr,
            'total_descuentos' => '0.00000',
            'total_venta_neta' => $montoFavorStr,
            'total_impuesto' => '0.00000',
            'total_comprobante' => $montoFavorStr,
            'condicion_venta' => '01',
            'medio_pago' => '01',
            'estado' => 'pendiente',
            'situacion' => ClaveNumericaGenerator::SITUACION_NORMAL,
            'metadata' => [
                'origen' => 'transport_change_trip',
                'tiquete_anterior_id' => $ticketOriginal->id,
                'tiquete_nuevo_id' => $nuevoTiquete->id,
                'codigo_boleto_anterior' => $ticketOriginal->codigo_boleto,
                'codigo_boleto_nuevo' => $nuevoTiquete->codigo_boleto,
                'motivo' => $motivo,
            ],
        ]);

        FeLineaDetalle::create([
            'comprobante_id' => $notaCreditoFe->id,
            'numero_linea' => 1,
            'codigo_tipo' => '04',
            'codigo' => '6411100000000',
            'detalle' => mb_substr(
                "Diferencia tarifaria a favor por cambio de viaje (boleto #{$ticketOriginal->codigo_boleto} -> #{$nuevoTiquete->codigo_boleto})",
                0,
                200
            ),
            'cantidad' => '1.00000',
            'unidad_medida' => 'Sp',
            'precio_unitario' => $montoFavorStr,
            'monto_total' => $montoFavorStr,
            'monto_descuento' => '0.00000',
            'subtotal' => $montoFavorStr,
            'base_imponible' => $montoFavorStr,
            'impuesto_tarifa' => '0.00',
            'impuesto_monto' => '0.00000',
            'monto_total_linea' => $montoFavorStr,
        ]);

        $refFecha = $comprobanteOriginal !== null
            ? $comprobanteOriginal->fecha_emision
            : ($ticketOriginal->creado_en ?? $fechaEmision);

        FeInformacionReferencia::create([
            'comprobante_id' => $notaCreditoFe->id,
            'tipo_doc' => $comprobanteOriginal !== null ? (string) $comprobanteOriginal->tipo_documento : '04',
            'numero' => $comprobanteOriginal !== null
                ? (string) $comprobanteOriginal->clave
                : mb_substr((string) ($ticketOriginal->codigo_boleto ?? $ticketOriginal->id), 0, 50),
            'fecha_emision' => $refFecha,
            'codigo' => '02', // Corrige monto de documento de referencia (Nota 9 Hacienda v4.4)
            'razon' => mb_substr("Saldo a favor por cambio a tarifa menor ({$motivo})", 0, 180),
        ]);

        return [
            'comprobante_fe_id' => $notaCreditoFe->id,
            'tipo_documento' => '03',
            'clave' => $notaCreditoFe->clave,
            'consecutivo' => $notaCreditoFe->consecutivo,
            'numero_nota_credito' => $notaCreditoFe->consecutivo,
            'estado_fe' => $notaCreditoFe->estado,
            'monto_saldo_favor' => (float) $montoFavorStr,
            'moneda' => 'CRC',
            'vigencia_dias' => 90,
            'beneficiario' => $ticketOriginal->nombre_pasajero,
            'cedula' => $ticketOriginal->identificacion_pasajero,
            'mensaje' => 'Nota de Crédito Electrónica (tipo 03) registrada en Facturación Electrónica por diferencia tarifaria a favor del pasajero.',
        ];
    }

    /**
     * Endpoint de auditoría rápida para 'Reserva fallida' o pagos desincronizados.
     *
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

        // 1. Localizar registros asociados a la referencia estrictamente dentro de la empresa autenticada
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

        // 2. Determinar diagnóstico real basado en evidencia verificada en BD (sin asumir pago confirmado)
        $cobroEvidenciado = $venta !== null
            || ($tiquete !== null && $tiquete->estado_pago === 'pagado')
            || ($bloqueo !== null && $bloqueo->pasarela_referencia === $referencia && (float) ($bloqueo->getAttribute('monto_pago') ?? 0) > 0);

        $estadoCobro = $cobroEvidenciado ? 'verificado_en_sistema' : 'no_verificado';
        $estadoEmision = 'no_emitido';
        $diagnostico = '';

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

        // 3. Ejecutar acción solicitada exigiendo registro previo verificado
        $resultadoAccion = null;

        if ($action === 'reissue') {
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

            $resultadoAccion = DB::transaction(static function () use (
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

                // Verificar si el asiento original sigue libre (excluyendo Cancelado, Cambiado y Reembolsado)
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
        } elseif ($action === 'refund') {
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

            $resultadoAccion = [
                'status' => 'reembolso_solicitado',
                'webhook_disparado' => true,
                'evento' => 'transport.booking.refund_triggered',
                'mensaje' => 'Se ha disparado el webhook de reembolso hacia la pasarela/banco correspondiente.',
            ];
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
}
