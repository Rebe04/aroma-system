<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'branch_id', 'opened_at', 'closed_at', 'opening_float', 'counted_amount', 'sales_total', 'sales_count', 'cash_total', 'difference', 'note'])]
class Shift extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_float' => 'decimal:2',
            'counted_amount' => 'decimal:2',
            'sales_total' => 'decimal:2',
            'sales_count' => 'integer',
            'cash_total' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    /**
     * Each shift gets a stable public UUID the moment it is created. It is
     * generated here (not fillable) so it can never be spoofed from a form.
     */
    protected static function booted(): void
    {
        static::creating(function (Shift $shift): void {
            $shift->uuid ??= (string) Str::uuid();
        });
    }

    /** @param Builder<Shift> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
