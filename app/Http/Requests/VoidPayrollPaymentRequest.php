<?php

namespace App\Http\Requests;

use App\Models\PayrollPayment;
use Illuminate\Foundation\Http\FormRequest;

class VoidPayrollPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('void', $this->route('payrollPayment'));
    }

    public function rules(): array
    {
        return [
            'void_reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'void_reason.required' => 'Escribe por qué anulas este pago.',
        ];
    }
}
