<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestockInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('restock', InventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'ounces' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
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
        return ['ounces.gt' => 'Ingresa una cantidad de onzas mayor a cero.'];
    }
}
