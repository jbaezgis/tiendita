<?php

use App\Enums\TaxType;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\RichText;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Crear y editar productos: ficha, precio e ITBIS, costo, inventario, imágenes, descripción y
 * ficha técnica según la categoría.
 */
new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads;

    public ?Product $product = null;

    public string $name = '';

    public string $code = '';

    public string $barcode = '';

    public string $presentation = '';

    public ?string $product_category_id = null;

    public ?string $brand_id = null;

    public string $description = '';

    public string $price = '';

    public bool $price_includes_tax = true;

    public string $tax_type = 'itbis_18';

    public string $cost = '';

    public bool $track_inventory = false;

    public int $stock = 0;

    public int $min_stock = 0;

    public string $max_per_order = '';

    public bool $is_active = true;

    public bool $is_featured = false;

    /** @var list<array{label: string, value: string}> */
    public array $specifications = [];

    public $mainImage = null;

    public bool $removeMainImage = false;

    public $galleryUpload = null;

    /** @var list<\Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $newGalleryImages = [];

    /** @var list<int> */
    public array $galleryToDelete = [];

    public function mount(?Product $product = null): void
    {
        if (! $product?->exists) {
            return;
        }

        $this->product = $product;

        $this->fill([
            'name' => $product->name,
            'code' => $product->code,
            'barcode' => (string) $product->barcode,
            'presentation' => (string) $product->presentation,
            'product_category_id' => $product->product_category_id ? (string) $product->product_category_id : null,
            'brand_id' => $product->brand_id ? (string) $product->brand_id : null,
            'description' => (string) $product->description,
            'price' => (string) $product->price,
            'price_includes_tax' => $product->price_includes_tax,
            'tax_type' => $product->tax_type->value,
            'cost' => $product->cost !== null ? (string) $product->cost : '',
            'track_inventory' => $product->track_inventory,
            'stock' => $product->stock,
            'min_stock' => $product->min_stock,
            'max_per_order' => $product->max_per_order ? (string) $product->max_per_order : '',
            'is_active' => $product->is_active,
            'is_featured' => $product->is_featured,
        ]);

        $this->specifications = collect($product->specifications ?? [])
            ->map(fn ($value, $label) => ['label' => (string) $label, 'value' => (string) $value])
            ->values()
            ->all();

        $this->mergeCategoryFields();
    }

    public function updatedProductCategoryId(): void
    {
        $this->mergeCategoryFields();
    }

    public function updatedGalleryUpload(): void
    {
        $this->validateOnly('galleryUpload', ['galleryUpload' => 'image|max:8192']);

        $this->newGalleryImages[] = $this->galleryUpload;
        $this->galleryUpload = null;
    }

    public function updatedMainImage(): void
    {
        $this->validateOnly('mainImage', ['mainImage' => 'image|max:8192']);
        $this->removeMainImage = false;
    }

    public function discardMainImage(): void
    {
        $this->mainImage = null;
        $this->removeMainImage = true;
    }

    public function discardNewGalleryImage(int $index): void
    {
        unset($this->newGalleryImages[$index]);
        $this->newGalleryImages = array_values($this->newGalleryImages);
    }

    public function toggleGalleryDelete(int $mediaId): void
    {
        $this->galleryToDelete = in_array($mediaId, $this->galleryToDelete, true)
            ? array_values(array_diff($this->galleryToDelete, [$mediaId]))
            : [...$this->galleryToDelete, $mediaId];
    }

    public function addSpecification(): void
    {
        $this->specifications[] = ['label' => '', 'value' => ''];
    }

    public function removeSpecification(int $index): void
    {
        unset($this->specifications[$index]);
        $this->specifications = array_values($this->specifications);
    }

    /**
     * Agrega a la ficha técnica los campos que pide la categoría y que aún no están.
     */
    private function mergeCategoryFields(): void
    {
        $fields = ProductCategory::find($this->product_category_id)?->specification_fields ?? [];
        $existing = collect($this->specifications)->pluck('label')->map(fn ($label) => mb_strtolower($label));

        foreach ($fields as $field) {
            if (! $existing->contains(mb_strtolower($field))) {
                $this->specifications[] = ['label' => $field, 'value' => ''];
            }
        }
    }

    /**
     * @return array{final: float, base: float, tax: float, margin: ?float, profit: ?float}
     */
    #[Computed]
    public function pricing(): array
    {
        $preview = new Product([
            'price' => is_numeric($this->price) ? $this->price : 0,
            'cost' => is_numeric($this->cost) ? $this->cost : null,
            'tax_type' => TaxType::tryFrom($this->tax_type) ?? TaxType::Itbis18,
            'price_includes_tax' => $this->price_includes_tax,
        ]);

        return [
            'final' => $preview->finalPrice(),
            'base' => $preview->basePrice(),
            'tax' => $preview->taxAmount(),
            'margin' => $preview->marginPercent(),
            'profit' => $preview->cost !== null ? round($preview->basePrice() - (float) $preview->cost, 2) : null,
        ];
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:50', Rule::unique('products', 'code')->ignore($this->product?->id)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($this->product?->id)],
            'presentation' => 'nullable|string|max:255',
            'product_category_id' => 'required|exists:product_categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'description' => 'nullable|string|max:20000',
            'price' => 'required|numeric|min:0.01|max:99999999',
            'price_includes_tax' => 'boolean',
            'tax_type' => ['required', Rule::enum(TaxType::class)],
            'cost' => 'nullable|numeric|min:0|max:99999999',
            'track_inventory' => 'boolean',
            'stock' => 'required_if:track_inventory,true|integer|min:0',
            'min_stock' => 'integer|min:0',
            'max_per_order' => 'nullable|integer|min:1|max:999',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'specifications.*.label' => 'nullable|string|max:100',
            'specifications.*.value' => 'nullable|string|max:500',
            'mainImage' => 'nullable|image|max:8192',
            'newGalleryImages.*' => 'image|max:8192',
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'Ya existe un producto con este código.',
            'barcode.unique' => 'Ya existe un producto con este código de barras.',
            'product_category_id.required' => 'Elige una categoría.',
            'price.required' => 'El precio es obligatorio.',
            'price.min' => 'El precio debe ser mayor que cero.',
            'stock.min' => 'La existencia no puede ser negativa.',
            'max_per_order.min' => 'El tope por pedido debe ser al menos 1.',
        ]);

        $attributes = [
            ...collect($validated)->except(['specifications', 'mainImage', 'newGalleryImages'])->all(),
            'barcode' => $this->barcode ?: null,
            'presentation' => $this->presentation ?: null,
            'brand_id' => $this->brand_id ?: null,
            'cost' => $this->cost === '' ? null : $this->cost,
            'max_per_order' => $this->max_per_order === '' ? null : (int) $this->max_per_order,
            'description' => RichText::sanitize($this->description),
            'specifications' => collect($this->specifications)
                ->filter(fn ($row) => filled($row['label']) && filled($row['value']))
                ->mapWithKeys(fn ($row) => [trim($row['label']) => trim($row['value'])])
                ->all() ?: null,
        ];

        $product = $this->product ?? new Product;
        $product->fill($attributes)->save();

        if ($this->mainImage) {
            $product->addMedia($this->mainImage->getRealPath())
                ->usingFileName(Str::slug($product->name).'.'.$this->mainImage->guessExtension())
                ->toMediaCollection('images');
        } elseif ($this->removeMainImage) {
            $product->clearMediaCollection('images');
        }

        foreach ($this->newGalleryImages as $image) {
            $product->addMedia($image->getRealPath())
                ->usingFileName(Str::slug($product->name).'-'.Str::random(4).'.'.$image->guessExtension())
                ->toMediaCollection('gallery');
        }

        if ($this->galleryToDelete !== []) {
            $product->getMedia('gallery')->whereIn('id', $this->galleryToDelete)->each->delete();
        }

        Flux::toast(variant: 'success', heading: 'Producto guardado', text: $product->name);

        $this->redirectRoute('products.edit', $product, navigate: true);
    }

    public function with(): array
    {
        return [
            'categories' => ProductCategory::orderBy('name')->get(['id', 'name', 'is_active']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'taxTypes' => TaxType::options(),
            'currentMainImage' => $this->product?->getFirstMedia('images'),
            'currentGallery' => $this->product?->getMedia('gallery') ?? collect(),
            'soldUnits' => $this->product
                ? (int) $this->product->orderItems()->whereHas('order', fn ($query) => $query->sold())->sum(DB::raw('COALESCE(approved_quantity, quantity)'))
                : 0,
        ];
    }
}; ?>

<div class="mx-auto max-w-5xl">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:breadcrumbs class="mb-2">
                <flux:breadcrumbs.item :href="route('products.index')" wire:navigate>Productos</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $product ? 'Editar' : 'Nuevo' }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ $product?->name ?? 'Nuevo producto' }}</flux:heading>
            @if($product)
                <flux:text class="mt-1">Código {{ $product->code }} · {{ number_format($soldUnits) }} unidades vendidas</flux:text>
            @endif
        </div>

        <div class="flex gap-2">
            <flux:button :href="route('products.index')" variant="ghost" wire:navigate>Cancelar</flux:button>
            <flux:button wire:click="save" variant="primary" icon="check">Guardar</flux:button>
        </div>
    </div>

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Información general --}}
            <flux:card class="space-y-5">
                <flux:heading size="lg">Información general</flux:heading>

                <flux:input wire:model="name" label="Nombre" placeholder="Bolígrafo BIC Cristal Azul" required />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="code" label="Código interno" placeholder="PCO010022" required />
                    <flux:input wire:model="barcode" label="Código de barras" description:trailing="EAN/UPC, opcional" inputmode="numeric" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model.live="product_category_id" label="Categoría" variant="listbox" searchable placeholder="Elige una categoría">
                        @foreach($categories as $category)
                            <flux:select.option value="{{ $category->id }}">{{ $category->name }}{{ $category->is_active ? '' : ' (inactiva)' }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="brand_id" label="Marca" variant="listbox" searchable clearable placeholder="Sin marca">
                        @foreach($brands as $brand)
                            <flux:select.option value="{{ $brand->id }}">{{ $brand->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:input wire:model="presentation" label="Presentación" placeholder="Caja 12/1, Blíster 3/1, Tarro 10 oz..." description:trailing="Cómo se vende: empaque y cantidad" />

                <flux:editor
                    wire:model="description"
                    label="Descripción"
                    toolbar="heading | bold italic underline | bullet ordered | link ~ undo redo"
                    placeholder="Beneficios, modo de uso, contenido del paquete..."
                    class="**:data-[slot=content]:min-h-32!"
                />
            </flux:card>

            {{-- Precio e ITBIS --}}
            <flux:card class="space-y-5">
                <div>
                    <flux:heading size="lg">Precio e ITBIS</flux:heading>
                    <flux:text>El integrante siempre ve el precio final con ITBIS incluido.</flux:text>
                </div>

                <flux:radio.group wire:model.live="tax_type" label="Tratamiento de ITBIS" variant="segmented">
                    @foreach($taxTypes as $value => $label)
                        <flux:radio value="{{ $value }}" label="{{ $label }}" />
                    @endforeach
                </flux:radio.group>

                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <flux:input wire:model.live.debounce.400ms="price" label="Precio de venta" type="number" step="0.01" min="0" inputmode="decimal" required>
                        <x-slot name="iconLeading"><span class="text-xs font-medium text-zinc-400">RD$</span></x-slot>
                    </flux:input>
                    <flux:input wire:model.live.debounce.400ms="cost" label="Costo unitario" type="number" step="0.01" min="0" inputmode="decimal" description:trailing="Sin ITBIS. Solo lo ve el admin.">
                        <x-slot name="iconLeading"><span class="text-xs font-medium text-zinc-400">RD$</span></x-slot>
                    </flux:input>
                </div>

                @if($tax_type !== 'exento')
                    <flux:switch wire:model.live="price_includes_tax" label="El precio de venta ya incluye el ITBIS" align="left" />
                @endif

                <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-zinc-200 bg-zinc-200 text-sm sm:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-700">
                    <div class="bg-white p-3 dark:bg-zinc-900">
                        <dt class="text-zinc-500">Base sin ITBIS</dt>
                        <dd class="mt-1 font-semibold tabular-nums">RD$ {{ number_format($this->pricing['base'], 2) }}</dd>
                    </div>
                    <div class="bg-white p-3 dark:bg-zinc-900">
                        <dt class="text-zinc-500">ITBIS</dt>
                        <dd class="mt-1 font-semibold tabular-nums">RD$ {{ number_format($this->pricing['tax'], 2) }}</dd>
                    </div>
                    <div class="bg-white p-3 dark:bg-zinc-900">
                        <dt class="text-zinc-500">Precio al integrante</dt>
                        <dd class="mt-1 font-semibold text-brand-700 tabular-nums dark:text-brand-300">RD$ {{ number_format($this->pricing['final'], 2) }}</dd>
                    </div>
                    <div class="bg-white p-3 dark:bg-zinc-900">
                        <dt class="text-zinc-500">Margen</dt>
                        <dd @class([
                            'mt-1 font-semibold tabular-nums',
                            'text-red-600' => $this->pricing['margin'] !== null && $this->pricing['margin'] < 0,
                            'text-green-700' => $this->pricing['margin'] !== null && $this->pricing['margin'] >= 0,
                        ])>
                            @if($this->pricing['margin'] === null)
                                <span class="text-zinc-400">Falta el costo</span>
                            @else
                                {{ $this->pricing['margin'] }}% · RD$ {{ number_format($this->pricing['profit'], 2) }}
                            @endif
                        </dd>
                    </div>
                </dl>

                @if($this->pricing['margin'] !== null && $this->pricing['margin'] < 0)
                    <flux:callout variant="warning" icon="exclamation-triangle" heading="El precio está por debajo del costo." />
                @endif
            </flux:card>

            {{-- Ficha técnica --}}
            <flux:card class="space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:heading size="lg">Ficha técnica</flux:heading>
                        <flux:text>Los campos sugeridos vienen de la categoría. Los vacíos no se muestran en la tienda.</flux:text>
                    </div>
                    <flux:button size="sm" icon="plus" wire:click="addSpecification">Campo</flux:button>
                </div>

                @forelse($specifications as $index => $specification)
                    <div wire:key="spec-{{ $index }}" class="grid grid-cols-[1fr_1.5fr_auto] items-start gap-2">
                        <flux:input wire:model="specifications.{{ $index }}.label" placeholder="Dato (ej. Contenido neto)" aria-label="Nombre del dato" />
                        <flux:input wire:model="specifications.{{ $index }}.value" placeholder="Valor (ej. 250 g)" aria-label="Valor" />
                        <flux:button variant="ghost" icon="x-mark" wire:click="removeSpecification({{ $index }})" aria-label="Quitar campo" />
                    </div>
                @empty
                    <flux:text class="text-zinc-400">Elige una categoría o agrega campos manualmente.</flux:text>
                @endforelse
            </flux:card>
        </div>

        <div class="space-y-6">
            {{-- Estado --}}
            <flux:card class="space-y-4">
                <flux:heading size="lg">Estado</flux:heading>
                <flux:switch wire:model="is_active" label="Visible en la tienda" description="Los productos inactivos no aparecen para los integrantes." />
                <flux:switch wire:model="is_featured" label="Destacado" description="Aparece primero en el catálogo." />
            </flux:card>

            {{-- Inventario --}}
            <flux:card class="space-y-4">
                <flux:heading size="lg">Inventario</flux:heading>
                <flux:switch wire:model.live="track_inventory" label="Controlar existencia" description="Se descuenta al aprobar pedidos y no se puede pedir si está agotado." />

                @if($track_inventory)
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input wire:model="stock" label="Existencia" type="number" min="0" />
                        <flux:input wire:model="min_stock" label="Alerta en" type="number" min="0" description:trailing="unidades" />
                    </div>
                @endif

                <flux:input wire:model="max_per_order" label="Tope por pedido" type="number" min="1" placeholder="Sin tope" description:trailing="Máximo de unidades por integrante en cada pedido" />
            </flux:card>

            {{-- Imágenes --}}
            <flux:card class="space-y-4">
                <div>
                    <flux:heading size="lg">Imágenes</flux:heading>
                    <flux:text>Encuadra, rota y ajusta cada foto antes de subirla.</flux:text>
                </div>

                <div x-data="productImageEditor({ property: 'mainImage' })" class="space-y-3">
                    <flux:label>Imagen principal</flux:label>

                    <div class="relative grid aspect-square place-items-center overflow-hidden rounded-xl border border-dashed border-zinc-300 bg-[conic-gradient(#f4f4f5_25%,#fff_0_50%,#f4f4f5_0_75%,#fff_0)] bg-[length:20px_20px] dark:border-zinc-600">
                        @if($mainImage)
                            <img src="{{ $mainImage->temporaryUrl() }}" alt="Nueva imagen principal" class="size-full object-contain p-2">
                        @elseif($currentMainImage && ! $removeMainImage)
                            <img src="{{ $currentMainImage->getUrl() }}" alt="Imagen principal actual" class="size-full object-contain p-2">
                        @else
                            <flux:icon.photo class="size-12 text-zinc-300" />
                        @endif

                        <div x-show="busy" x-cloak class="absolute inset-0 grid place-items-center bg-white/85 p-4 text-center dark:bg-zinc-900/85">
                            <div class="w-full space-y-2">
                                <flux:icon.loading class="mx-auto" />
                                <p class="text-sm font-medium" x-text="status"></p>
                                <progress x-show="progress !== null" class="limit-progress" max="100" :value="progress" aria-label="Progreso de subida"></progress>
                            </div>
                        </div>
                    </div>

                    <p x-show="! busy && status" x-text="status" class="text-sm text-red-600" role="status"></p>


                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" icon="arrow-up-tray" x-on:click="$refs.mainInput.click()" x-bind:disabled="busy">
                            {{ $currentMainImage || $mainImage ? 'Cambiar' : 'Subir imagen' }}
                        </flux:button>
                        @if($currentMainImage && ! $mainImage && ! $removeMainImage)
                            <flux:button size="sm" icon="scissors" data-url="{{ $currentMainImage->getUrl() }}" x-on:click="editExisting($el.dataset.url)" x-bind:disabled="busy">Editar</flux:button>
                        @endif
                        @if($mainImage || ($currentMainImage && ! $removeMainImage))
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="discardMainImage" aria-label="Quitar imagen principal" />
                        @endif
                    </div>
                    <input x-ref="mainInput" type="file" accept="image/*" class="hidden" x-on:change="pick">
                    <flux:error name="mainImage" />

                    <template x-teleport="body">
                        <div x-show="editorOpen" x-cloak class="fixed inset-0 z-[100] bg-white" role="dialog" aria-modal="true" aria-label="Editor de imagen">
                            <div x-ref="editorContainer" class="h-svh w-full" wire:ignore></div>
                        </div>
                    </template>
                </div>

                <flux:separator variant="subtle" />

                <div x-data="productImageEditor({ property: 'galleryUpload' })" class="space-y-3">
                    <div class="flex items-center justify-between">
                        <flux:label>Imágenes secundarias</flux:label>
                        <flux:button size="xs" icon="plus" x-on:click="$refs.galleryInput.click()" x-bind:disabled="busy">Agregar</flux:button>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        @foreach($currentGallery as $media)
                            @php($markedForDelete = in_array($media->id, $galleryToDelete, true))
                            <div wire:key="gallery-{{ $media->id }}" class="group relative aspect-square overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700">
                                <img src="{{ $media->getUrl() }}" alt="" @class(['size-full object-contain p-1', 'opacity-30' => $markedForDelete])>
                                <button type="button" wire:click="toggleGalleryDelete({{ $media->id }})" class="absolute top-1 right-1 rounded-full bg-white/90 p-1 shadow" aria-label="{{ $markedForDelete ? 'Conservar imagen' : 'Eliminar imagen' }}">
                                    <flux:icon :icon="$markedForDelete ? 'arrow-uturn-left' : 'trash'" variant="micro" class="text-zinc-600" />
                                </button>
                            </div>
                        @endforeach

                        @foreach($newGalleryImages as $index => $image)
                            <div wire:key="new-gallery-{{ $index }}" class="relative aspect-square overflow-hidden rounded-lg border-2 border-brand-300 bg-white">
                                <img src="{{ $image->temporaryUrl() }}" alt="" class="size-full object-contain p-1">
                                <button type="button" wire:click="discardNewGalleryImage({{ $index }})" class="absolute top-1 right-1 rounded-full bg-white/90 p-1 shadow" aria-label="Descartar imagen">
                                    <flux:icon.x-mark variant="micro" class="text-zinc-600" />
                                </button>
                            </div>
                        @endforeach

                        <div x-show="busy" x-cloak class="grid aspect-square place-items-center rounded-lg border border-dashed border-zinc-300 p-2 text-center">
                            <div class="space-y-1">
                                <flux:icon.loading class="mx-auto size-5" />
                                <p class="text-[11px] leading-tight" x-text="status"></p>
                            </div>
                        </div>
                    </div>

                    @if($currentGallery->isEmpty() && $newGalleryImages === [])
                        <flux:text size="sm" class="text-zinc-400">Fotos de otros ángulos, el empaque o la tabla nutricional.</flux:text>
                    @endif

                    <p x-show="! busy && status" x-text="status" class="text-sm text-red-600" role="status"></p>
                    <input x-ref="galleryInput" type="file" accept="image/*" class="hidden" x-on:change="pick">
                    <flux:error name="galleryUpload" />

                    <template x-teleport="body">
                        <div x-show="editorOpen" x-cloak class="fixed inset-0 z-[100] bg-white" role="dialog" aria-modal="true" aria-label="Editor de imagen">
                            <div x-ref="editorContainer" class="h-svh w-full" wire:ignore></div>
                        </div>
                    </template>
                </div>
            </flux:card>
        </div>
    </form>
</div>
