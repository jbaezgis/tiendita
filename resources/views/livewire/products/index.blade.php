<?php

use App\Enums\TaxType;
use App\Exports\ProductsExport;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Listado del catálogo con filtros, alertas de existencia y acciones masivas.
 */
new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    private const SORTABLE = ['name', 'code', 'price', 'stock', 'updated_at'];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $categoryFilter = '';

    #[Url(except: '')]
    public string $brandFilter = '';

    #[Url(except: '')]
    public string $statusFilter = '';

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    /** @var list<string> */
    public array $selected = [];

    public ?int $productToDelete = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'categoryFilter', 'brandFilter', 'statusFilter'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        $this->sortDirection = $this->sortBy === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'categoryFilter', 'brandFilter', 'statusFilter']);
        $this->resetPage();
    }

    public function toggleActive(Product $product): void
    {
        $product->update(['is_active' => ! $product->is_active]);
    }

    /**
     * @param  'activate'|'deactivate'|'feature'|'unfeature'  $action
     */
    public function bulk(string $action): void
    {
        $attributes = match ($action) {
            'activate' => ['is_active' => true],
            'deactivate' => ['is_active' => false],
            'feature' => ['is_featured' => true],
            'unfeature' => ['is_featured' => false],
            default => null,
        };

        if (! $attributes || $this->selected === []) {
            return;
        }

        $count = Product::whereIn('id', $this->selected)->update($attributes);
        $this->selected = [];

        Flux::toast(variant: 'success', text: "{$count} productos actualizados.");
    }

    public function confirmDelete(int $productId): void
    {
        $this->productToDelete = $productId;
        Flux::modal('delete-product')->show();
    }

    /**
     * Solo se borran productos sin pedidos; los demás se desactivan para conservar el historial.
     */
    public function delete(): void
    {
        $product = Product::find($this->productToDelete);

        if (! $product) {
            return;
        }

        if ($product->orderItems()->exists()) {
            $product->update(['is_active' => false]);
            Flux::toast(variant: 'warning', heading: 'Producto desactivado', text: 'Tiene pedidos registrados, así que se desactivó en lugar de borrarse.');
        } else {
            $product->clearMediaCollection('images');
            $product->clearMediaCollection('gallery');
            $product->delete();
            Flux::toast(variant: 'success', text: 'Producto eliminado.');
        }

        $this->productToDelete = null;
        Flux::modal('delete-product')->close();
    }

    /**
     * @return array{search: string, category: string, brand: string, status: string}
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'category' => $this->categoryFilter,
            'brand' => $this->brandFilter,
            'status' => $this->statusFilter,
        ];
    }

    public function export()
    {
        return Excel::download(
            new ProductsExport($this->filters(), $this->sortBy, $this->sortDirection),
            'productos-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    #[Computed]
    public function products()
    {
        return Product::query()
            ->with(['category:id,name', 'brand:id,name', 'media'])
            ->filtered($this->filters())
            ->orderBy(in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'name', $this->sortDirection === 'desc' ? 'desc' : 'asc')
            ->paginate(25);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function alerts(): array
    {
        return [
            'low_stock' => Product::available()->lowStock()->count(),
            'out_of_stock' => Product::available()->where('track_inventory', true)->where('stock', '<=', 0)->count(),
            'no_cost' => Product::available()->whereNull('cost')->count(),
            'no_image' => Product::available()->whereDoesntHave('media', fn ($media) => $media->where('collection_name', 'images'))->count(),
        ];
    }

    public function with(): array
    {
        return [
            'categories' => ProductCategory::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'totals' => [
                'all' => Product::count(),
                'active' => Product::where('is_active', true)->count(),
            ],
        ];
    }
}; ?>

<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Productos</flux:heading>
            <flux:text class="mt-1">{{ $totals['active'] }} activos de {{ $totals['all'] }} en el catálogo</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('product-categories.index')" icon="tag" wire:navigate>Categorías</flux:button>
            <flux:button :href="route('brands.index')" icon="bookmark" wire:navigate>Marcas</flux:button>
            <flux:button icon="arrow-down-tray" wire:click="export">Exportar</flux:button>
            <flux:button :href="route('products.create')" variant="primary" icon="plus" wire:navigate>Nuevo producto</flux:button>
        </div>
    </div>

    {{-- Alertas del catálogo --}}
    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach([
            'out_of_stock' => ['label' => 'Agotados', 'icon' => 'no-symbol', 'color' => 'text-red-600'],
            'low_stock' => ['label' => 'Existencia baja', 'icon' => 'exclamation-triangle', 'color' => 'text-amber-600'],
            'no_cost' => ['label' => 'Sin costo', 'icon' => 'calculator', 'color' => 'text-zinc-500'],
            'no_image' => ['label' => 'Sin imagen', 'icon' => 'photo', 'color' => 'text-zinc-500'],
        ] as $key => $alert)
            <button
                type="button"
                wire:click="$set('statusFilter', '{{ $statusFilter === $key ? '' : $key }}')"
                @class([
                    'flex items-center gap-3 rounded-xl border p-4 text-start transition-colors',
                    'border-brand-600 bg-brand-50 dark:bg-brand-950' => $statusFilter === $key,
                    'border-zinc-200 bg-white hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900' => $statusFilter !== $key,
                ])
                aria-pressed="{{ $statusFilter === $key ? 'true' : 'false' }}"
            >
                <flux:icon :icon="$alert['icon']" class="size-6 {{ $alert['color'] }}" />
                <div>
                    <p class="text-xl font-semibold tabular-nums">{{ $this->alerts[$key] }}</p>
                    <p class="text-xs text-zinc-500">{{ $alert['label'] }}</p>
                </div>
            </button>
        @endforeach
    </div>

    {{-- Filtros --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Nombre, código o código de barras" class="min-w-64 flex-1" clearable />

        <flux:select wire:model.live="categoryFilter" variant="listbox" searchable placeholder="Categoría" class="max-w-52" clearable>
            @foreach($categories as $category)
                <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="brandFilter" variant="listbox" searchable placeholder="Marca" class="max-w-44" clearable>
            <flux:select.option value="none">Sin marca</flux:select.option>
            @foreach($brands as $brand)
                <flux:select.option value="{{ $brand->id }}">{{ $brand->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="statusFilter" variant="listbox" placeholder="Estado" class="max-w-44" clearable>
            <flux:select.option value="active">Activos</flux:select.option>
            <flux:select.option value="inactive">Inactivos</flux:select.option>
            <flux:select.option value="featured">Destacados</flux:select.option>
            <flux:select.option value="low_stock">Existencia baja</flux:select.option>
            <flux:select.option value="out_of_stock">Agotados</flux:select.option>
            <flux:select.option value="no_cost">Sin costo</flux:select.option>
            <flux:select.option value="no_image">Sin imagen</flux:select.option>
        </flux:select>

        @if($search || $categoryFilter || $brandFilter || $statusFilter)
            <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="clearFilters">Limpiar</flux:button>
        @endif
    </div>

    {{-- Acciones masivas --}}
    @if($selected !== [])
        <div class="mb-3 flex flex-wrap items-center gap-2 rounded-xl bg-brand-50 px-4 py-2 dark:bg-brand-950">
            <flux:text class="font-medium">{{ count($selected) }} seleccionados</flux:text>
            <flux:spacer />
            <flux:button size="sm" wire:click="bulk('activate')">Activar</flux:button>
            <flux:button size="sm" wire:click="bulk('deactivate')">Desactivar</flux:button>
            <flux:button size="sm" icon="star" wire:click="bulk('feature')">Destacar</flux:button>
            <flux:button size="sm" wire:click="bulk('unfeature')">Quitar destacado</flux:button>
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('selected', [])" aria-label="Limpiar selección" />
        </div>
    @endif

    <flux:checkbox.group wire:model.live="selected">
    <flux:table :paginate="$this->products">
        <flux:table.columns>
            <flux:table.column class="w-8">
                <flux:checkbox.all />
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">Producto</flux:table.column>
            <flux:table.column>Categoría</flux:table.column>
            <flux:table.column align="end" sortable :sorted="$sortBy === 'price'" :direction="$sortDirection" wire:click="sort('price')">Precio final</flux:table.column>
            <flux:table.column align="end">Costo / margen</flux:table.column>
            <flux:table.column>ITBIS</flux:table.column>
            <flux:table.column align="end" sortable :sorted="$sortBy === 'stock'" :direction="$sortDirection" wire:click="sort('stock')">Existencia</flux:table.column>
            <flux:table.column>Visible</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse($this->products as $product)
                <flux:table.row :key="$product->id">
                    <flux:table.cell>
                        <flux:checkbox value="{{ $product->id }}" aria-label="Seleccionar {{ $product->name }}" />
                    </flux:table.cell>

                    <flux:table.cell>
                        <a href="{{ route('products.edit', $product) }}" wire:navigate class="flex items-center gap-3">
                            <span class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700">
                                @if($thumb = $product->mainImageUrl('thumb'))
                                    <img src="{{ $thumb }}" alt="" loading="lazy" class="size-full object-contain" onerror="this.remove()">
                                @else
                                    <flux:icon.photo class="size-5 text-zinc-300" />
                                @endif
                            </span>
                            <span class="min-w-0">
                                <span class="flex items-center gap-1.5">
                                    <span class="max-w-72 truncate font-medium text-zinc-900 dark:text-white">{{ $product->name }}</span>
                                    @if($product->is_featured)
                                        <flux:icon.star variant="micro" class="text-amber-500" />
                                    @endif
                                </span>
                                <span class="block text-xs text-zinc-500">
                                    {{ collect([$product->code, $product->brand?->name, $product->presentation])->filter()->implode(' · ') }}
                                </span>
                            </span>
                        </a>
                    </flux:table.cell>

                    <flux:table.cell class="text-zinc-600 dark:text-zinc-400">{{ $product->category?->name ?? '—' }}</flux:table.cell>

                    <flux:table.cell align="end" class="font-medium tabular-nums">RD$ {{ number_format($product->finalPrice(), 2) }}</flux:table.cell>

                    <flux:table.cell align="end" class="tabular-nums">
                        @if($product->cost !== null)
                            <span class="block">RD$ {{ number_format($product->cost, 2) }}</span>
                            <span @class(['text-xs', 'text-red-600' => $product->marginPercent() < 0, 'text-green-700' => $product->marginPercent() >= 0])>{{ $product->marginPercent() }}%</span>
                        @else
                            <span class="text-zinc-400">—</span>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:badge size="sm" :color="$product->tax_type === TaxType::Exempt ? 'zinc' : 'sky'">{{ $product->tax_type->label() }}</flux:badge>
                    </flux:table.cell>

                    <flux:table.cell align="end" class="tabular-nums">
                        @if(! $product->track_inventory)
                            <span class="text-zinc-400">—</span>
                        @elseif($product->isOutOfStock())
                            <flux:badge size="sm" color="red">Agotado</flux:badge>
                        @elseif($product->isLowStock())
                            <flux:badge size="sm" color="amber">{{ $product->stock }}</flux:badge>
                        @else
                            {{ $product->stock }}
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        {{-- Botón propio: un flux:switch se registraría en el checkbox.group de selección masiva. --}}
                        <button
                            type="button"
                            role="switch"
                            aria-checked="{{ $product->is_active ? 'true' : 'false' }}"
                            aria-label="Visible en la tienda"
                            wire:click="toggleActive({{ $product->id }})"
                            @class([
                                'group relative inline-flex h-5 w-8 min-w-8 cursor-pointer items-center rounded-full outline-offset-2 transition data-loading:pointer-events-none data-loading:opacity-50',
                                'bg-(--color-accent)' => $product->is_active,
                                'bg-zinc-800/15 dark:border dark:border-white/20 dark:bg-transparent' => ! $product->is_active,
                            ])
                        >
                            <span @class([
                                'size-3.5 rounded-full transition',
                                'translate-x-[0.9375rem] bg-(--color-accent-foreground)' => $product->is_active,
                                'translate-x-[0.1875rem] bg-white' => ! $product->is_active,
                            ])></span>
                        </button>
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" aria-label="Acciones" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" :href="route('products.edit', $product)" wire:navigate>Editar</flux:menu.item>
                                <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $product->id }})">Eliminar</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="9" class="py-12 text-center text-zinc-500">No hay productos con estos filtros.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
    </flux:checkbox.group>

    <flux:modal name="delete-product" class="max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">¿Eliminar producto?</flux:heading>
                <flux:text class="mt-2">Si el producto tiene pedidos, se desactivará en lugar de borrarse para conservar el historial.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Eliminar</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
