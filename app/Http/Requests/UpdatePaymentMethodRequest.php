<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdatePaymentMethodRequest extends StorePaymentMethodRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('paymentMethod'));
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('payment_methods', 'name')->ignore($this->route('paymentMethod')),
            ],
        ];
    }
}
