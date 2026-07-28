<?php

namespace App\Http\Requests;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CompensationProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompensationProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', CompensationProfile::class);
    }

    /**
     * Normaliza antes de validar: los campos del esquema que no se eligio se
     * anulan aqui en vez de ignorarse al guardar. Dejarlos pasar guardaria
     * una tasa de comision en un salario fijo, y despues nadie sabria si
     * aplica.
     */
    protected function prepareForValidation(): void
    {
        $isCommission = $this->input('type') === CompensationType::Commission->value;
        $isFixed = $this->input('type') === CompensationType::Fixed->value;
        $tierType = $isFixed ? $this->input('tier_type') : null;

        $this->merge([
            'commission_rate' => $isCommission ? $this->input('commission_rate') : null,
            'base_salary' => $isFixed ? $this->input('base_salary', 0) : 0,
            'tier_type' => $tierType,
            'tiers' => $tierType === null ? [] : array_values((array) $this->input('tiers', [])),
        ]);
    }

    public function rules(): array
    {
        $tierType = $this->input('tier_type');
        $isPercent = $tierType === CommissionType::Percent->value;

        return [
            'type' => ['required', Rule::enum(CompensationType::class)],
            'base_salary' => ['required', 'numeric', 'gte:0', 'max:99999999.99', 'decimal:0,2'],
            'commission_rate' => [
                Rule::requiredIf($this->input('type') === CompensationType::Commission->value),
                'nullable', 'numeric', 'gt:0', 'max:100', 'decimal:0,2',
            ],
            'tier_type' => ['nullable', Rule::enum(CommissionType::class)],
            'shows_widget' => ['boolean'],
            'tiers' => [
                'array',
                // Porcentual: un solo tope, y se comisiona el excedente.
                // Fijo: de uno a diez, acumulables. Sin tipo: ninguno.
                match ($tierType) {
                    CommissionType::Percent->value => 'size:1',
                    CommissionType::Fixed->value => 'between:1,10',
                    default => 'size:0',
                },
            ],
            'tiers.*.threshold_amount' => ['required', 'numeric', 'gte:1', 'max:999999999999.99', 'decimal:0,2', 'distinct'],
            'tiers.*.reward_value' => $isPercent
                ? ['required', 'numeric', 'gt:0', 'max:100', 'decimal:0,2']
                : ['required', 'numeric', 'gte:1', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'tiers.size' => $this->input('tier_type') === CommissionType::Percent->value
                ? 'Un tope porcentual lleva exactamente un tope.'
                : 'Este esquema no lleva topes.',
            'tiers.between' => 'Pon entre 1 y 10 topes.',
            'tiers.*.threshold_amount.distinct' => 'No puedes repetir el mismo tope dos veces.',
            'tiers.*.threshold_amount.required' => 'Escribe el monto del tope.',
            'tiers.*.reward_value.required' => 'Escribe la comisión de este tope.',
        ];
    }
}
