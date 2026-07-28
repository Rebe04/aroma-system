<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['compensation_profile_id', 'threshold_amount', 'reward_value'])]
class CommissionTier extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'threshold_amount' => 'decimal:2',
            'reward_value' => 'decimal:2',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CompensationProfile::class, 'compensation_profile_id');
    }
}
