<?php

namespace App\Models;

use App\Support\CycleSales;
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
     * Lo que vendio cada vendedor dentro de un ciclo, con las tres cifras que
     * la nomina necesita.
     *
     * Comisiona el subtotal y no el total: el recargo del medio de pago es un
     * costo del cobro, no valor vendido.
     *
     * Devuelve el mapa completo agrupado por usuario en vez de un total por
     * vendedor porque la pantalla de nomina los necesita todos a la vez, y un
     * metodo por modelo la volveria N+1 desde el primer dia.
     *
     * Las unidades se cuentan solo donde la comision congelada es mayor que
     * cero, para que el desprendible pueda decir "12 unidades -> $84.000" sin
     * que los dos numeros se contradigan. El conteo va con CASE WHEN y no con
     * FILTER porque la aplicacion corre sobre PostgreSQL y las pruebas sobre
     * SQLite.
     *
     * @return Collection<int, CycleSales>
     */
    public static function summariesByUser(string $cycle, ?int $userId = null): Collection
    {
        [$from, $to] = PayCycle::bounds($cycle);

        $totals = static::query()
            ->selectRaw('user_id, SUM(subtotal) as aggregate')
            ->whereBetween('created_at', [$from, $to])
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id');

        $products = SaleProductItem::query()
            ->join('sales', 'sales.id', '=', 'sale_product_items.sale_id')
            ->selectRaw('sales.user_id as user_id')
            ->selectRaw('SUM(CASE WHEN sale_product_items.commission_per_unit > 0 THEN sale_product_items.quantity ELSE 0 END) as units')
            ->selectRaw('SUM(sale_product_items.quantity * sale_product_items.commission_per_unit) as commission')
            ->whereBetween('sales.created_at', [$from, $to])
            ->when($userId !== null, fn (Builder $query) => $query->where('sales.user_id', $userId))
            ->groupBy('sales.user_id')
            ->get()
            ->keyBy('user_id');

        // Se recorre $totals y no la union de las dos claves: toda linea de
        // producto cuelga de una venta, y esa venta ya trajo su subtotal en
        // el mismo rango de fechas. Las claves de $products son siempre un
        // subconjunto de las de $totals.
        return $totals->mapWithKeys(fn ($total, $id): array => [
            (int) $id => new CycleSales(
                (float) $total,
                (int) ($products->get($id)?->units ?? 0),
                round((float) ($products->get($id)?->commission ?? 0), 2),
            ),
        ]);
    }
}
