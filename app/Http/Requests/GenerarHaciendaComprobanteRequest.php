<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerarHaciendaComprobanteRequest extends FormRequest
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
        $authUser = $this->user();
        $empresaId = $authUser !== null ? (int) $authUser->empresa_id : 0;

        return [
            'comprobante_id' => ['required', 'integer', Rule::exists('comprobantes_electronicos_fe', 'id')->where('empresa_id', $empresaId)],
            'tipo' => 'sometimes|string|in:01,02,03,04,08,09,10',
        ];
    }
}
