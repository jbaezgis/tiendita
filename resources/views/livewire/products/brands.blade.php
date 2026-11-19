<?php

use App\Models\Brand;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';

    public bool $is_active = true;

    public string $search = '';

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'is_active']);
        $this->resetValidation();
        Flux::modal('brand-form')->show();
    }

    public function edit(Brand $brand): void
    {
        $this->editingId = $brand->id;
        $this->name = $brand->name;
        $this->is_active = $brand->is_active;
        $this->resetValidation();
        Flux::modal('brand-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('brands', 'name')->ignore($this->editingId)],
            'is_active' => 'boolean',
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.unique' => 'Ya existe una marca con este nombre.',
        ]);

        Brand::updateOrCreate(['id' => $this->editingId], $validated);

        Flux::modal('brand-form')->close();
        Flux::toast(variant: 'success', text: 'Marca guardada.');
    }

    /**
     * Al borrar una marca sus productos quedan sin marca (no se borran).
     */
    public function delete(Brand $brand): void
    {
        $brand->delete();
        Flux::toast(variant: 'success', text: "Marca {$brand->name} eliminada.");
    }

    public function with(): array
    {
        return [
            'brands' => Brand::withCount('products')
                ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
                ->orderBy('name')
                ->get(),
        ];
    }
}; ?>

<div class="max-w-3xl">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:breadcrumbs class="mb-2">
                <flux:breadcrumbs.item :href="route('products.index')" wire:navigate>Productos</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>Marcas</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">Marcas</flux:heading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Nueva marca</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar marca" class="mb-4" clearable />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Marca</flux:table.column>
            <flux:table.column align="end">Productos</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse($brands as $brand)
                <flux:table.row :key="$brand->id">
                    <flux:table.cell class="font-medium">{{ $brand->name }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">
                        <a href="{{ route('products.index', ['brandFilter' => $brand->id]) }}" wire:navigate class="underline-offset-2 hover:underline">{{ $brand->products_count }}</a>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$brand->is_active ? 'green' : 'zinc'">{{ $brand->is_active ? 'Activa' : 'Inactiva' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $brand->id }})" aria-label="Editar {{ $brand->name }}" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $brand->id }})" wire:confirm="¿Eliminar la marca {{ $brand->name }}? Sus productos quedarán sin marca." aria-label="Eliminar {{ $brand->name }}" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-10 text-center text-zinc-500">No hay marcas.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="brand-form" class="w-full max-w-sm">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar marca' : 'Nueva marca' }}</flux:heading>
            <flux:input wire:model="name" label="Nombre" placeholder="BIC, Munné, Borbone..." required autofocus />
            <flux:switch wire:model="is_active" label="Activa" description="Las marcas inactivas no aparecen en el filtro de la tienda." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
