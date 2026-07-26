<?php

namespace App\Http\Requests;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', Shift::class);
    }

    public function rules(): array
    {
        return [
            'counted_amount' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
