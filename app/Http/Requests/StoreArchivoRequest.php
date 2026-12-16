<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreArchivoRequest extends FormRequest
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
            'archivo' => 'required|file|max:10240',
            'entidad_tipo' => 'required|string',
            'entidad_id' => 'required|integer',
            'categoria' => 'nullable|string|max:50',
        ];
    }
}
