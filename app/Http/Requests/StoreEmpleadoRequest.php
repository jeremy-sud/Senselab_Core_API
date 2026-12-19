<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmpleadoRequest extends FormRequest
{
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
        return [
            'usuario_id' => ['nullable', 'integer', 'exists:usuarios,id', 'unique:empleados,usuario_id'],
            'nombre' => ['required', 'string', 'max:255'],
            'primer_apellido' => ['required', 'string', 'max:255'],
            'segundo_apellido' => ['nullable', 'string', 'max:255'],
            'tipo_documento' => ['required', 'string', 'max:50', 'in:cedula,pasaporte,residencia,DNI,PASAPORTE,Cedula_Extranjera,Cedula_Nacional'],
            'numero_documento' => [
                'required',
                'string',
                'max:100',
                Rule::unique('empleados', 'numero_documento')->where(function ($query) {
                    $empresaId = $this->user()?->empresa_id;
                    return $query->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
                                 ->where('eliminado', 0);
                }),
            ],
            'fecha_nacimiento' => ['required', 'date', 'before:today'],
            'fecha_ingreso' => ['required', 'date'],
            'departamento_id' => ['required', 'integer', 'exists:departamentos,id'],
            'cargo_id' => ['required', 'integer', 'exists:cargos,id'],
            'salario' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255', 'unique:empleados,email'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del empleado es obligatorio',
            'primer_apellido.required' => 'El primer apellido es obligatorio',
            'tipo_documento.required' => 'El tipo de documento es obligatorio',
            'tipo_documento.in' => 'El tipo de documento debe ser: DNI, PASAPORTE, Cedula_Extranjera o Cedula_Nacional',
            'numero_documento.required' => 'El número de documento es obligatorio',
            'numero_documento.unique' => 'Ya existe un empleado con este número de documento en la empresa',
            'fecha_nacimiento.before' => 'La fecha de nacimiento debe ser anterior a hoy',
            'fecha_ingreso.date' => 'La fecha de ingreso debe ser una fecha válida',
            'salario.required' => 'El salario es obligatorio',
            'salario.min' => 'El salario debe ser mayor o igual a 0',
            'cargo_id.exists' => 'El cargo seleccionado no existe',
            'usuario_id.exists' => 'El usuario seleccionado no existe',
            'email.email' => 'El formato del email no es válido'
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'primer_apellido' => 'primer apellido',
            'segundo_apellido' => 'segundo apellido',
            'tipo_documento' => 'tipo de documento',
            'numero_documento' => 'número de documento',
            'fecha_nacimiento' => 'fecha de nacimiento',
            'fecha_ingreso' => 'fecha de ingreso',
            'cargo_id' => 'cargo',
            'salario' => 'salario',
            'usuario_id' => 'usuario',
            'direccion' => 'dirección',
            'telefono' => 'teléfono',
            'email' => 'correo electrónico',
            'activo' => 'activo'
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @param \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            if ($this->filled('fecha_ingreso') && $this->filled('fecha_nacimiento')) {
                $fechaNac = \Carbon\Carbon::parse($this->fecha_nacimiento);
                $fechaIngreso = \Carbon\Carbon::parse($this->fecha_ingreso);

                if ($fechaNac->diffInYears($fechaIngreso) < 15) {
                    $validator->errors()->add(
                        'fecha_ingreso',
                        'El empleado debe tener al menos 15 años al momento del ingreso'
                    );
                }
            }
        });
    }
}
