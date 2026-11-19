<?php

namespace App\Exports;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Catálogo de productos con los mismos filtros y orden del listado del admin.
 * Los montos se exportan como números y los códigos como texto para no perder ceros a la izquierda.
 */
class ProductsExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    private const SORTABLE = ['name', 'code', 'price', 'stock', 'updated_at'];

    /**
     * @param  array{search?: ?string, category?: int|string|null, brand?: int|string|null, status?: ?string}  $filters
     */
    public function __construct(
        private array $filters = [],
        private string $sortBy = 'name',
        private string $sortDirection = 'asc',
    ) {}

    public function query(): Builder
    {
        return Product::query()
            ->with(['category:id,name', 'brand:id,name', 'media'])
            ->filtered($this->filters)
            ->orderBy(in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'name', $this->sortDirection === 'desc' ? 'desc' : 'asc')
            ->orderBy('id');
    }

    public function title(): string
    {
        return 'Productos';
    }

    public function headings(): array
    {
        return [
            'Código', 'Código de barras', 'Nombre', 'Presentación', 'Categoría', 'Marca', 'Tipo ITBIS',
            'Precio incluye ITBIS', 'Precio de venta', 'Base sin ITBIS', 'ITBIS', 'Precio al integrante',
            'Costo unitario', 'Margen %', 'Controla existencia', 'Existencia', 'Existencia mínima',
            'Tope por pedido', 'Activo', 'Destacado', 'Tiene imagen', 'Actualizado',
        ];
    }

    /**
     * @param  Product  $product
     */
    public function map($product): array
    {
        return [
            $product->code,
            $product->barcode,
            $product->name,
            $product->presentation,
            $product->category?->name,
            $product->brand?->name,
            $product->tax_type?->label(),
            $product->price_includes_tax ? 'Sí' : 'No',
            (float) $product->price,
            $product->basePrice(),
            $product->taxAmount(),
            $product->finalPrice(),
            $product->cost !== null ? (float) $product->cost : null,
            $product->marginPercent(),
            $product->track_inventory ? 'Sí' : 'No',
            $product->track_inventory ? $product->stock : null,
            $product->track_inventory ? $product->min_stock : null,
            $product->max_per_order,
            $product->is_active ? 'Sí' : 'No',
            $product->is_featured ? 'Sí' : 'No',
            $product->media->contains('collection_name', 'images') ? 'Sí' : 'No',
            $product->updated_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * Código y código de barras siempre como texto.
     */
    public function bindValue(Cell $cell, $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'B'], true) && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'K' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'L' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'M' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1,
            'N' => NumberFormat::FORMAT_NUMBER_00,
        ];
    }
}
