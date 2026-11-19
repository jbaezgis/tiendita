<?php

use App\Models\Order;
use App\Models\OrderEvent;
use App\Services\Orders\OrderPlacement;
use Barryvdh\DomPDF\Facade\Pdf;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Detalle de un pedido: revisión y aprobación (con ajuste de cantidades), preparación, entrega,
 * rechazo, cancelación, historial y notas internas.
 */
new #[Layout('components.layouts.app')] class extends Component {
    public Order $order;

    /** @var array<int, int> item_id => cantidad a aprobar */
    public array $approvedQuantities = [];

    public string $approvalNote = '';

    public string $rejectionReason = '';

    public string $cancellationReason = '';

    public string $invoiceReference = '';

    public string $adminNote = '';

    public function mount(int $id): void
    {
        $this->order = Order::findOrFail($id);
        $this->invoiceReference = (string) $this->order->invoice_reference;
    }

    public function openApproval(): void
    {
        $this->approvedQuantities = $this->order->items
            ->mapWithKeys(fn ($item) => [$item->id => min($item->quantity, $item->product?->track_inventory ? max(0, $item->product->stock) : $item->quantity)])
            ->all();
        $this->approvalNote = '';
        Flux::modal('approve-order')->show();
    }

    public function approve(): void
    {
        $this->validate([
            'approvedQuantities.*' => 'required|integer|min:0',
            'approvalNote' => 'nullable|string|max:500',
        ]);

        if (array_sum($this->approvedQuantities) === 0) {
            $this->addError('approvedQuantities', 'Aprueba al menos una unidad o rechaza el pedido.');

            return;
        }

        $this->run(fn () => $this->order->approve(auth()->user(), $this->approvedQuantities, $this->approvalNote ?: null), 'Pedido aprobado.');
        Flux::modal('approve-order')->close();
    }

    public function reject(): void
    {
        $this->validate(['rejectionReason' => 'required|string|min:5|max:500'], [
            'rejectionReason.required' => 'Indica el motivo; el integrante lo verá en Mis Pedidos.',
            'rejectionReason.min' => 'Describe un poco más el motivo.',
        ]);

        $this->run(fn () => $this->order->reject(auth()->user(), $this->rejectionReason), 'Pedido rechazado.');
        Flux::modal('reject-order')->close();
    }

    public function markReady(): void
    {
        $this->run(fn () => $this->order->markReady(auth()->user()), 'Pedido listo para entregar.');
    }

    public function deliver(): void
    {
        $this->validate(['invoiceReference' => 'nullable|string|max:50']);

        $this->run(fn () => $this->order->deliver(auth()->user(), $this->invoiceReference ?: null), 'Pedido entregado.');
        Flux::modal('deliver-order')->close();
    }

    public function cancel(): void
    {
        $this->validate(['cancellationReason' => 'required|string|min:5|max:500'], [
            'cancellationReason.required' => 'Indica el motivo de la cancelación.',
        ]);

        $this->run(fn () => $this->order->cancel(auth()->user(), $this->cancellationReason), 'Pedido cancelado.');
        Flux::modal('cancel-order')->close();
    }

    public function saveInvoiceReference(): void
    {
        $this->validate(['invoiceReference' => 'nullable|string|max:50']);
        $this->order->update(['invoice_reference' => $this->invoiceReference ?: null]);
        Flux::toast(variant: 'success', text: 'Referencia de factura guardada.');
    }

    public function addNote(): void
    {
        $this->validate(['adminNote' => 'required|string|max:1000']);
        $this->order->recordEvent('note', auth()->user(), $this->adminNote);
        $this->adminNote = '';
    }

    private function run(callable $action, string $message): void
    {
        try {
            $action();
            Flux::toast(variant: 'success', text: $message);
        } catch (InvalidArgumentException $exception) {
            Flux::toast(variant: 'danger', heading: 'No se pudo actualizar', text: $exception->getMessage());
        }

        $this->order->refresh();
    }

    public function exportPdf()
    {
        $order = $this->order->load(['employee.company', 'items.product']);
        $logoPath = public_path('images/logo-tiendita.png');
        $logoBase64 = file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;

        $pdf = Pdf::loadView('pdf.order', compact('order', 'logoBase64'));

        return response()->streamDownload(fn () => print ($pdf->output()), "pedido-{$order->order_number}.pdf", ['Content-Type' => 'application/pdf']);
    }

    public function with(): array
    {
        $this->order->load(['employee.company', 'employee.category', 'items.product.media', 'events.user', 'approver', 'rejector', 'deliverer', 'creator']);

        $employee = $this->order->employee;

        return [
            'statusOptions' => Order::getStatusOptions(),
            'eventTypes' => OrderEvent::types(),
            'purchaseLimit' => $employee ? app(OrderPlacement::class)->purchaseCategory($employee)?->purchase_limit : null,
            'employeeStats' => $employee ? [
                'orders' => $employee->orders()->sold()->count(),
                'spent' => (float) $employee->orders()->sold()->sum('total'),
            ] : null,
        ];
    }
}; ?>

<div class="max-w-6xl">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:breadcrumbs class="mb-2">
                <flux:breadcrumbs.item :href="route('orders.index')" wire:navigate>Pedidos</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $order->order_number }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading size="xl" level="1">Pedido {{ $order->order_number }}</flux:heading>
                <flux:badge :color="$order->getStatusColor()">{{ $order->getStatusText() }}</flux:badge>
            </div>
            <flux:text class="mt-1">
                Creado el {{ $order->created_at->format('d/m/Y \a \l\a\s h:i A') }}
                @if($order->creator && $order->creator->id !== $order->employee?->user?->id)
                    por {{ $order->creator->name }}
                @endif
            </flux:text>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button icon="document-arrow-down" wire:click="exportPdf">PDF</flux:button>

            @if($order->canBeCancelled())
                <flux:modal.trigger name="cancel-order">
                    <flux:button variant="ghost" icon="no-symbol">Cancelar</flux:button>
                </flux:modal.trigger>
            @endif

            @if($order->canBeRejected())
                <flux:modal.trigger name="reject-order">
                    <flux:button variant="danger" icon="x-mark">Rechazar</flux:button>
                </flux:modal.trigger>
            @endif

            @if($order->canBeApproved())
                <flux:button variant="primary" icon="check" wire:click="openApproval">Revisar y aprobar</flux:button>
            @elseif($order->canBeMarkedReady())
                <flux:button variant="primary" icon="archive-box" wire:click="markReady">Marcar listo para entregar</flux:button>
            @endif

            @if($order->canBeDelivered())
                <flux:modal.trigger name="deliver-order">
                    <flux:button :variant="$order->status === 'ready' ? 'primary' : 'filled'" icon="truck">Entregar</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    </div>

    @if($order->status === 'rejected')
        <flux:callout variant="danger" icon="x-circle" class="mb-6" heading="Rechazado por {{ $order->rejector?->name ?? 'un administrador' }}" :text="$order->rejection_reason" />
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Productos --}}
            <flux:card class="p-0">
                <div class="px-5 pt-4 pb-2">
                    <flux:heading size="lg">Productos</flux:heading>
                </div>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column class="ps-5!">Producto</flux:table.column>
                        <flux:table.column align="end">Cantidad</flux:table.column>
                        <flux:table.column align="end">Precio</flux:table.column>
                        <flux:table.column align="end">ITBIS</flux:table.column>
                        <flux:table.column align="end" class="pe-5!">Subtotal</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach($order->items as $item)
                            @php($isCancelledLine = $item->status === 'cancelled' && ! in_array($order->status, ['rejected', 'cancelled']))
                            <flux:table.row :key="$item->id" :class="$isCancelledLine ? 'opacity-50' : ''">
                                <flux:table.cell class="ps-5!">
                                    <div class="flex items-center gap-3">
                                        <span class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg border border-zinc-200 bg-white">
                                            @if($thumb = $item->product?->mainImageUrl('thumb'))
                                                <img src="{{ $thumb }}" alt="" class="size-full object-contain" onerror="this.remove()">
                                            @else
                                                <flux:icon.photo class="size-4 text-zinc-300" />
                                            @endif
                                        </span>
                                        <span>
                                            <span @class(['block font-medium', 'line-through' => $isCancelledLine])>{{ $item->displayName() }}</span>
                                            <span class="text-xs text-zinc-500">
                                                {{ $item->product?->code }}
                                                @if($item->product?->track_inventory && $order->status === 'pending')
                                                    · Existencia: {{ $item->product->stock }}
                                                @endif
                                            </span>
                                        </span>
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">
                                    {{ $item->effectiveQuantity() }}
                                    @if($item->approved_quantity !== null && $item->approved_quantity !== $item->quantity)
                                        <span class="block text-xs text-amber-600">pidió {{ $item->quantity }}</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">RD$ {{ number_format($item->price, 2) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums text-zinc-500">
                                    {{ number_format($item->tax_amount, 2) }}
                                    <span class="block text-xs">{{ $item->tax_type?->label() }}</span>
                                </flux:table.cell>
                                <flux:table.cell align="end" class="pe-5! font-medium tabular-nums">RD$ {{ number_format($item->subtotal, 2) }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>

                <dl class="ms-auto max-w-xs space-y-1 px-5 py-4 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500">Subtotal (base)</dt><dd class="tabular-nums">RD$ {{ number_format($order->subtotal, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">ITBIS</dt><dd class="tabular-nums">RD$ {{ number_format($order->tax_total, 2) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-2 text-base font-semibold dark:border-zinc-700"><dt>Total</dt><dd class="tabular-nums">RD$ {{ number_format($order->total, 2) }}</dd></div>
                    @if($order->cost_total !== null)
                        <div class="flex justify-between text-xs text-zinc-500">
                            <dt>Costo · margen</dt>
                            <dd class="tabular-nums">
                                RD$ {{ number_format($order->cost_total, 2) }} ·
                                {{ (float) $order->subtotal > 0 ? round(((float) $order->subtotal - (float) $order->cost_total) / (float) $order->subtotal * 100, 1) : 0 }}%
                            </dd>
                        </div>
                    @endif
                </dl>
            </flux:card>

            @if($order->notes)
                <flux:callout icon="chat-bubble-left" heading="Notas del integrante" :text="$order->notes" />
            @endif

            {{-- Historial --}}
            <flux:card class="space-y-5">
                <flux:heading size="lg">Historial</flux:heading>

                <flux:timeline>
                    @foreach($order->events as $event)
                        @php($meta = $event->meta())
                        <flux:timeline.item status="complete">
                            <flux:timeline.indicator :color="$meta['color'] === 'zinc' ? null : $meta['color']">
                                <flux:icon :icon="$meta['icon']" variant="micro" />
                            </flux:timeline.indicator>
                            <flux:timeline.content>
                                <flux:heading>{{ $meta['label'] }}</flux:heading>
                                <flux:text size="sm">{{ $event->user?->name ?? 'Sistema' }} · {{ $event->created_at?->format('d/m/Y h:i A') }}</flux:text>
                                @if($event->note)
                                    <flux:text class="mt-1 text-zinc-700 dark:text-zinc-300">{{ $event->note }}</flux:text>
                                @endif
                            </flux:timeline.content>
                        </flux:timeline.item>
                    @endforeach
                </flux:timeline>

                <form wire:submit="addNote" class="flex gap-2">
                    <flux:input wire:model="adminNote" placeholder="Agregar una nota interna al historial" class="flex-1" />
                    <flux:button type="submit" icon="plus">Nota</flux:button>
                </form>
            </flux:card>
        </div>

        <div class="space-y-6">
            {{-- Integrante --}}
            <flux:card class="space-y-3">
                <flux:heading size="lg">Integrante</flux:heading>
                <div class="flex items-center gap-3">
                    <flux:avatar :initials="\Illuminate\Support\Str::of($order->employee?->name)->explode(' ')->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('')" />
                    <div>
                        <p class="font-medium">{{ $order->employee?->name }}</p>
                        <p class="text-xs text-zinc-500">{{ $order->employee?->position }}</p>
                    </div>
                </div>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-zinc-500">Código</dt><dd>{{ $order->employee?->code }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-zinc-500">Cédula</dt><dd>{{ $order->employee?->cedula }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-zinc-500">Empresa</dt><dd class="text-end">{{ $order->employee?->company?->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-zinc-500">Departamento</dt><dd class="text-end">{{ $order->employee?->department }}</dd></div>
                    @if($purchaseLimit)
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500">Límite de compra</dt>
                            <dd @class(['font-medium', 'text-red-600' => (float) $order->total > (float) $purchaseLimit])>RD$ {{ number_format($purchaseLimit, 2) }}</dd>
                        </div>
                    @endif
                    @if($employeeStats)
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">Compras históricas</dt><dd>{{ $employeeStats['orders'] }} · RD$ {{ number_format($employeeStats['spent'], 0) }}</dd></div>
                    @endif
                </dl>
            </flux:card>

            {{-- Pago --}}
            <flux:card class="space-y-3">
                <flux:heading size="lg">Pago por nómina</flux:heading>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-zinc-500">Cuotas</dt>
                        <dd>{{ $order->installments }} × RD$ {{ number_format($order->installmentAmount(), 2) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-zinc-500">Autorización</dt>
                        <dd>{{ $order->payroll_authorized_at?->format('d/m/Y h:i A') ?? 'No registrada' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-zinc-500">Enviado a nómina</dt>
                        <dd>{{ $order->payroll_reported_at?->format('d/m/Y') ?? 'Pendiente' }}</dd>
                    </div>
                </dl>

                <form wire:submit="saveInvoiceReference" class="space-y-2">
                    <flux:input wire:model="invoiceReference" label="Factura o NCF del ERP" placeholder="B0200000123" />
                    <flux:button type="submit" size="sm">Guardar referencia</flux:button>
                </form>
            </flux:card>
        </div>
    </div>

    {{-- Aprobar --}}
    <flux:modal name="approve-order" class="w-full max-w-2xl">
        <form wire:submit="approve" class="space-y-5">
            <div>
                <flux:heading size="lg">Aprobar pedido {{ $order->order_number }}</flux:heading>
                <flux:text class="mt-1">Puedes aprobar menos unidades si no hay existencia suficiente. Las líneas en 0 se cancelan y el total se recalcula.</flux:text>
            </div>

            <div class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach($order->items as $item)
                    <div wire:key="approve-{{ $item->id }}" class="flex items-center justify-between gap-4 px-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ $item->displayName() }}</p>
                            <p class="text-xs text-zinc-500">
                                Pidió {{ $item->quantity }} · RD$ {{ number_format($item->price, 2) }} c/u
                                @if($item->product?->track_inventory)
                                    · <span @class(['text-red-600 font-medium' => $item->product->stock < $item->quantity])>Existencia {{ $item->product->stock }}</span>
                                @endif
                            </p>
                        </div>
                        <flux:input type="number" min="0" :max="$item->quantity" wire:model="approvedQuantities.{{ $item->id }}" class="w-24" aria-label="Cantidad a aprobar de {{ $item->displayName() }}" />
                    </div>
                @endforeach
            </div>
            <flux:error name="approvedQuantities" />

            <flux:input wire:model="approvalNote" label="Nota para el historial" placeholder="Opcional" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check">Aprobar</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Rechazar --}}
    <flux:modal name="reject-order" class="w-full max-w-md">
        <form wire:submit="reject" class="space-y-5">
            <flux:heading size="lg">Rechazar pedido</flux:heading>
            <flux:textarea wire:model="rejectionReason" label="Motivo" description="El integrante lo verá en Mis Pedidos." rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Rechazar pedido</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Cancelar --}}
    <flux:modal name="cancel-order" class="w-full max-w-md">
        <form wire:submit="cancel" class="space-y-5">
            <div>
                <flux:heading size="lg">Cancelar pedido</flux:heading>
                @if(in_array($order->status, ['approved', 'ready']))
                    <flux:text class="mt-1">Las unidades aprobadas vuelven al inventario.</flux:text>
                @endif
            </div>
            <flux:textarea wire:model="cancellationReason" label="Motivo" rows="2" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Cancelar pedido</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Entregar --}}
    <flux:modal name="deliver-order" class="w-full max-w-sm">
        <form wire:submit="deliver" class="space-y-5">
            <div>
                <flux:heading size="lg">Entregar pedido</flux:heading>
                <flux:text class="mt-1">Confirma que {{ $order->employee?->name }} recibió su pedido.</flux:text>
            </div>
            <flux:input wire:model="invoiceReference" label="Factura o NCF del ERP" placeholder="Opcional" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="truck">Confirmar entrega</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
