<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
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

    /**
     * Lo que este turno recaudo, agrupado por medio y en el orden en que el
     * POS los lista.
     *
     * Se calcula en vivo: los montos de cada pago son inmutables, asi que no
     * hay nada que congelar. Lo unico que podia cambiar de significado con el
     * tiempo era la clasificacion efectivo/no-efectivo, y eso ya queda
     * congelado en cash_total al cerrar.
     *
     * @return array<int, array{name: string, counts_as_cash: bool, amount: float, surcharge: float, total: float}>
     */
    public function paymentBreakdown(): array
    {
        return SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->where('sales.shift_id', $this->id)
            ->groupBy('payment_methods.id', 'payment_methods.name', 'payment_methods.counts_as_cash', 'payment_methods.sort_order')
            ->orderBy('payment_methods.sort_order')
            ->orderBy('payment_methods.name')
            ->get([
                'payment_methods.name',
                'payment_methods.counts_as_cash',
                DB::raw('SUM(sale_payments.amount) as amount'),
                DB::raw('SUM(sale_payments.surcharge_amount) as surcharge'),
            ])
            ->map(fn ($row): array => [
                'name' => $row->name,
                'counts_as_cash' => (bool) $row->counts_as_cash,
                'amount' => (float) $row->amount,
                'surcharge' => (float) $row->surcharge,
                'total' => round((float) $row->amount + (float) $row->surcharge, 2),
            ])
            ->all();
    }
}
