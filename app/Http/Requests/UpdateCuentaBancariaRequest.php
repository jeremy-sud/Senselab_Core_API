<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateCuentaBancariaRequest extends FormRequest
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
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $routeParam = $this->route('cuenta_bancaria') ?? $this->route('cuentaBancaria');
        $id = $routeParam instanceof \App\Models\CuentaBancaria ? $routeParam->id : $routeParam;
        $authUser = $this->user();
        $empresaId = $authUser !== null ? (int) $authUser->empresa_id : 0;

        return [
            'banco' => ['sometimes', 'string', 'max:100'],
            'numero_cuenta' => ['sometimes', 'string', 'max:50'],
            'iban' => [
                'nullable',
                'string',
                'size:22',
                'regex:/^CR\d{20}$/',
                static function (string $attribute, mixed $value, \Closure $fail) use ($id): void {
                    if (!is_string($value) || trim($value) === '') {
                        return;
                    }
                    $resolvedId = is_numeric($id) ? (int) $id : ($id instanceof \Illuminate\Database\Eloquent\Model ? (int) $id->getKey() : null);
                    $hash = \App\Models\CuentaBancaria::blindHash($value);
                    if ($hash !== null) {
                        $exists = \App\Models\CuentaBancaria::withoutGlobalScopes()
                            ->where('iban_hash', $hash)
                            ->when($resolvedId !== null, static fn ($q) => $q->where('id', '!=', $resolvedId))
                            ->exists();
                        if ($exists) {
                            $fail('Este IBAN ya está registrado');
                        }
                    }
                },
            ],
            'tipo_cuenta' => ['sometimes', 'in:corriente,ahorros,cliente,colones,dolares'],
            'moneda' => ['sometimes', 'in:CRC,USD,EUR'],
            'saldo_actual' => ['nullable', 'numeric'],
            'cuenta_contable_id' => ['nullable', Rule::exists('cuentas_contables', 'id')->where('empresa_id', $empresaId)],
            'sucursal_banco' => ['nullable', 'string', 'max:100'],
            'contacto_ejecutivo' => ['nullable', 'string', 'max:100'],
            'telefono_ejecutivo' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\-\+\(\)\s]+$/'],
            'activa' => ['boolean'],
            'es_principal' => ['boolean'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'empresa_id.exists' => 'La empresa seleccionada no existe',
            'banco.max' => 'El nombre del banco no puede exceder 100 caracteres',
            'numero_cuenta.max' => 'El número de cuenta no puede exceder 50 caracteres',
            'iban.size' => 'El IBAN debe tener exactamente 22 caracteres',
            'iban.regex' => 'El IBAN debe comenzar con CR seguido de 20 dígitos (ej: CR12010200009999999999)',
            'iban.unique' => 'Este IBAN ya está registrado en otra cuenta',
            'tipo_cuenta.in' => 'El tipo de cuenta no es válido',
            'moneda.in' => 'La moneda debe ser CRC, USD o EUR',
            'cuenta_contable_id.exists' => 'La cuenta contable seleccionada no existe',
            'telefono_ejecutivo.regex' => 'El teléfono no tiene un formato válido',
            'telefono_ejecutivo.max' => 'El teléfono no puede exceder 20 caracteres',
            'notas.max' => 'Las notas no pueden exceder 1000 caracteres',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'empresa_id' => 'empresa',
            'numero_cuenta' => 'número de cuenta',
            'tipo_cuenta' => 'tipo de cuenta',
            'cuenta_contable_id' => 'cuenta contable',
            'sucursal_banco' => 'sucursal del banco',
            'contacto_ejecutivo' => 'ejecutivo de cuenta',
            'telefono_ejecutivo' => 'teléfono del ejecutivo',
            'es_principal' => 'cuenta principal',
        ];
    }

    /**
     * Configure the validator instance.
     */
    /**
     * Configure the validator instance.
     *
     * @param \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            // Validar que solo haya una cuenta principal por empresa y moneda
            if ($this->has('es_principal') && $this->es_principal === true) {
                /** @var \App\Models\Usuario|null $user */
                $user = Auth::user();
                $empresaId = $user !== null ? (int) $user->empresa_id : 0;
                $moneda = $this->moneda ?? null;
                $cuentaId = $this->route('cuenta_bancaria');

                $query = \App\Models\CuentaBancaria::where('empresa_id', $empresaId)
                    ->where('es_principal', true)
                    ->where('id', '!=', $cuentaId);

                if ($moneda) {
                    $query->where('moneda', $moneda);
                }

                if ($query->exists()) {
                    $validator->errors()->add(
                        'es_principal',
                        'Ya existe una cuenta principal para esta empresa' . ($moneda ? " en moneda $moneda" : '')
                    );
                }
            }

            // Validar que stock_maximo >= stock_minimo no aplica aquí, era del otro archivo
        });
    }
}
