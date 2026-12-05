<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportarExtractoBancarioRequest extends FormRequest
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
            'csv_content' => ['required', 'string', 'min:5'],
        ];
    }
}
