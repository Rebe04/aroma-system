<?php

namespace App\Http\Requests;

use App\Enums\SurchargeType;
use App\Models\PaymentMethod;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', PaymentMethod::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('payment_methods', 'name')],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
            'counts_as_cash' => ['boolean'],
            'collects_reference' => ['boolean'],
            'reference_required' => ['boolean'],
            'surcharge_type' => ['nullable', Rule::enum(SurchargeType::class)],
            'surcharge_value' => [
                Rule::requiredIf(fn (): bool => $this->input('surcharge_type') !== null),
                'nullable', 'numeric', 'decimal:0,2',
                // Un porcentaje mayor a 100 casi siempre es un fijo mal
                // clasificado; un fijo de 2.000 es perfectamente normal.
                $this->input('surcharge_type') === SurchargeType::Percent->value
                    ? 'between:0,100'
                    : 'gte:0',
                'max:9999999999.99',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Ya existe un medio de pago con ese nombre.',
            'surcharge_value.required' => 'Ingresa el valor del recargo.',
            'surcharge_value.between' => 'El porcentaje debe estar entre 0 y 100.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Exigir un recibo que el medio nunca pide dejaria una venta
            // imposible de cerrar: el POS no mostraria el campo y el servidor
            // lo rechazaria. Los dos formularios comparten esta regla.
            if ($this->boolean('reference_required') && ! $this->boolean('collects_reference')) {
                $validator->errors()->add(
                    'reference_required',
                    'Para exigir el número de recibo, primero marca que este medio lo pide.',
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'counts_as_cash' => $this->boolean('counts_as_cash'),
            'collects_reference' => $this->boolean('collects_reference'),
            'reference_required' => $this->boolean('reference_required'),
            'surcharge_type' => $this->input('surcharge_type') ?: null,
            'surcharge_value' => $this->input('surcharge_type') ? $this->input('surcharge_value') : null,
        ]);
    }
}
