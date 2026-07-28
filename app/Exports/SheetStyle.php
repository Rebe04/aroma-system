<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lo que separa este archivo de una tabla cruda.
 *
 * El bloque de impresion es el que decide si el informe se comparte tal
 * cual o hay que arreglarlo antes de imprimirlo.
 */
class SheetStyle
{
    private const HEADER_BG = '1F2937';
    private const STRIPE_BG = 'F9FAFB';

    /** Moneda colombiana sin centavos: los pesos no se manejan en fracciones. */
    private const MONEY = '"$" #,##0';

    /**
     * @param  string  $lastColumn      ultima columna con datos, p. ej. 'N'
     * @param  string  $firstMoneyColumn primera columna de montos, p. ej. 'E'
     */
    public static function apply(Worksheet $sheet, int $headerRow, int $lastRow, string $lastColumn, string $firstMoneyColumn): void
    {
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER_BG]],
        ]);

        $sheet->getStyle("{$firstMoneyColumn}".($headerRow + 1).":{$lastColumn}{$lastRow}")
            ->getNumberFormat()->setFormatCode(self::MONEY);

        for ($row = $headerRow + 1; $row <= $lastRow; $row++) {
            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::STRIPE_BG);
            }
        }

        // El panel se congela debajo del encabezado: al bajar por 200 pagos
        // hay que seguir sabiendo que columna se esta mirando.
        $sheet->freezePane('A'.($headerRow + 1));

        $setup = $sheet->getPageSetup();
        $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $setup->setFitToWidth(1);
        $setup->setFitToHeight(0);
        // El encabezado se repite en cada pagina impresa.
        $setup->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);

        $margins = $sheet->getPageMargins();
        $margins->setTop(0.4)->setBottom(0.4)->setLeft(0.4)->setRight(0.4);

        $sheet->getHeaderFooter()->setOddFooter('&R Página &P de &N');
    }
}
