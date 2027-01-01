<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\API\VentaCreateDTO;
use App\Events\InventarioBajoEvent;
use App\Events\VentaCreadaEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use App\Exceptions\VentaException;
use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\CuentaPorCobrar;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\Ventas\VentaAccountingRecorder;
use App\Services\Ventas\VentaCancellationService;
use App\Services\Ventas\VentaElectronicInvoiceOrchestrator;
use App\Services\Ventas\VentaPdfReportBuilder;
use App\Services\Ventas\VentaStockDetailProcessor;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * VentaService - Fachada transaccional de Gestión de Ventas (FASE 50 / FASE 61.2).
 *
 * Delega stock/detalles (`VentaStockDetailProcessor`), contabilidad (`VentaAccountingRecorder`),
 * facturación electrónica (`VentaElectronicInvoiceOrchestrator`), anulaciones
 * (`VentaCancellationService`) y reportes PDF (`VentaPdfReportBuilder`).
 */
class VentaService
{
    private readonly VentaAccountingRecorder $accountingRecorder;

    private readonly VentaElectronicInvoiceOrchestrator $electronicInvoiceOrchestrator;

    private readonly VentaPdfReportBuilder $pdfReportBuilder;

    private readonly VentaCancellationService $cancellationService;

    private readonly VentaStockDetailProcessor $stockDetailProcessor;

    public function __construct(
        ?AsientoContableService $asientoContableService = null,
        ?ConsecutivoFeService $consecutivoFeService = null,
        ?VentaAccountingRecorder $accountingRecorder = null,
        ?VentaElectronicInvoiceOrchestrator $electronicInvoiceOrchestrator = null,
        ?VentaPdfReportBuilder $pdfReportBuilder = null,
        ?VentaCancellationService $cancellationService = null,
        ?VentaStockDetailProcessor $stockDetailProcessor = null,
    ) {
        $asientoService = $asientoContableService ?? new AsientoContableService();
        $consecutivoService = $consecutivoFeService ?? new ConsecutivoFeService();

        $this->accountingRecorder = $accountingRecorder ?? new VentaAccountingRecorder($asientoService);
        $this->electronicInvoiceOrchestrator = $electronicInvoiceOrchestrator ?? new VentaElectronicInvoiceOrchestrator($consecutivoService);
        $this->pdfReportBuilder = $pdfReportBuilder ?? new VentaPdfReportBuilder();
        $this->cancellationService = $cancellationService ?? new VentaCancellationService(
            $this->accountingRecorder,
            $this->electronicInvoiceOrchestrator,
        );
        $this->stockDetailProcessor = $stockDetailProcessor ?? new VentaStockDetailProcessor();
    }

    /**
     * Crear una nueva venta con orquestación atómica ERP + Hacienda FE v4.4.
     */
    public function crear(VentaCreateDTO $dto): Venta
    {
        return DB::transaction(function () use ($dto): Venta {
            $empresaId = $dto->getEmpresaId();

            /** @var Empresa $empresa */
            $empresa = Empresa::where('id', $empresaId)->lockForUpdate()->firstOrFail();
            $identificacionDgt = preg_replace('/\D/', '', (string) ($empresa->num_identificacion_dgt ?? '')) ?? '';
            if ($identificacionDgt === '') {
                throw new VentaException(
                    'La empresa no tiene configurado un número de identificación DGT válido para emitir comprobantes electrónicos.',
                    422
                );
            }

            $sucursal = $this->validarSucursal($dto->getSucursalId(), $empresaId);
            $cliente = $this->validarCliente($dto->getClienteId(), $empresaId);
            $this->validarUsuario($dto->getUsuarioId(), $empresaId);

            $almacen = $dto->getAlmacenId() !== null
                ? $this->validarAlmacen($dto->getAlmacenId(), $empresaId)
                : null;

            $detalles = $dto->getDetalles();
            $productos = $this->validarProductos($dto->getProductoIds(), $empresaId);
            $inventariosBloqueados = $this->stockDetailProcessor->validarYBloquearStock($detalles, $almacen);

            $ventaData = $dto->toArray();
            unset($ventaData['empresa_id']);

            $esCredito = $this->esVentaCredito($dto);
            $plazoDias = $dto->plazo_credito_dias ?? ($esCredito ? 30 : 0);
            $ventaData['plazo_credito_dias'] = $plazoDias;
            $ventaData['condicion_pago'] = $esCredito ? 'Credito' : 'Contado';
            $ventaData['condicion_venta_dgt'] = $esCredito ? '02' : '01';
            $ventaData['numero_comprobante'] = $this->generarNumeroComprobante(
                $empresaId,
                (string) $ventaData['tipo_comprobante']
            );

            /** @var Venta $venta */
            $venta = Venta::createForTenant($empresaId, $ventaData);

            $resultadoDetalles = $this->stockDetailProcessor->procesarDetallesYStock(
                $venta,
                $detalles,
                $productos,
                $almacen,
                $inventariosBloqueados
            );

            $subtotalBruto = $resultadoDetalles['subtotal'];
            $totalDescuentos = $resultadoDetalles['descuentos'];
            $subtotalNeto = bcsub($subtotalBruto, $totalDescuentos, 2);
            $totalImpuestos = $resultadoDetalles['impuestos'];
            $totalVenta = bcadd($subtotalNeto, $totalImpuestos, 2);
            $productosBajoStock = $resultadoDetalles['bajo_stock'];

            $venta->update([
                'subtotal_bruto_total' => $subtotalBruto,
                'monto_descuento_total' => $totalDescuentos,
                'subtotal_neto_total' => $subtotalNeto,
                'monto_impuesto_total' => $totalImpuestos,
                'monto_total_venta' => $totalVenta,
            ]);

            if ($esCredito && bccomp($totalVenta, '0.00', 2) > 0) {
                $fechaEmisionDate = Carbon::parse($dto->fecha_venta);
                CuentaPorCobrar::createForTenant($empresaId, [
                    'cliente_id' => $cliente->id,
                    'venta_id' => $venta->id,
                    'numero_documento' => $venta->numero_comprobante,
                    'fecha_emision' => $fechaEmisionDate->toDateString(),
                    'fecha_vencimiento' => $fechaEmisionDate->copy()->addDays(max(1, $plazoDias))->toDateString(),
                    'moneda' => $venta->moneda ?? 'CRC',
                    'monto_original' => $totalVenta,
                    'monto_pagado' => '0.00',
                    'monto_pendiente' => $totalVenta,
                    'estado' => 'Pendiente',
                    'observaciones' => "Cuenta por cobrar generada automáticamente por venta {$venta->numero_comprobante}",
                    'activo' => true,
                ]);
            }

            $this->accountingRecorder->generarAsientoVenta(
                $venta,
                $subtotalNeto,
                $totalImpuestos,
                $totalVenta,
                $esCredito
            );

            $feResult = $this->electronicInvoiceOrchestrator->crearComprobanteParaVenta(
                $venta,
                $dto,
                $sucursal,
                $cliente,
                $identificacionDgt,
                $esCredito,
                $plazoDias,
                $resultadoDetalles,
                $subtotalBruto,
                $totalDescuentos,
                $subtotalNeto,
                $totalImpuestos,
                $totalVenta
            );

            $comprobanteId = $feResult['comprobante_id'];
            $certificadoId = $feResult['certificado_id'];
            $ventaEventPayload = [
                'venta_id' => $venta->id,
                'numero_comprobante' => $venta->numero_comprobante,
                'monto_total' => $venta->monto_total_venta,
                'cliente_id' => $venta->cliente_id,
                'estado' => $venta->estado_venta,
            ];

            $outbox = app(OutboxService::class);
            $outbox->record(
                $empresaId,
                'venta.creada',
                $ventaEventPayload,
                'venta',
                $venta->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );

            foreach ($productosBajoStock as $alerta) {
                $outbox->record(
                    $empresaId,
                    'inventario.bajo',
                    $alerta,
                    'producto',
                    $alerta['producto_id'] ?? null,
                    OutboxEvent::CHANNEL_WEBHOOK
                );
            }

            DB::afterCommit(static function () use ($empresaId, $comprobanteId, $certificadoId, $ventaEventPayload, $productosBajoStock): void {
                VentaCreadaEvent::dispatch($empresaId, $ventaEventPayload, true);

                foreach ($productosBajoStock as $alerta) {
                    InventarioBajoEvent::dispatch($empresaId, $alerta, true);
                }

                if ($certificadoId !== null) {
                    EnviarComprobanteJob::dispatch($comprobanteId, $certificadoId, $empresaId);
                }
            });

            return $venta->load(['cliente', 'detalles.producto', 'empresa', 'sucursal', 'usuario', 'facturaElectronica']);
        });
    }

    public function obtener(int $ventaId): ?Venta
    {
        return Venta::with([
            'empresa', 'sucursal', 'cliente', 'usuario', 'formaPago', 'detalles.producto',
        ])->find($ventaId);
    }

    /**
     * @return LengthAwarePaginator<int, Venta>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return Venta::with(['empresa', 'sucursal', 'cliente'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * @return LengthAwarePaginator<int, Venta>
     */
    public function porCliente(int $clienteId, int $perPage = 15): LengthAwarePaginator
    {
        return Venta::where('cliente_id', $clienteId)
            ->with(['detalles.producto', 'cliente'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * @return LengthAwarePaginator<int, Venta>
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return Venta::whereBetween('fecha_venta', [
            $inicio->format('Y-m-d'),
            $fin->format('Y-m-d'),
        ])
            ->with('cliente')
            ->orderBy('fecha_venta', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * Listado de ventas con paginación por cursor (`?pagination=cursor` — FASE 69.3).
     *
     * @return CursorPaginator<int, Venta>
     */
    public function listarCursor(
        int $perPage = 15,
        ?string $cursor = null,
        ?int $clienteId = null,
        ?\DateTime $inicio = null,
        ?\DateTime $fin = null
    ): CursorPaginator {
        $query = Venta::with(['empresa', 'sucursal', 'cliente']);

        if ($clienteId !== null) {
            $query->where('cliente_id', $clienteId);
        }

        if ($inicio !== null && $fin !== null) {
            $query->whereBetween('fecha_venta', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
                ->orderBy('fecha_venta', 'desc');
        }

        return $query->orderBy('id', 'desc')
            ->cursorPaginate(max(1, min(100, $perPage)), ['*'], 'cursor', $cursor);
    }

    public function totalEnPeriodo(\DateTime $inicio, \DateTime $fin): float
    {
        return (float) Venta::whereBetween('fecha_venta', [
            $inicio->format('Y-m-d'),
            $fin->format('Y-m-d'),
        ])->sum('monto_total_venta');
    }

    public function actualizarObservaciones(Venta $venta, string $observaciones): Venta
    {
        $venta->update(['observaciones' => $observaciones]);

        return $venta->fresh() ?? $venta;
    }

    public function cambiarEstado(Venta $venta, string $nuevoEstado): Venta
    {
        $estadosValidos = ['pendiente', 'pagada', 'parcial', 'anulada'];

        if (!in_array($nuevoEstado, $estadosValidos, true)) {
            throw VentaException::estadoInvalido($nuevoEstado);
        }

        if ($nuevoEstado === 'anulada') {
            return $this->anular($venta);
        }

        $venta->update(['estado_venta' => $nuevoEstado]);

        return $venta->fresh() ?? $venta;
    }

    public function anular(Venta $venta, ?string $motivo = null): Venta
    {
        return $this->cancellationService->anular($venta, $motivo);
    }

    /**
     * @param array<string, mixed> $filtros
     */
    public function generarReportePdf(int $empresaId, array $filtros = []): string
    {
        return $this->pdfReportBuilder->generar($empresaId, $filtros);
    }

    private function generarNumeroComprobante(int $empresaId, string $tipoComprobante): string
    {
        $prefijos = [
            'factura' => 'FAC',
            'tiquete' => 'TIQ',
            'nota_credito' => 'NC',
            'nota_debito' => 'ND',
        ];

        $prefijo = $prefijos[$tipoComprobante] ?? 'DOC';

        $ultimaVenta = Venta::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('tipo_comprobante', $tipoComprobante)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $numero = $ultimaVenta !== null ? (int) substr((string) $ultimaVenta->numero_comprobante, -8) + 1 : 1;

        return $prefijo . '-' . str_pad((string) $numero, 8, '0', STR_PAD_LEFT);
    }

    private function validarSucursal(int $sucursalId, int $empresaId): Sucursal
    {
        return Sucursal::withoutGlobalScopes()
            ->where('id', $sucursalId)
            ->where('empresa_id', $empresaId)
            ->firstOrFail();
    }

    private function validarCliente(int $clienteId, int $empresaId): Cliente
    {
        return Cliente::withoutGlobalScopes()
            ->where('id', $clienteId)
            ->where('empresa_id', $empresaId)
            ->firstOrFail();
    }

    private function validarUsuario(int $usuarioId, int $empresaId): Usuario
    {
        $usuario = Usuario::withoutGlobalScopes()
            ->where('id', $usuarioId)
            ->where('empresa_id', $empresaId)
            ->first();

        if (!$usuario) {
            throw new AccessDeniedHttpException('Usuario no pertenece a la empresa');
        }

        return $usuario;
    }

    private function validarAlmacen(int $almacenId, int $empresaId): Almacen
    {
        return Almacen::withoutGlobalScopes()
            ->where('id', $almacenId)
            ->where('empresa_id', $empresaId)
            ->firstOrFail();
    }

    /**
     * @param array<int, mixed> $productoIds
     * @return Collection<int, Producto>
     */
    private function validarProductos(array $productoIds, int $empresaId): Collection
    {
        if (empty($productoIds)) {
            throw ValidationException::withMessages([
                'detalles' => ['Debe incluir al menos un producto'],
            ]);
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $productoIds)));
        $productos = Producto::withoutGlobalScopes()
            ->with(['cabys'])
            ->whereIn('id', $uniqueIds)
            ->where('empresa_id', $empresaId)
            ->get()
            ->keyBy('id');

        if ($productos->count() !== count($uniqueIds)) {
            throw new AccessDeniedHttpException('Uno o más productos no pertenecen a empresa');
        }

        return $productos;
    }

    private function esVentaCredito(VentaCreateDTO $dto): bool
    {
        if (($dto->plazo_credito_dias ?? 0) > 0) {
            return true;
        }

        $tipo = strtolower(trim((string) ($dto->tipo_pago ?? '')));

        return in_array($tipo, ['credito', 'crédito'], true);
    }
}
