<?php

namespace App\Models;

use App\Enums\SurchargeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// sale_id queda fuera: los pagos se crean siempre via $sale->payments(),
// igual que sale_items, para que no se pueda colgar un pago de otra venta
// desde un formulario.
#[Fillable(['payment_method_id', 'amount', 'surcharge_type', 'surcharge_value', 'surcharge_amount', 'reference'])]
class SalePayment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'surcharge_type' => SurchargeType::class,
            'surcharge_value' => 'decimal:2',
            'surcharge_amount' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
