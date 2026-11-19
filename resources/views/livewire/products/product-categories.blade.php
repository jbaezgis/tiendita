<?php

use App\Models\ProductCategory;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Categorías del catálogo. Cada una define los datos de ficha técnica que piden sus productos.
 */
new #[Layout('components.layouts.app')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    /** @var list<string> */
    public array $specification_fields = [];

    public string $newField = '';

    public string $search = '';

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'description', 'is_active', 'specification_fields', 'newField']);
        $this->resetValidation();
        Flux::modal('category-form')->show();
    }

    public function edit(ProductCategory $category): void
    {
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->description = (string) $category->description;
        $this->is_active = $category->is_active;
        $this->specification_fields = $category->specification_fields ?? [];
        $this->newField = '';
        $this->resetValidation();
        Flux::modal('category-form')->show();
    }

    public function addField(): void
    {
        $field = trim($this->newField);

        if ($field !== '' && ! in_array(mb_strtolower($field), array_map('mb_strtolower', $this->specification_fields), true)) {
            $this->specification_fields[] = $field;
        }

        $this->newField = '';
    }

    public function removeField(int $index): void
    {
        unset($this->specification_fields[$index]);
        $this->specification_fields = array_values($this->specification_fields);
    }

    public function save(): void
    {
        $this->addField();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('product_categories', 'name')->ignore($this->editingId)],
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
            'specification_fields' => 'array|max:20',
            'specification_fields.*' => 'string|max:100',
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.unique' => 'Ya existe una categoría con este nombre.',
        ]);

        ProductCategory::updateOrCreate(['id' => $this->editingId], [
            ...$validated,
            'description' => $validated['description'] ?: null,
        ]);

        Flux::modal('category-form')->close();
        Flux::toast(variant: 'success', text: 'Categoría guardada.');
    }

    public function delete(ProductCategory $category): void
    {
        if ($category->products()->exists()) {
            Flux::toast(variant: 'warning', heading: 'No se puede eliminar', text: 'La categoría tiene productos. Muévelos a otra categoría o desactívala.');

            return;
        }

        $category->delete();
        Flux::toast(variant: 'success', text: 'Categoría eliminada.');
    }

    public function with(): array
    {
        return [
            'categories' => ProductCategory::withCount('products')
                ->when($this->search, fn ($query) => $query->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")->orWhere('description', 'like', "%{$this->search}%");
                }))
                ->orderBy('name')
                ->get(),
        ];
    }
}; ?>

<div class="max-w-4xl">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:breadcrumbs class="mb-2">
                <flux:breadcrumbs.item :href="route('products.index')" wire:navigate>Productos</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>Categorías</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">Categorías de productos</flux:heading>
            <flux:text class="mt-1">Agrupan el catálogo y definen los datos de la ficha técnica de sus productos.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Nueva categoría</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar categoría" class="mb-4" clearable />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Categoría</flux:table.column>
            <flux:table.column>Ficha técnica</flux:table.column>
            <flux:table.column align="end">Productos</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse($categories as $category)
                <flux:table.row :key="$category->id">
                    <flux:table.cell>
                        <span class="font-medium">{{ $category->name }}</span>
                        @if($category->description)
                            <span class="block max-w-64 truncate text-xs text-zinc-500">{{ $category->description }}</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex max-w-md flex-wrap gap-1">
                            @forelse($category->specification_fields ?? [] as $field)
                                <flux:badge size="sm">{{ $field }}</flux:badge>
                            @empty
                                <span class="text-zinc-400">—</span>
                            @endforelse
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">
                        <a href="{{ route('products.index', ['categoryFilter' => $category->id]) }}" wire:navigate class="underline-offset-2 hover:underline">{{ $category->products_count }}</a>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$category->is_active ? 'green' : 'zinc'">{{ $category->is_active ? 'Activa' : 'Inactiva' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $category->id }})" aria-label="Editar {{ $category->name }}" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $category->id }})" wire:confirm="¿Eliminar la categoría {{ $category->name }}?" aria-label="Eliminar {{ $category->name }}" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">No hay categorías.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="category-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar categoría' : 'Nueva categoría' }}</flux:heading>

            <flux:input wire:model="name" label="Nombre" required />
            <flux:textarea wire:model="description" label="Descripción" rows="2" />

            <flux:field>
                <flux:label>Datos de la ficha técnica</flux:label>
                <flux:description>Se sugieren al crear productos de esta categoría (ej. Contenido neto, Registro sanitario).</flux:description>

                <div class="flex flex-wrap gap-1.5">
                    @foreach($specification_fields as $index => $field)
                        <flux:badge wire:key="field-{{ $index }}">
                            {{ $field }}
                            <flux:badge.close wire:click="removeField({{ $index }})" />
                        </flux:badge>
                    @endforeach
                </div>

                <div class="flex gap-2">
                    <flux:input wire:model="newField" wire:keydown.enter.prevent="addField" placeholder="Nuevo dato" class="flex-1" />
                    <flux:button wire:click="addField" icon="plus">Agregar</flux:button>
                </div>
            </flux:field>

            <flux:switch wire:model="is_active" label="Activa" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
