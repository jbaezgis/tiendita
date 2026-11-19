<?php

use App\Exceptions\OrderRuleViolation;
use App\Models\Employee;
use App\Models\Product;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Pedido creado por un administrador a nombre de un integrante (p. ej. si no tiene acceso al
 * celular). Aplica las mismas reglas que la tienda, salvo que se permite con la tienda cerrada.
 */
new #[Layout('components.layouts.app')] class extends Component {
    public ?string $employeeId = null;

    public string $productSearch = '';

    /** @var array<int, int> product_id => cantidad */
    public array $lines = [];

    public int $installments = 1;

    public bool $payrollAuthorized = false;

    public string $notes = '';

    public function updatedEmployeeId(): void
    {
        unset($this->employee, $this->remainingLimit, $this->hasOpenOrder);
    }

    public function addProduct(int $productId): void
    {
        $this->lines[$productId] = ($this->lines[$productId] ?? 0) + 1;
        $this->productSearch = '';
    }

    public function setQuantity(int $productId, int $quantity): void
    {
        if ($quantity <= 0) {
            unset($this->lines[$productId]);

            return;
        }

        $this->lines[$productId] = $quantity;
    }

    public function save(OrderPlacement $placement): void
    {
        $this->validate([
            'employeeId' => 'required|exists:employees,id',
            'installments' => 'required|integer|min:1',
            'payrollAuthorized' => 'accepted',
            'notes' => 'nullable|string|max:1000',
        ], [
            'employeeId.required' => 'Elige el integrante.',
            'payrollAuthorized.accepted' => 'Confirma que el integrante autorizó el descuento por nómina.',
        ]);

        try {
            $order = $placement->place(
                $this->employee,
                $this->lines,
                auth()->user(),
                payrollAuthorized: true,
                installments: $this->installments,
                notes: $this->notes,
                byAdmin: true,
            );
        } catch (OrderRuleViolation $violation) {
            Flux::toast(variant: 'danger', heading: $violation->heading, text: $violation->getMessage());

            return;
        }

        Flux::toast(variant: 'success', heading: 'Pedido creado', text: "Pedido {$order->order_number} pendiente de aprobación.");
        $this->redirectRoute('orders.view', $order->id, navigate: true);
    }

    #[Computed]
    public function employee(): ?Employee
    {
        return $this->employeeId ? Employee::with(['company', 'user.category', 'category'])->find($this->employeeId) : null;
    }

    #[Computed]
    public function remainingLimit(): ?float
    {
        return $this->employee ? app(OrderPlacement::class)->remainingLimit($this->employee) : null;
    }

    #[Computed]
    public function hasOpenOrder(): bool
    {
        return $this->employee ? app(OrderPlacement::class)->hasOpenOrder($this->employee) : false;
    }

    #[Computed]
    public function lineProducts()
    {
        return Product::with('media')->whereIn('id', array_keys($this->lines))->get()->keyBy('id');
    }

    #[Computed]
    public function total(): float
    {
        $total = 0;

        foreach ($this->lines as $productId => $quantity) {
            $total += ($this->lineProducts->get($productId)?->finalPrice() ?? 0) * $quantity;
        }

        return round($total, 2);
    }

    public function with(): array
    {
        return [
            'employees' => Employee::where('active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'searchResults' => strlen($this->productSearch) >= 2
                ? Product::available()
                    ->where(fn ($query) => $query->where('name', 'like', "%{$this->productSearch}%")->orWhere('code', 'like', "%{$this->productSearch}%")->orWhere('barcode', $this->productSearch))
                    ->orderBy('name')
                    ->limit(8)
                    ->get()
                : collect(),
            'maxInstallments' => max(1, StoreConfig::getCurrentConfig()->max_installments),
            'storeIsOpen' => StoreConfig::isStoreOpen(),
        ];
    }
}; ?>

<div class="max-w-5xl">
    <div class="mb-6">
        <flux:breadcrumbs class="mb-2">
            <flux:breadcrumbs.item :href="route('orders.index')" wire:navigate>Pedidos</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>Nuevo</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <flux:heading size="xl" level="1">Nuevo pedido a nombre de un integrante</flux:heading>
        <flux:text class="mt-1">Se aplican las mismas reglas de la tienda: límite de compra, existencia, topes por producto y un pedido pendiente a la vez.</flux:text>
    </div>

    @unless($storeIsOpen)
        <flux:callout variant="warning" icon="lock-closed" class="mb-6" heading="La tienda está cerrada" text="Como administrador puedes crear el pedido igualmente." />
    @endunless

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <flux:card class="space-y-4">
                <flux:select wire:model.live="employeeId" label="Integrante" variant="listbox" searchable placeholder="Busca por nombre o código">
                    @foreach($employees as $employee)
                        <flux:select.option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->code }}</flux:select.option>
                    @endforeach
                </flux:select>

                @if($this->employee)
                    <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                        <span>{{ $this->employee->company?->name }} · {{ $this->employee->department }}</span>
                        <span>Disponible: <strong>{{ $this->remainingLimit === null ? 'sin límite' : 'RD$ '.number_format($this->remainingLimit, 2) }}</strong></span>
                    </div>
                    @if($this->hasOpenOrder)
                        <flux:callout variant="warning" icon="clock" heading="Este integrante ya tiene un pedido pendiente." text="Apruébalo, recházalo o cancélalo antes de crear otro." />
                    @endif
                @endif
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg">Productos</flux:heading>

                <div class="relative">
                    <flux:input wire:model.live.debounce.250ms="productSearch" icon="magnifying-glass" placeholder="Busca por nombre, código o escanea el código de barras" autocomplete="off" />
                    @if($searchResults->isNotEmpty())
                        <div class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                            @foreach($searchResults as $result)
                                <button type="button" wire:click="addProduct({{ $result->id }})" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-start text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                    <span>
                                        {{ $result->name }}
                                        <span class="block text-xs text-zinc-500">{{ $result->code }}{{ $result->track_inventory ? ' · Existencia '.$result->stock : '' }}</span>
                                    </span>
                                    <span class="font-medium tabular-nums">RD$ {{ number_format($result->finalPrice(), 2) }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if($lines === [])
                    <p class="py-6 text-center text-sm text-zinc-400">Aún no hay productos.</p>
                @else
                    <div class="divide-y divide-zinc-100 dark:divide-zinc-700">
                        @foreach($lines as $productId => $quantity)
                            @php($lineProduct = $this->lineProducts->get($productId))
                            <div wire:key="line-{{ $productId }}" class="flex items-center gap-3 py-2">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium">{{ $lineProduct?->name }}</p>
                                    <p class="text-xs text-zinc-500">RD$ {{ number_format($lineProduct?->finalPrice() ?? 0, 2) }} c/u</p>
                                </div>
                                <flux:input type="number" min="0" value="{{ $quantity }}" wire:change="setQuantity({{ $productId }}, $event.target.value)" class="w-20" aria-label="Cantidad" />
                                <span class="w-28 text-end font-medium tabular-nums">RD$ {{ number_format(($lineProduct?->finalPrice() ?? 0) * $quantity, 2) }}</span>
                                <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="setQuantity({{ $productId }}, 0)" aria-label="Quitar" />
                            </div>
                        @endforeach
                    </div>
                @endif
            </flux:card>
        </div>

        <div>
            <flux:card class="space-y-4 lg:sticky lg:top-6">
                <flux:heading size="lg">Resumen</flux:heading>
                <div class="flex items-baseline justify-between">
                    <span class="text-zinc-500">Total (ITBIS incluido)</span>
                    <span class="text-2xl font-semibold tabular-nums">RD$ {{ number_format($this->total, 2) }}</span>
                </div>
                @if($this->remainingLimit !== null && $this->total > $this->remainingLimit)
                    <flux:text class="text-red-600">Supera el límite disponible del integrante.</flux:text>
                @endif

                <flux:select wire:model.live="installments" label="Cuotas de nómina">
                    @foreach(range(1, $maxInstallments) as $option)
                        <flux:select.option value="{{ $option }}">{{ $option === 1 ? 'Un solo descuento' : "{$option} cuotas" }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:textarea wire:model="notes" label="Notas" rows="2" />

                <flux:field variant="inline">
                    <flux:checkbox wire:model="payrollAuthorized" />
                    <flux:label class="leading-snug!">El integrante autorizó el descuento por nómina de este pedido.</flux:label>
                    <flux:error name="payrollAuthorized" />
                </flux:field>
                <flux:error name="employeeId" />

                <flux:button type="submit" variant="primary" class="w-full" icon="check" :disabled="$lines === []">Crear pedido</flux:button>
            </flux:card>
        </div>
    </form>
</div>
