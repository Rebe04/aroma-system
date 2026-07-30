<?php

namespace App\Models;

use App\Support\PayCycle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Fillable(['shift_id', 'user_id', 'branch_id', 'subtotal', 'surcharge_total', 'total'])]
class Sale extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'surcharge_total' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * Each sale gets a stable public UUID the moment it is created. It is
     * generated here (not fillable) so it can never be spoofed from a form.
     */
    protected static function booted(): void
    {
        static::creating(function (Sale $sale): void {
            $sale->uuid ??= (string) Str::uuid();
        });
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function productItems(): HasMany
    {
        return $this->hasMany(SaleProductItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /**
     * Lo que vendio cada vendedor dentro de un ciclo, en subtotales.
     *
     * Comisiona el subtotal y no el total: el recargo del medio de pago es
     * un costo del cobro, no valor vendido.
     *
     * Devuelve el mapa completo agrupado por usuario en vez de un total por
     * vendedor porque la pantalla de nomina los necesita todos a la vez, y
     * un metodo por modelo la volveria N+1 desde el primer dia.
     *
     * @return Collection<int, float>
     */
    public static function subtotalsByUser(string $cycle, ?int $userId = null): Collection
    {
        [$from, $to] = PayCycle::bounds($cycle);

        return static::query()
            ->selectRaw('user_id, SUM(subtotal) as aggregate')
            ->whereBetween('created_at', [$from, $to])
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id')
            ->map(fn ($total): float => (float) $total);
    }
}
