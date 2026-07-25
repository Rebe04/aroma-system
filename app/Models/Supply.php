<?php

namespace App\Models;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['type', 'unit', 'name', 'price', 'capacity_ml', 'image_path', 'is_active'])]
class Supply extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => SupplyType::class,
            'unit' => SupplyUnit::class,
            'price' => 'decimal:2',
            'capacity_ml' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param Builder<Supply> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Supply> $query */
    public function scopeOfType(Builder $query, SupplyType $type): void
    {
        $query->where('type', $type->value);
    }

    public function supplyInventoryItems(): HasMany
    {
        return $this->hasMany(SupplyInventoryItem::class);
    }
}
