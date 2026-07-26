<?php

namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Supply::class);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(SupplyType::class)],
            'unit' => ['required', Rule::enum(SupplyUnit::class)],
            'name' => ['required', 'string', 'max:255'],
            'price' => ['nullable', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'capacity_ml' => [
                Rule::requiredIf(fn () => $this->input('type') === SupplyType::Container->value),
                'nullable', 'integer', 'gt:0', 'max:100000',
            ],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }
}
