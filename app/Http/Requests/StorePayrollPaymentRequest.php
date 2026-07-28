<?php

namespace App\Http\Requests;

use App\Models\PayrollPayment;
use Illuminate\Foundation\Http\FormRequest;

class StorePayrollPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', PayrollPayment::class);
    }

    public function rules(): array
    {
        return [
            'cycle' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // El techo es un guardia contra el cero de mas al escribir, no
            // un limite de negocio.
            'paid_amount' => ['required', 'numeric', 'gte:0', 'max:99999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'cycle.regex' => 'El ciclo no tiene un formato válido.',
            'paid_amount.max' => 'Revisa el monto: parece tener un cero de más.',
        ];
    }
}
