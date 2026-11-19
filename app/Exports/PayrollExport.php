<?php

namespace App\Exports;

use App\Services\Reports\PayrollReport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Archivo para Nómina: un integrante por fila con el total y el monto a descontar por cuota.
 */
class PayrollExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithTitle
{
    public function __construct(private PayrollReport $report) {}

    public function collection(): Collection
    {
        return $this->report->rows()->map(fn (array $row) => [
            $row['employee']?->company?->name,
            $row['employee']?->code,
            $row['employee']?->cedula,
            $row['employee']?->name,
            $row['employee']?->department,
            $row['orders'],
            $row['order_numbers'],
            $row['total'],
            $row['installments'],
            $row['installment'],
        ]);
    }

    public function headings(): array
    {
        return ['Empresa', 'Código', 'Cédula', 'Integrante', 'Departamento', 'Pedidos', 'Números de pedido', 'Total', 'Cuotas', 'Descuento por cuota'];
    }

    public function title(): string
    {
        return 'Nómina '.$this->report->from->format('d-m-Y').' a '.$this->report->to->format('d-m-Y');
    }

    public function columnFormats(): array
    {
        return [
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
        ];
    }
}
