<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', InventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gte:0', 'max:99999.99', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Adjust is manager-only per InventoryItemPolicy, so a Vendedor never
     * reaches this request in practice — but force their branch anyway as
     * defense in depth, mirroring AdjustSupplyInventoryRequest.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return ['quantity.gte' => 'La cantidad no puede ser negativa.'];
    }
}
