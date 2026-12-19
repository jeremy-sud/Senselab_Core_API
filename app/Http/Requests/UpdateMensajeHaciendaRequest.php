<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMensajeHaciendaRequest extends FormRequest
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
            'comprobante_id' => ['nullable', Rule::exists('comprobantes_recibidos_electronicos', 'id')->where('empresa_id', $empresaId)],
            'clave_numerica' => ['sometimes', 'string', 'max:50'],
            'tipo_mensaje' => ['sometimes', 'string', 'in:aceptacion,rechazo,aceptacion_parcial,rechazo_parcial,rechazo_total,confirmacion,consulta'],
            'codigo_respuesta' => ['nullable', 'string', 'max:10'],
            'detalle_mensaje' => ['nullable', 'string', 'max:2000'],
            'xml_respuesta' => ['nullable', 'string', 'max:65535'],
            'fecha_emision' => ['sometimes', 'date'],
            'fecha_procesamiento' => ['nullable', 'date'],
            'estado' => ['sometimes', 'in:pendiente,procesado,error'],
            'intentos_envio' => ['sometimes', 'integer', 'min:0'],
            'ultimo_error' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
