<?php

namespace App\Exports;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Detalle de pedidos (una fila por línea) con los mismos filtros del listado del admin.
 * Los montos se exportan como números para poder sumarlos en Excel.
 */
class OrdersExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array{search?: ?string, status?: ?string, company?: int|string|null, from?: ?string, to?: ?string}  $filters
     */
    public function __construct(private array $filters = []) {}

    public function query(): Builder
    {
        return OrderItem::query()
            ->with(['order.employee.company', 'order.approver', 'product.brand', 'product.category'])
            ->whereHas('order', fn (Builder $order) => $order->filtered($this->filters))
            ->orderBy('order_id')
            ->orderBy('id');
    }

    public function title(): string
    {
        return 'Pedidos';
    }

    public function headings(): array
    {
        return [
            'Pedido', 'Fecha', 'Estado', 'Código integrante', 'Cédula', 'Integrante', 'Empresa', 'Departamento',
            'Código producto', 'Producto', 'Marca', 'Categoría', 'Cant. pedida', 'Cant. aprobada', 'Precio (ITBIS incl.)',
            'Tipo ITBIS', 'ITBIS', 'Subtotal', 'Costo unitario', 'Cuotas', 'Factura ERP', 'Aprobado por',
        ];
    }

    /**
     * @param  OrderItem  $item
     */
    public function map($item): array
    {
        $order = $item->order;
        $employee = $order->employee;

        return [
            $order->order_number,
            $order->created_at->format('Y-m-d H:i'),
            Order::getStatusOptions()[$order->status] ?? $order->status,
            $employee?->code,
            $employee?->cedula,
            $employee?->name,
            $employee?->company?->name,
            $employee?->department,
            $item->product?->code,
            $item->displayName(),
            $item->product?->brand?->name,
            $item->product?->category?->name,
            $item->quantity,
            $item->approved_quantity,
            (float) $item->price,
            $item->tax_type?->label(),
            (float) $item->tax_amount,
            (float) $item->subtotal,
            $item->unit_cost !== null ? (float) $item->unit_cost : null,
            $order->installments,
            $order->invoice_reference,
            $order->approver?->name,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'O' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'Q' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'R' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'S' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
        ];
    }
}
