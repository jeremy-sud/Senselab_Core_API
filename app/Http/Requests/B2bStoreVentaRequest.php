<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de ventas creadas vía Gateway B2B (`X-API-Key`, FASE 69.1).
 * Aísla estrictamente todas las llaves foráneas al tenant resuelto por `AuthenticateApiKey`.
 */
class B2bStoreVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $empresaId = (int) $this->attributes->get('tenant_empresa_id', 0);

        return [
            'sucursal_id' => ['required', Rule::exists('sucursales', 'id')->where('empresa_id', $empresaId)],
            'cliente_id' => ['required', Rule::exists('clientes', 'id')->where('empresa_id', $empresaId)],
            'usuario_id' => ['sometimes', 'nullable', Rule::exists('usuarios', 'id')->where('empresa_id', $empresaId)],
            'almacen_id' => ['nullable', Rule::exists('almacenes', 'id')->where('empresa_id', $empresaId)],
            'forma_pago_id' => ['nullable', 'exists:formas_pago,id'],
            'fecha_venta' => ['required', 'date'],
            'tipo_comprobante' => ['required', 'in:factura,tiquete,nota_credito,nota_debito'],
            'tipo_pago' => ['nullable', 'string', 'max:50'],
            'estado' => ['nullable', 'string', 'max:50'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'moneda' => ['nullable', 'string', 'size:3'],
            'tipo_cambio' => ['nullable', 'numeric', 'min:0.00001'],
            'plazo_credito_dias' => ['nullable', 'integer', 'min:0', 'max:365'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.producto_id' => ['required', Rule::exists('productos', 'id')->where('empresa_id', $empresaId)],
            'detalles.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'detalles.*.precio_unitario' => ['required', 'numeric', 'min:0'],
            'detalles.*.descuento' => ['nullable', 'numeric', 'min:0'],
            'detalles.*.porcentaje_impuesto' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'detalles.*.descripcion' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
