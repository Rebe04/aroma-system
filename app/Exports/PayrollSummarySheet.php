<?php

namespace App\Exports;

use App\Models\PayrollPayment;
use App\Support\Branding;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class PayrollSummarySheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    /** Fila en la que arranca el encabezado de la tabla; arriba va la portada. */
    private const HEADER_ROW = 6;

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
        return 'Resumen';
    }

    public function array(): array
    {
        $branding = Branding::current();

        $rows = [
            [$branding['name'], null, null, null, null, null, null],
            [$branding['nit'] ? 'NIT '.$branding['nit'] : null, null, null, null, null, null, null],
            ['Informe de nómina · '.$this->meta['range'], null, null, null, null, null, null],
            ['Generado por '.$this->meta['generatedBy'].' el '.$this->meta['generatedAt'], null, null, null, null, null, null],
            [null, null, null, null, null, null, null],
            ['Vendedor', 'Ciclos pagados', 'Ventas', 'Salario base', 'Comisiones', 'Pagado', 'Diferencia'],
        ];

        $totals = [0, 0.0, 0.0, 0.0, 0.0, 0.0];

        foreach ($this->payments->groupBy(fn (PayrollPayment $p): string => $p->user->name) as $name => $group) {
            $row = [
                $name,
                $group->count(),
                (float) $group->sum('sales_total'),
                (float) $group->sum('base_salary'),
                (float) $group->sum('commission_total'),
                (float) $group->sum('paid_amount'),
                round($group->sum(fn (PayrollPayment $p): float => $p->difference()), 2),
            ];

            $rows[] = $row;

            foreach ([1, 2, 3, 4, 5, 6] as $i) {
                $totals[$i - 1] += $row[$i];
            }
        }

        $rows[] = ['Total', ...$totals];

        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 30, 'B' => 15, 'C' => 18, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 15];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $last = $sheet->getHighestRow();

                SheetStyle::apply($sheet, self::HEADER_ROW, $last, 'G', 'C');

                // Portada.
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
                $sheet->getStyle('A3')->getFont()->setBold(true);
                $sheet->getStyle('A2:A4')->getFont()->getColor()->setRGB('6B7280');

                // Fila de totales: negrita con borde superior.
                $sheet->getStyle("A{$last}:G{$last}")->getFont()->setBold(true);
                $sheet->getStyle("A{$last}:G{$last}")->getBorders()->getTop()->setBorderStyle('thin');
                $sheet->getStyle("A{$last}:G{$last}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');

                $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
            },
        ];
    }
}
