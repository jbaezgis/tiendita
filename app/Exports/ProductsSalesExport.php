<?php

namespace App\Exports;

use App\Services\Reports\SalesReport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Ventas por producto del período, con base, ITBIS, costo y margen.
 */
class ProductsSalesExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings
{
    public function __construct(private SalesReport $report) {}

    public function collection(): Collection
    {
        return $this->report->byProduct()->map(function ($row) {
            $base = (float) $row->total - (float) $row->tax;

            return [
                $row->code,
                $row->name,
                $row->brand,
                $row->category,
                (int) $row->units,
                (int) $row->orders,
                round($base, 2),
                round((float) $row->tax, 2),
                round((float) $row->total, 2),
                $row->cost !== null ? round((float) $row->cost, 2) : null,
                $row->cost !== null && $base > 0 ? round(($base - (float) $row->cost) / $base, 4) : null,
            ];
        });
    }

    public function headings(): array
    {
        return ['Código', 'Producto', 'Marca', 'Categoría', 'Unidades', 'Pedidos', 'Base', 'ITBIS', 'Total', 'Costo', 'Margen'];
    }

    public function columnFormats(): array
    {
        return [
            'G' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'K' => NumberFormat::FORMAT_PERCENTAGE_00,
        ];
    }
}
