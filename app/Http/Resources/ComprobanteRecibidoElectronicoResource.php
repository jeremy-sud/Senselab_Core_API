<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ComprobanteRecibidoElectronico;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Comprobante Electrónico Recibido (reconciliado FASE 67.1 — B-01).
 *
 * Expone los campos canónicos del esquema de BD y preserva alias de compatibilidad
 * para clientes frontend existentes.
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\ComprobanteRecibidoElectronico
 */
class ComprobanteRecibidoElectronicoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rawFechaEmision = $this->getAttribute('fecha_emision');
        $fechaEmision = $rawFechaEmision instanceof CarbonInterface
            ? $rawFechaEmision->toDateString()
            : $rawFechaEmision;
        $fechaLimite = $this->getAttribute('fecha_limite_aceptacion');
        $fechaLimiteStr = $fechaLimite instanceof CarbonInterface
            ? $fechaLimite->toDateString()
            : $fechaLimite;
        $creadoEn = $this->getAttribute('creado_en');
        $actualizadoEn = $this->getAttribute('actualizado_en');
        $confirmado = (int) ($this->getAttribute('confirmado_usuario') ?? 0);

        return [
            'id' => $this->id,
            'empresa_id' => $this->empresa_id,
            'proveedor_id' => $this->proveedor_id,
            'proveedor' => $this->whenLoaded('proveedor', function () {
                if (!$this->proveedor) {
                    return null;
                }

                return [
                    'id' => $this->proveedor->id,
                    'nombre' => $this->proveedor->nombre,
                    'identificacion' => $this->proveedor->getAttribute('identificacion'),
                ];
            }),
            'clave_numerica' => $this->clave_numerica,
            'consecutivo' => $this->consecutivo,
            'consecutivo_receptor' => $this->getAttribute('consecutivo_receptor'),
            'tipo_documento' => $this->tipo_documento,
            'tipo_documento_dgt' => $this->tipo_documento,
            'tipo_documento_nombre' => $this->obtenerNombreTipoDocumento(),
            'numero_cedula_emisor' => $this->numero_cedula_emisor,
            'nombre_emisor' => $this->nombre_emisor,
            'fecha_emision' => $fechaEmision,
            'fecha_emision_comprobante' => $fechaEmision,
            'fecha_limite_aceptacion' => $fechaLimiteStr,
            'fecha_recepcion_sistema' => $creadoEn instanceof CarbonInterface ? $creadoEn->toISOString() : null,
            'moneda' => $this->moneda,
            'monto_impuesto' => ($montoImp = $this->getAttribute('monto_impuesto')) !== null ? number_format((float) $montoImp, 2) : null,
            'total_impuesto' => ($montoImp = $this->getAttribute('monto_impuesto')) !== null ? number_format((float) $montoImp, 2) : null,
            'monto_impuesto_acreditable' => $this->monto_impuesto_acreditable !== null ? number_format((float) $this->monto_impuesto_acreditable, 2) : null,
            'monto_total_gasto_aplicable' => $this->getAttribute('monto_total_gasto_aplicable') !== null ? number_format((float) $this->getAttribute('monto_total_gasto_aplicable'), 2) : null,
            'monto_total' => number_format((float) $this->monto_total, 2),
            'total_comprobante' => number_format((float) $this->monto_total, 2),
            'condicion_impuesto' => $this->condicion_impuesto,
            'codigo_actividad_receptor' => $this->getAttribute('codigo_actividad_receptor'),
            'tipo_mensaje_receptor' => $this->getAttribute('tipo_mensaje_receptor'),
            'estado_validacion' => $this->estado_validacion,
            'estado_hacienda' => $this->getAttribute('estado_hacienda') ?? $this->estado_validacion,
            'mensaje_hacienda' => $this->mensaje_hacienda,
            'detalle_mensaje' => $this->detalle_mensaje,
            'fecha_respuesta_hacienda' => $this->getAttribute('fecha_respuesta_hacienda'),
            'confirmado_usuario' => $confirmado,
            'confirmado_usuario_texto' => $this->obtenerTextoConfirmacion($confirmado),
            'fecha_confirmacion_usuario' => $this->getAttribute('fecha_confirmacion_usuario'),
            'usuario_confirmacion' => $this->whenLoaded('usuarioConfirmacion', function () {
                if (!$this->usuarioConfirmacion) {
                    return null;
                }

                return [
                    'id' => $this->usuarioConfirmacion->id,
                    'nombre' => $this->usuarioConfirmacion->nombre,
                ];
            }),
            'entrada_inventario_id' => $this->getAttribute('entrada_inventario_id'),
            'entrada_inventario' => $this->whenLoaded('entradaInventario', function () {
                if (!$this->entradaInventario) {
                    return null;
                }

                return [
                    'id' => $this->entradaInventario->id,
                    'fecha_entrada' => $this->entradaInventario->fecha_entrada,
                ];
            }),
            'activo' => (bool) $this->activo,
            'created_at' => $creadoEn instanceof CarbonInterface ? $creadoEn->toISOString() : null,
            'updated_at' => $actualizadoEn instanceof CarbonInterface ? $actualizadoEn->toISOString() : null,
        ];
    }

    private function obtenerNombreTipoDocumento(): string
    {
        $tipos = [
            '01' => 'Factura Electrónica',
            '02' => 'Nota de Débito',
            '03' => 'Nota de Crédito',
            '04' => 'Tiquete Electrónico',
            '08' => 'Factura de Compra',
            '09' => 'Factura de Exportación',
        ];

        $tipoDocumento = (string) $this->getAttribute('tipo_documento');

        return $tipos[$tipoDocumento] ?? 'Desconocido';
    }

    private function obtenerTextoConfirmacion(int $confirmado): string
    {
        return match ($confirmado) {
            ComprobanteRecibidoElectronico::ESTADO_PENDIENTE => 'Pendiente',
            ComprobanteRecibidoElectronico::ESTADO_ACEPTADO => 'Confirmado',
            ComprobanteRecibidoElectronico::ESTADO_RECHAZADO => 'Rechazado',
            ComprobanteRecibidoElectronico::ESTADO_ACEPTADO_PARCIAL => 'Aceptado Parcialmente',
            default => 'Desconocido',
        };
    }
}
