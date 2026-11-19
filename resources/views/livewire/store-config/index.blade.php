<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\StoreConfig;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Configuración de la tienda: estado (abierta todo el año, con cierre temporal), reglas de compra
 * y políticas que el integrante acepta al hacer su pedido.
 */
new #[Layout('components.layouts.app')] class extends Component {
    public string $closureMessage = '';

    public ?string $reopenDate = null;

    public ?string $reopenTime = '08:00';

    public string $purchase_limit_period = 'order';

    public string $max_order_amount = '';

    public int $max_installments = 1;

    public string $store_policies = '';

    public string $notes = '';

    public function mount(): void
    {
        $config = StoreConfig::getCurrentConfig();

        $this->purchase_limit_period = $config->purchase_limit_period;
        $this->max_order_amount = $config->max_order_amount !== null ? (string) $config->max_order_amount : '';
        $this->max_installments = $config->max_installments;
        $this->store_policies = (string) $config->store_policies;
        $this->notes = (string) $config->notes;
    }

    public function openCloseModal(): void
    {
        $this->reset(['closureMessage', 'reopenDate']);
        $this->reopenTime = '08:00';
        $this->resetValidation();
        Flux::modal('close-store')->show();
    }

    public function closeStore(): void
    {
        $this->validate([
            'closureMessage' => 'required|string|max:500',
            'reopenDate' => 'nullable|date|after_or_equal:today',
            'reopenTime' => 'nullable|date_format:H:i',
        ], [
            'closureMessage.required' => 'Escribe el mensaje que verán los integrantes.',
            'reopenDate.after_or_equal' => 'La reapertura no puede ser en el pasado.',
        ]);

        $reopensAt = $this->reopenDate
            ? Carbon::parse($this->reopenDate.' '.($this->reopenTime ?: '08:00'))
            : null;

        if ($reopensAt?->isPast()) {
            $this->addError('reopenDate', 'La reapertura no puede ser en el pasado.');

            return;
        }

        StoreConfig::getCurrentConfig()->close($this->closureMessage, $reopensAt, auth()->user());

        Flux::modal('close-store')->close();
        Flux::toast(variant: 'warning', heading: 'Tienda cerrada', text: 'Los integrantes no pueden hacer pedidos nuevos.');
    }

    public function openStore(): void
    {
        StoreConfig::getCurrentConfig()->open(auth()->user());
        Flux::toast(variant: 'success', heading: 'Tienda abierta', text: 'Los integrantes ya pueden hacer pedidos.');
    }

    public function useDefaultPolicies(): void
    {
        $this->store_policies = implode("\n", [
            'Precios en pesos dominicanos (RD$) con ITBIS incluido, cuando aplica.',
            'Los pedidos se pagan por descuento de nómina, en la cantidad de cuotas elegida al hacer el pedido.',
            'Cada pedido queda sujeto a aprobación y a la existencia disponible; si una cantidad se ajusta, se te notificará en Mis Pedidos.',
            'Retira tu pedido cuando aparezca como "Listo para entregar". La factura la emite el área de facturación.',
            'Puedes cancelar tu pedido mientras esté pendiente de aprobación.',
            'Cambios y devoluciones solo por defecto de fábrica o producto vencido, dentro de los 7 días posteriores a la entrega y con el empaque original.',
        ]);
    }

    public function saveRules(): void
    {
        $validated = $this->validate([
            'purchase_limit_period' => 'required|in:'.implode(',', array_keys(StoreConfig::purchaseLimitPeriodOptions())),
            'max_order_amount' => 'nullable|numeric|min:1|max:9999999',
            'max_installments' => 'required|integer|min:1|max:12',
            'store_policies' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:2000',
        ], [
            'max_installments.max' => 'Máximo 12 cuotas.',
        ]);

        StoreConfig::getCurrentConfig()->update([
            ...$validated,
            'max_order_amount' => $this->max_order_amount === '' ? null : $this->max_order_amount,
            'store_policies' => $this->store_policies ?: null,
            'notes' => $this->notes ?: null,
            'updated_by' => auth()->id(),
        ]);

        Flux::toast(variant: 'success', text: 'Configuración guardada.');
    }

    public function with(): array
    {
        $config = StoreConfig::getCurrentConfig()->load('updater');

        return [
            'config' => $config,
            'isOpen' => StoreConfig::isStoreOpen(),
            'periodOptions' => StoreConfig::purchaseLimitPeriodOptions(),
            'salaryCategories' => Category::orderBy('salary_from')->get(),
            'openOrders' => Order::whereIn('status', ['pending', 'approved', 'ready'])->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ];
    }
}; ?>

<div class="max-w-5xl">
    <div class="mb-6">
        <flux:heading size="xl" level="1">Configuración de la tienda</flux:heading>
        <flux:text class="mt-1">La tienda está disponible todo el año. Ciérrala temporalmente solo cuando sea necesario (inventario, cambio de precios, cierre fiscal...).</flux:text>
    </div>

    {{-- Estado --}}
    <flux:card :class="\Illuminate\Support\Arr::toCssClasses(['mb-6 border-2', 'border-green-200 dark:border-green-900' => $isOpen, 'border-amber-300 dark:border-amber-800' => ! $isOpen])">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-4">
                <span @class(['flex size-12 shrink-0 items-center justify-center rounded-full', 'bg-green-100 text-green-700' => $isOpen, 'bg-amber-100 text-amber-700' => ! $isOpen])>
                    <flux:icon :icon="$isOpen ? 'building-storefront' : 'lock-closed'" class="size-6" />
                </span>
                <div>
                    <flux:heading size="lg">{{ $isOpen ? 'Tienda abierta' : 'Tienda cerrada temporalmente' }}</flux:heading>
                    @if($isOpen)
                        <flux:text>Los integrantes pueden hacer pedidos.</flux:text>
                    @else
                        <flux:text>“{{ $config->closure_message ?: 'Sin mensaje' }}”</flux:text>
                        <flux:text size="sm" class="mt-1">
                            {{ $config->reopens_at ? 'Reabre automáticamente el '.$config->reopens_at->format('d/m/Y \a \l\a\s h:i A').'.' : 'Sin fecha de reapertura: ábrela manualmente.' }}
                        </flux:text>
                    @endif
                    @if($config->updater)
                        <flux:text size="sm" class="mt-1 text-zinc-400">Último cambio: {{ $config->updater->name }}, {{ $config->updated_at->diffForHumans() }}</flux:text>
                    @endif
                </div>
            </div>

            @if($isOpen)
                <flux:button icon="lock-closed" wire:click="openCloseModal">Cerrar temporalmente</flux:button>
            @else
                <flux:button variant="primary" icon="lock-open" wire:click="openStore">Abrir ahora</flux:button>
            @endif
        </div>

        @if($openOrders->isNotEmpty())
            <flux:separator variant="subtle" class="my-4" />
            <div class="flex flex-wrap gap-4 text-sm">
                @foreach(['pending' => 'Pendientes de aprobar', 'approved' => 'Aprobados por preparar', 'ready' => 'Listos para entregar'] as $status => $label)
                    @if($openOrders->has($status))
                        <a href="{{ route('orders.index', ['statusFilter' => $status]) }}" wire:navigate class="flex items-center gap-2 hover:underline">
                            <flux:badge size="sm" :color="\App\Models\Order::statusColor($status)">{{ $openOrders[$status] }}</flux:badge>
                            {{ $label }}
                        </a>
                    @endif
                @endforeach
            </div>
        @endif
    </flux:card>

    <form wire:submit="saveRules" class="grid gap-6 lg:grid-cols-5">
        <div class="space-y-6 lg:col-span-3">
            <flux:card class="space-y-5">
                <div>
                    <flux:heading size="lg">Reglas de compra</flux:heading>
                    <flux:text>Se validan en la tienda y también cuando el admin crea un pedido.</flux:text>
                </div>

                <flux:radio.group wire:model="purchase_limit_period" label="Límite de compra de la categoría salarial">
                    @foreach($periodOptions as $value => $label)
                        <flux:radio value="{{ $value }}" label="{{ $label }}" />
                    @endforeach
                </flux:radio.group>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="max_order_amount" type="number" step="0.01" min="1" icon="currency-dollar" label="Monto máximo por pedido" placeholder="Sin máximo" description:trailing="Aplica a todos, además del límite de su categoría" />
                    <flux:select wire:model="max_installments" label="Cuotas de descuento por nómina" description:trailing="El integrante elige al hacer su pedido">
                        @foreach(range(1, 12) as $option)
                            <flux:select.option value="{{ $option }}">{{ $option === 1 ? 'Un solo descuento' : "Hasta {$option} cuotas" }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </flux:card>

            <flux:card class="space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:heading size="lg">Políticas de la tienda</flux:heading>
                        <flux:text>El integrante las ve al confirmar su pedido. Incluye condiciones de pago, entrega y devoluciones.</flux:text>
                    </div>
                    <flux:button size="sm" variant="ghost" icon="sparkles" wire:click="useDefaultPolicies">Usar modelo</flux:button>
                </div>
                <flux:textarea wire:model="store_policies" rows="8" placeholder="Una política por línea" />
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg">Notas internas</flux:heading>
                <flux:textarea wire:model="notes" rows="3" placeholder="Solo las ven los administradores" />
            </flux:card>

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" icon="check">Guardar configuración</flux:button>
            </div>
        </div>

        <div class="lg:col-span-2">
            <flux:card>
                <div class="mb-3 flex items-center justify-between">
                    <flux:heading size="lg">Límites por categoría</flux:heading>
                    <flux:button size="sm" variant="ghost" :href="route('categories.index')" wire:navigate icon-trailing="arrow-right">Editar</flux:button>
                </div>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Salario</flux:table.column>
                        <flux:table.column align="end">Límite</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach($salaryCategories as $category)
                            <flux:table.row :key="$category->id">
                                <flux:table.cell class="text-xs">
                                    RD$ {{ number_format($category->salary_from) }} – {{ number_format($category->salary_to) }}
                                </flux:table.cell>
                                <flux:table.cell align="end" class="font-medium tabular-nums">RD$ {{ number_format($category->purchase_limit, 2) }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card>
        </div>
    </form>

    <flux:modal name="close-store" class="w-full max-w-md">
        <form wire:submit="closeStore" class="space-y-5">
            <div>
                <flux:heading size="lg">Cerrar la tienda temporalmente</flux:heading>
                <flux:text class="mt-1">Los integrantes podrán ver sus pedidos, pero no crear nuevos. Los pedidos ya hechos siguen su curso.</flux:text>
            </div>

            <flux:textarea wire:model="closureMessage" label="Mensaje para los integrantes" rows="2" placeholder="Estamos haciendo inventario." required />

            <div class="grid grid-cols-[1fr_auto] gap-3">
                <flux:date-picker wire:model="reopenDate" label="Reabrir automáticamente el" placeholder="Opcional" clearable :min="now()->format('Y-m-d')" />
                <flux:time-picker wire:model="reopenTime" label="Hora" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger" icon="lock-closed">Cerrar tienda</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
