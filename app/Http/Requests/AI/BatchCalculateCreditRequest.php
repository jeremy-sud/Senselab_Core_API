<?php

declare(strict_types=1);

namespace App\Http\Requests\AI;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatchCalculateCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $empresaId = $this->user()?->empresa_id;

        return [
            'cliente_ids' => ['required', 'array', 'min:1', 'max:100'],
            'cliente_ids.*' => [
                'integer',
                Rule::exists('clientes', 'id')->where(fn ($q) => $q->where('empresa_id', $empresaId)),
            ],
        ];
    }
}
