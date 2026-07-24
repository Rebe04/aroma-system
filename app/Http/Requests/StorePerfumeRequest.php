<?php

namespace App\Http\Requests;

use App\Models\Perfume;
use Illuminate\Foundation\Http\FormRequest;

class StorePerfumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Perfume::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }
}
