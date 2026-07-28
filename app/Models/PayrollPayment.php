<?php

namespace App\Models;

use App\Enums\CompensationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'cycle', 'compensation_type', 'sales_total', 'base_salary',
    'commission_total', 'calculated_amount', 'paid_amount', 'breakdown',
    'note', 'paid_at', 'paid_by_id', 'voided_at', 'voided_by_id', 'void_reason',
])]
class PayrollPayment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'compensation_type' => CompensationType::class,
            'sales_total' => 'decimal:2',
            'base_salary' => 'decimal:2',
            'commission_total' => 'decimal:2',
            'calculated_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'breakdown' => 'array',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Conserva el ".0" de los montos enteros del desglose.
     *
     * Sin este flag, json_encode escribe un float de valor entero como
     * entero (1400000.0 -> 1400000) y al releerlo vuelve como int. El
     * desglose quedaria con montos de tipo mixto segun tengan o no
     * centavos, y no seria identico a lo que calculo Earnings.
     */
    protected function getJsonCastFlags($key): int
    {
        return parent::getJsonCastFlags($key) | JSON_PRESERVE_ZERO_FRACTION;
    }

    /**
     * El numero que lee un humano en el papel.
     *
     * Derivado del id: es unico por construccion, no necesita secuencia
     * propia, no tiene condicion de carrera y no puede desincronizarse.
     */
    public function folio(): string
    {
        return 'DP-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Lo que se pago de mas o de menos respecto de lo calculado.
     *
     * No se guarda: las dos entradas ya estan congeladas, asi que
     * almacenarla solo crearia un segundo lugar donde puede estar mal.
     */
    public function difference(): float
    {
        return round((float) $this->paid_amount - (float) $this->calculated_amount, 2);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** @param Builder<PayrollPayment> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
