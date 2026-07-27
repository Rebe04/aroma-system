<?php

namespace App\Models;

use App\Enums\SurchargeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'is_active', 'counts_as_cash', 'collects_reference', 'reference_required', 'surcharge_type', 'surcharge_value', 'sort_order'])]
class PaymentMethod extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'counts_as_cash' => 'boolean',
            'collects_reference' => 'boolean',
            'reference_required' => 'boolean',
            'surcharge_type' => SurchargeType::class,
            'surcharge_value' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /** @param  Builder<PaymentMethod>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * El orden en que el POS los lista y con el que decide cual precargar.
     * El desempate por nombre existe para que dos medios con el mismo
     * sort_order no dejen la precarga a merced del orden que devuelva la base.
     *
     * @param  Builder<PaymentMethod>  $query
     */
    public function scopeInPosOrder(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /** Recargo en pesos que este medio agrega al monto pagado con el. */
    public function surchargeOn(float $amount): float
    {
        return $this->surcharge_type?->on($amount, (float) $this->surcharge_value) ?? 0.0;
    }
}
