<?php

namespace App\Exports;

use App\Models\PayrollPayment;
use App\Support\PayCycle;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class PayrollDetailSheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    private const HEADER_ROW = 1;

    /**
     * @param  Collection<int, PayrollPayment>  $payments
     * @param  array{range: string, generatedBy: string, generatedAt: string}  $meta
     */
    public function __construct(
        private readonly Collection $payments,
        private readonly array $meta,
    ) {}

    public function title(): string
    {
        return 'Detalle';
    }

    public function array(): array
    {
        $rows = [[
            'Folio', 'Vendedor', 'Ciclo', 'Esquema', 'Ventas', 'Base', 'Comisión',
            'Calculado', 'Pagado', 'Diferencia', 'Justificación', 'Estado', 'Registró', 'Fecha',
        ]];

        foreach ($this->payments as $payment) {
            $rows[] = [
                $payment->folio(),
                $payment->user->name,
                PayCycle::label($payment->cycle),
                $payment->compensation_type->label(),
                (float) $payment->sales_total,
                (float) $payment->base_salary,
                (float) $payment->commission_total,
                (float) $payment->calculated_amount,
                (float) $payment->paid_amount,
                $payment->difference(),
                $payment->note,
                $payment->isVoided() ? 'Anulado: '.$payment->void_reason : 'Vigente',
                $payment->paidBy?->name,
                $payment->paid_at->timezone(config('aroma.timezone'))->format('d/m/Y'),
            ];
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12, 'B' => 22, 'C' => 16, 'D' => 14, 'E' => 16, 'F' => 14, 'G' => 14,
            'H' => 16, 'I' => 16, 'J' => 14, 'K' => 30, 'L' => 24, 'M' => 20, 'N' => 12,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                SheetStyle::apply($sheet, self::HEADER_ROW, $sheet->getHighestRow(), 'N', 'E');
                $sheet->setAutoFilter('A1:N1');
            },
        ];
    }
}
