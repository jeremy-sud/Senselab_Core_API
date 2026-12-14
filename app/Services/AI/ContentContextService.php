<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\Cliente;
use App\Models\CuentaBancaria;
use App\Models\CuentaPorCobrar;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Venta;
use Carbon\Carbon;

/**
 * Servicio de resolución de contexto ERP para generadores y clasificadores IA.
 * Reemplaza todos los DB::table() en ContentController y CabysController usando
 * exclusivamente modelos Eloquent tenant-scoped y columnas reales del esquema.
 */
class ContentContextService
{
    /**
     * Obtiene contexto de la empresa emisora incluyendo cuenta bancaria principal real (IBAN).
     *
     * @return array<string, mixed>
     */
    public function getEmpresaContext(int $empresaId): array
    {
        $empresa = Empresa::withoutGlobalScopes()->find($empresaId);

        $cuentaPrincipal = CuentaBancaria::query()
            ->where('empresa_id', $empresaId)
            ->where('activa', true)
            ->where('eliminado', false)
            ->orderByDesc('es_principal')
            ->first();

        return [
            'id' => $empresaId,
            'nombre' => $empresa !== null ? ($empresa->nombre ?? 'Empresa') : 'Empresa',
            'cedula' => $empresa !== null ? ($empresa->num_identificacion_dgt ?? '') : '',
            'telefono' => $empresa !== null ? ($empresa->telefono ?? '') : '',
            'email' => $empresa !== null ? ($empresa->email ?? '') : '',
            'direccion' => $empresa !== null ? ($empresa->direccion ?? 'San José, Costa Rica') : 'San José, Costa Rica',
            'cuenta_bancaria_banco' => $cuentaPrincipal !== null ? $cuentaPrincipal->banco : null,
            'cuenta_bancaria_iban' => $cuentaPrincipal !== null ? $cuentaPrincipal->iban : null,
            'cuenta_bancaria_moneda' => $cuentaPrincipal !== null
                ? ($cuentaPrincipal->moneda ?? ($empresa !== null ? ($empresa->moneda_defecto ?? 'CRC') : 'CRC'))
                : ($empresa !== null ? ($empresa->moneda_defecto ?? 'CRC') : 'CRC'),
        ];
    }

    /**
     * Obtiene datos del cliente verificando estrictamente pertenencia al tenant.
     *
     * @return array<string, mixed>|null
     */
    public function getClienteContext(int $empresaId, int $clienteId): ?array
    {
        $cliente = Cliente::query()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->find($clienteId);

        if ($cliente === null) {
            return null;
        }

        return [
            'id' => $cliente->id,
            'nombre' => $cliente->nombre,
            'numero_identificacion' => $cliente->numero_identificacion ?? '',
            'email' => $cliente->email ?? '',
            'telefono' => $cliente->telefono ?? '',
        ];
    }

    /**
     * Obtiene una cuenta por cobrar (o venta pendiente) del cliente dentro del tenant.
     *
     * @param array<int, int>|null $documentoIds
     * @return array<string, mixed>|null
     */
    public function getPendingReceivableContext(int $empresaId, int $clienteId, ?array $documentoIds = null): ?array
    {
        $cliente = Cliente::query()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->find($clienteId);

        if ($cliente === null) {
            return null;
        }

        $cxcQuery = CuentaPorCobrar::query()
            ->with('venta')
            ->where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->where('eliminado', false)
            ->where('monto_pendiente', '>', 0)
            ->whereNotIn('estado', ['pagada', 'Pagada', 'anulada', 'Anulada']);

        if (!empty($documentoIds)) {
            $cxcQuery->where(function ($q) use ($documentoIds): void {
                $q->whereIn('id', $documentoIds)
                    ->orWhereIn('venta_id', $documentoIds);
            });
        }

        $cxc = $cxcQuery->orderBy('fecha_vencimiento')->first();

        if ($cxc !== null) {
            $fechaVencimiento = $this->asCarbon($cxc->getAttribute('fecha_vencimiento'));

            $diasMora = $fechaVencimiento->isPast()
                ? (int) $fechaVencimiento->diffInDays(now())
                : 0;

            $ventaRel = $cxc->venta;

            return [
                'cliente_nombre' => $cliente->nombre,
                'cliente_email' => $cliente->email ?? '',
                'cliente_cedula' => $cliente->numero_identificacion ?? '',
                'numero_factura' => $cxc->numero_documento ?? ($ventaRel !== null ? $ventaRel->numero_comprobante : null) ?? (string) $cxc->id,
                'fecha_emision' => $this->asCarbon($cxc->getAttribute('fecha_emision'))->format('Y-m-d'),
                'fecha_vencimiento' => $fechaVencimiento->format('Y-m-d'),
                'monto_original' => (float) $cxc->monto_original,
                'saldo_pendiente' => (float) $cxc->monto_pendiente,
                'dias_mora' => $diasMora,
            ];
        }

        // Respaldo: buscar ventas no anuladas ni pagadas si aún no se generó CxC
        $ventaQuery = Venta::query()
            ->where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->where('eliminado', false)
            ->whereNotIn('estado_venta', ['anulada', 'Anulada', 'pagada', 'Pagada']);

        if (!empty($documentoIds)) {
            $ventaQuery->whereIn('id', $documentoIds);
        }

        $venta = $ventaQuery->orderBy('fecha_vencimiento')->first();

        if ($venta === null) {
            return null;
        }

        $fechaVencimiento = $this->asCarbon($venta->getAttribute('fecha_vencimiento'));

        $diasMora = $fechaVencimiento->isPast()
            ? (int) $fechaVencimiento->diffInDays(now())
            : 0;

        return [
            'cliente_nombre' => $cliente->nombre,
            'cliente_email' => $cliente->email ?? '',
            'cliente_cedula' => $cliente->numero_identificacion ?? '',
            'numero_factura' => $venta->numero_comprobante ?? $venta->consecutivo_hacienda ?? (string) $venta->id,
            'fecha_emision' => $this->asCarbon($venta->getAttribute('fecha_venta'))->format('Y-m-d'),
            'fecha_vencimiento' => $fechaVencimiento->format('Y-m-d'),
            'monto_original' => (float) $venta->monto_total_venta,
            'saldo_pendiente' => (float) $venta->monto_total_venta,
            'dias_mora' => $diasMora,
        ];
    }

    /**
     * Resuelve el contexto de una factura/venta (buscando primero en Venta y luego en CuentaPorCobrar).
     *
     * @return array<string, mixed>|null
     */
    public function getInvoiceDocumentContext(int $empresaId, int $documentId): ?array
    {
        $venta = Venta::query()
            ->with('cliente')
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->find($documentId);

        if ($venta !== null) {
            $cxc = CuentaPorCobrar::query()
                ->where('empresa_id', $empresaId)
                ->where('venta_id', $venta->id)
                ->where('eliminado', false)
                ->first();

            $rawVenc = $cxc !== null && $cxc->getAttribute('fecha_vencimiento') !== null
                ? $cxc->getAttribute('fecha_vencimiento')
                : $venta->getAttribute('fecha_vencimiento');
            $vencCarbon = $this->asCarbon($rawVenc);

            $diasMora = $vencCarbon->isPast() ? (int) $vencCarbon->diffInDays(now()) : 0;
            $clienteRel = $venta->cliente;

            return [
                'cliente_nombre' => $clienteRel !== null ? $clienteRel->nombre : 'Cliente',
                'cliente_cedula' => $clienteRel !== null ? ($clienteRel->numero_identificacion ?? '') : '',
                'numero_factura' => $venta->numero_comprobante ?? $venta->consecutivo_hacienda ?? (string) $venta->id,
                'fecha_emision' => $this->asCarbon($venta->getAttribute('fecha_venta'))->format('Y-m-d'),
                'fecha_vencimiento' => $vencCarbon->format('Y-m-d'),
                'monto_original' => (float) $venta->monto_total_venta,
                'saldo_pendiente' => $cxc !== null ? (float) $cxc->monto_pendiente : (float) $venta->monto_total_venta,
                'dias_mora' => $diasMora,
            ];
        }

        $cxc = CuentaPorCobrar::query()
            ->with('cliente')
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->find($documentId);

        if ($cxc === null) {
            return null;
        }

        $vencCarbon = $this->asCarbon($cxc->getAttribute('fecha_vencimiento'));
        $clienteRel = $cxc->cliente;

        return [
            'cliente_nombre' => $clienteRel !== null ? $clienteRel->nombre : 'Cliente',
            'cliente_cedula' => $clienteRel !== null ? ($clienteRel->numero_identificacion ?? '') : '',
            'numero_factura' => $cxc->numero_documento ?? (string) $cxc->id,
            'fecha_emision' => $this->asCarbon($cxc->getAttribute('fecha_emision'))->format('Y-m-d'),
            'fecha_vencimiento' => $vencCarbon->format('Y-m-d'),
            'monto_original' => (float) $cxc->monto_original,
            'saldo_pendiente' => (float) $cxc->monto_pendiente,
            'dias_mora' => $vencCarbon->isPast() ? (int) $vencCarbon->diffInDays(now()) : 0,
        ];
    }

    /**
     * Obtiene contexto de producto con relaciones reales (categoria_id, cabys_id, precio_venta).
     *
     * @return array<string, mixed>|null
     */
    public function getProductContext(int $empresaId, int $productoId): ?array
    {
        $producto = Producto::query()
            ->with(['categoria', 'cabys'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->find($productoId);

        if ($producto === null) {
            return null;
        }

        $categoriaRel = $producto->categoria;
        $cabysRel = $producto->cabys;

        return [
            'id' => $producto->id,
            'nombre' => $producto->nombre ?? 'Producto',
            'descripcion' => $producto->descripcion ?? '',
            'categoria' => $categoriaRel !== null ? $categoriaRel->nombre : 'General',
            'categoria_id' => $producto->categoria_id,
            'cabys_id' => $producto->cabys_id,
            'codigo_cabys' => $cabysRel !== null ? $cabysRel->codigo : null,
            'precio_venta' => (float) ($producto->precio_venta ?? 0),
        ];
    }

    private function asCarbon(mixed $value): Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (is_string($value) && trim($value) !== '') {
            return Carbon::parse($value);
        }

        return now();
    }
}
