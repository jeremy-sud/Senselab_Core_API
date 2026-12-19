<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMensajeHaciendaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $authUser = $this->user();
        $empresaId = $authUser !== null ? (int) $authUser->empresa_id : 0;

        return [
            'comprobante_id' => ['required', Rule::exists('comprobantes_recibidos_electronicos', 'id')->where('empresa_id', $empresaId)],
            'clave_numerica' => ['required', 'string', 'max:50'],
            'tipo_mensaje' => ['required', 'string', 'in:aceptacion,rechazo,aceptacion_parcial,rechazo_parcial,rechazo_total,confirmacion,consulta'],
            'codigo_respuesta' => ['nullable', 'string', 'max:10'],
            'detalle_mensaje' => ['nullable', 'string', 'max:2000'],
            'xml_respuesta' => ['nullable', 'string', 'max:65535'],
            'fecha_emision' => ['required', 'date'],
            'fecha_procesamiento' => ['nullable', 'date'],
            'estado' => ['required', 'string', 'in:pendiente,procesado,error'],
            'intentos_envio' => ['nullable', 'integer', 'min:0'],
            'ultimo_error' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'clave_numerica.required' => 'La clave numérica es obligatoria',
            'tipo_mensaje.required' => 'El tipo de mensaje es obligatorio',
            'tipo_mensaje.in' => 'El tipo de mensaje debe ser: aceptación, rechazo, aceptación parcial o consulta',
            'fecha_emision.required' => 'La fecha de emisión es obligatoria',
        ];
    }
}
