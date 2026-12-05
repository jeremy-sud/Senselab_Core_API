<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EjecutarConciliacionBancariaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cuenta_bancaria_id' => ['required', 'integer', 'exists:cuentas_bancarias,id'],
            'banco' => ['required', 'in:BNCR,BCR,BAC,SINPE,OTRO'],
            'saldo_banco' => ['required', 'numeric'],
            'periodo_inicio' => ['required', 'date'],
            'periodo_fin' => ['required', 'date', 'after_or_equal:periodo_inicio'],
            'csv_content' => ['required_without:movimientos', 'nullable', 'string'],
            'movimientos' => ['required_without:csv_content', 'nullable', 'array'],
            'movimientos.*.fecha' => ['required_with:movimientos', 'string'],
            'movimientos.*.referencia' => ['nullable', 'string', 'max:100'],
            'movimientos.*.descripcion' => ['nullable', 'string', 'max:255'],
            'movimientos.*.tipo_movimiento' => ['nullable', 'string', 'max:40'],
            'movimientos.*.monto' => ['required_with:movimientos', 'numeric'],
            'tolerancia_monto' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
