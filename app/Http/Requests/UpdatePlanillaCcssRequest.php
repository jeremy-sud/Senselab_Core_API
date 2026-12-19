<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanillaCcssRequest extends FormRequest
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
            'periodo_nomina_id' => ['nullable', Rule::exists('periodos_nomina', 'id')->where('empresa_id', $empresaId)],
            'periodo' => ['sometimes', 'string', 'max:20'],
            'fecha_generacion' => ['sometimes', 'date'],
            'fecha_presentacion' => ['nullable', 'date'],
            'numero_planilla' => ['nullable', 'string', 'max:50'],
            'total_empleados' => ['sometimes', 'integer', 'min:0'],
            'total_salarios' => ['sometimes', 'numeric', 'min:0'],
            'total_cuota_obrera' => ['sometimes', 'numeric', 'min:0'],
            'total_cuota_patronal' => ['sometimes', 'numeric', 'min:0'],
            'total_a_pagar' => ['sometimes', 'numeric', 'min:0'],
            'archivo_xml' => ['nullable', 'string', 'max:255'],
            'archivo_pdf' => ['nullable', 'string', 'max:255'],
            'estado' => ['sometimes', 'string', 'in:borrador,enviada,aceptada,rechazada,pagada'],
            'fecha_pago' => ['nullable', 'date'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
