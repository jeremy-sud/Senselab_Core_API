<?php

declare(strict_types=1);

namespace App\Http\Requests\AI;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateCustomContentRequest extends FormRequest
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
            'prompt' => ['required', 'string', 'max:1000'],
            'producto_id' => [
                'nullable',
                'integer',
                Rule::exists('productos', 'id')->where(fn ($q) => $q->where('empresa_id', $empresaId)),
            ],
            'type' => ['nullable', 'in:email,sms,social,notification,product'],
        ];
    }
}
