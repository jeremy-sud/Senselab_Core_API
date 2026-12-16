<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateZonaGeograficaRequest extends FormRequest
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
            'codigo' => ['sometimes', 'string', 'max:10'],
            'nombre' => ['sometimes', 'string', 'max:100'],
            'tipo' => ['sometimes', 'in:provincia,canton,distrito,zona_ventas,ruta'],
            'zona_padre_id' => ['nullable', Rule::exists('zonas_geograficas', 'id')->where(static fn ($query) => $query->whereNull('empresa_id')->orWhere('empresa_id', $empresaId))],
            'provincias_incluidas' => ['nullable', 'array'],
            'vendedor_asignado_id' => ['nullable', Rule::exists('empleados', 'id')->where('empresa_id', $empresaId)],
            'activa' => ['boolean'],
        ];
    }
}
