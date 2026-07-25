<?php

namespace App\Models;

use App\Enums\OunceSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['container_id', 'perfume_id', 'ounces', 'pheromone_drops', 'price_per_oz', 'container_price', 'pheromone_price_per_drop', 'line_total', 'ounce_source'])]
class SaleItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'ounces' => 'decimal:2',
            'pheromone_drops' => 'integer',
            'price_per_oz' => 'decimal:2',
            'container_price' => 'decimal:2',
            'pheromone_price_per_drop' => 'decimal:2',
            'line_total' => 'decimal:2',
            'ounce_source' => OunceSource::class,
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Supply::class, 'container_id');
    }

    public function perfume(): BelongsTo
    {
        return $this->belongsTo(Perfume::class);
    }
}
