<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class PayrollReportExport implements WithMultipleSheets
{
    /**
     * @param  Collection<int, \App\Models\PayrollPayment>  $payments
     * @param  array{range: string, generatedBy: string, generatedAt: string}  $meta
     */
    public function __construct(
        private readonly Collection $payments,
        private readonly array $meta,
    ) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        return [
            new PayrollSummarySheet($this->payments, $this->meta),
            new PayrollDetailSheet($this->payments, $this->meta),
        ];
    }
}
