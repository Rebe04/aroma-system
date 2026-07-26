<?php

namespace App\Http\Requests;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

class OpenShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('open', Shift::class);
    }

    public function rules(): array
    {
        return ['opening_float' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2']];
    }
}
