<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\SupplyInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestockSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('restock', SupplyInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'supply_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
        ];
    }

    /**
     * A Vendedor may only ever restock their own branch. Overwrite whatever
     * branch the client submitted with their assigned one before validation,
     * so a crafted request cannot touch another branch. Admin/Super keep the
     * submitted branch.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return ['quantity.gt' => 'Ingresá una cantidad mayor a cero.'];
    }
}
