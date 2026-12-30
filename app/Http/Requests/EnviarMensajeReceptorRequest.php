<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación para emisión y envío de MensajeReceptor DGT v4.4 (05/06/07 — FASE 67.1).
 */
class EnviarMensajeReceptorRequest extends FormRequest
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
        return [
            'codigo_mensaje' => ['required', 'integer', 'in:1,2,3'],
            'detalle_mensaje' => ['nullable', 'string', 'max:160'],
            'condicion_impuesto' => ['nullable', 'string', 'in:01,02,03,04,05'],
            'codigo_actividad' => ['nullable', 'string', 'max:6'],
            'monto_impuesto_acreditar' => ['nullable', 'numeric', 'min:0'],
            'monto_gasto_aplicable' => ['nullable', 'numeric', 'min:0'],
            'consecutivo_receptor' => ['nullable', 'string', 'regex:/^\d{20}$/'],
            'certificado_id' => ['nullable', 'integer', 'exists:fe_certificados_digitales,id'],
            'enviar_a_hacienda' => ['nullable', 'boolean'],
        ];
    }
}
