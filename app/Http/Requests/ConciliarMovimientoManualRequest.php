<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConciliarMovimientoManualRequest extends FormRequest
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
            'asiento_contable_id' => ['nullable', 'integer', 'exists:asientos_contables,id'],
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }
}
