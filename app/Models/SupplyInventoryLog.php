<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['supply_inventory_item_id', 'user_id', 'quantity_before', 'quantity_after', 'note'])]
class SupplyInventoryLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity_before' => 'decimal:3', 'quantity_after' => 'decimal:3'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SupplyInventoryItem::class, 'supply_inventory_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
