<?php

namespace App\Models;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'type', 'base_salary', 'commission_rate', 'tier_type', 'shows_widget'])]
class CompensationProfile extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => CompensationType::class,
            'tier_type' => CommissionType::class,
            'base_salary' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'shows_widget' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Los topes, siempre de menor a mayor.
     *
     * El orden va en la relacion y no en cada consumidor: el calculo
     * acumulativo y la pantalla dependen de el, y dejarselo a quien llame es
     * dejar que uno de los dos se olvide.
     */
    public function tiers(): HasMany
    {
        return $this->hasMany(CommissionTier::class)->orderBy('threshold_amount');
    }
}
