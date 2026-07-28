<?php

namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Setting::class);
    }

    public function rules(): array
    {
        return [
            'pheromone_price_per_drop' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'alcohol_supply_id' => ['nullable', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Alcohol->value)->whereNull('deleted_at')],
            'pheromone_supply_id' => ['nullable', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Pheromone->value)->whereNull('deleted_at')],
            'business_name' => ['nullable', 'string', 'max:100'],
            'business_nit' => ['nullable', 'string', 'max:30'],
            // Sin webp: ni dompdf ni PhpSpreadsheet lo leen, y aceptarlo
            // dejaria un hueco en el desprendible sin explicacion visible.
            // El limite es de 1 MB y no de 2 como en insumos porque este
            // archivo se incrusta en cada PDF que se genere.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:1024'],
            'remove_logo' => ['boolean'],
            'show_earnings_widget' => ['boolean'],
        ];
    }
}
