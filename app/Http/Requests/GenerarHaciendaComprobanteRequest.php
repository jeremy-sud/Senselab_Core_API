<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
        return [
            'comprobante_id' => 'required|integer|exists:comprobantes_electronicos_fe,id',
            'tipo' => 'sometimes|string|in:01,03,04,05,07',
        ];
    }
}
