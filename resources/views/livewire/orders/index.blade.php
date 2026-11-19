<?php

use App\Exports\OrdersExport;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Gestión de pedidos: tablero por estado para el día a día y lista con filtros, acciones
 * masivas, exportación y lista de preparación para el almacén.
 */
new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    private const SORTABLE = ['order_number', 'created_at', 'total'];

    #[Url(except: 'board')]
    public string $view = 'board';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $statusFilter = '';

    #[Url(except: '')]
    public string $companyFilter = '';

    /** @var array{start?: ?string, end?: ?string} */
    public array $dateRange = [];

    public string $sortBy = 'created_at';

    public string $sortDirection = 'desc';

    /** @var list<string> */
    public array $selected = [];

    public ?int $orderToDeliver = null;

    public string $invoiceReference = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'companyFilter', 'dateRange', 'view'], true) || str_starts_with($property, 'dateRange')) {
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

    public function showStatus(string $status): void
    {
        $this->statusFilter = $status;
        $this->view = 'list';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'companyFilter', 'dateRange']);
        $this->resetPage();
    }

    /**
     * @return array{search: string, status: string, company: string, from: ?string, to: ?string}
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'status' => $this->statusFilter,
            'company' => $this->companyFilter,
            'from' => $this->dateRange['start'] ?? null,
            'to' => $this->dateRange['end'] ?? null,
        ];
    }

    public function approve(Order $order): void
    {
        $this->runTransition(fn () => $order->approve(auth()->user()), "Pedido {$order->order_number} aprobado.");
    }

    public function markReady(Order $order): void
    {
        $this->runTransition(fn () => $order->markReady(auth()->user()), "Pedido {$order->order_number} listo para entregar.");
    }

    public function openDeliver(int $orderId): void
    {
        $this->orderToDeliver = $orderId;
        $this->invoiceReference = (string) Order::find($orderId)?->invoice_reference;
        Flux::modal('deliver-order')->show();
    }

    public function deliver(): void
    {
        $this->validate(['invoiceReference' => 'nullable|string|max:50']);
        $order = Order::findOrFail($this->orderToDeliver);

        $this->runTransition(fn () => $order->deliver(auth()->user(), $this->invoiceReference ?: null), "Pedido {$order->order_number} entregado.");
        Flux::modal('deliver-order')->close();
    }

    /**
     * @param  'approve'|'ready'|'deliver'  $action
     */
    public function bulk(string $action): void
    {
        $orders = Order::whereIn('id', $this->selected)->get();
        $done = 0;
        $failed = [];

        foreach ($orders as $order) {
            try {
                match ($action) {
                    'approve' => $order->approve(auth()->user()),
                    'ready' => $order->markReady(auth()->user()),
                    'deliver' => $order->deliver(auth()->user()),
                };
                $done++;
            } catch (InvalidArgumentException $exception) {
                $failed[] = "{$order->order_number}: {$exception->getMessage()}";
            }
        }

        $this->selected = [];
        unset($this->board, $this->summary);

        Flux::toast(
            variant: $failed === [] ? 'success' : 'warning',
            heading: "{$done} pedidos actualizados",
            text: $failed === [] ? null : implode(' ', array_slice($failed, 0, 3)),
        );
    }

    private function runTransition(callable $action, string $message): void
    {
        try {
            $action();
            Flux::toast(variant: 'success', text: $message);
        } catch (InvalidArgumentException $exception) {
            Flux::toast(variant: 'danger', heading: 'No se pudo actualizar', text: $exception->getMessage());
        }

        unset($this->board, $this->summary);
    }

    public function export()
    {
        return Excel::download(new OrdersExport($this->filters()), 'pedidos-'.now()->format('Y-m-d').'.xlsx');
    }

    #[Computed]
    public function orders()
    {
        return Order::query()
            ->with(['employee:id,name,code,department,company_id', 'employee.company:id,name'])
            ->withCount('items')
            ->filtered($this->filters())
            ->orderBy(in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'created_at', $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->paginate(25);
    }

    /**
     * Pedidos abiertos agrupados por estado para el tablero (los más antiguos primero).
     */
    #[Computed]
    public function board()
    {
        return Order::query()
            ->with(['employee:id,name,department'])
            ->withCount('items')
            ->filtered([...$this->filters(), 'status' => null])
            ->whereIn('status', ['pending', 'approved', 'ready'])
            ->oldest()
            ->get()
            ->groupBy('status');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        $counts = Order::whereIn('status', ['pending', 'approved', 'ready'])
            ->selectRaw('status, count(*) as total, sum(total) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return [
            'pending' => (int) ($counts['pending']->total ?? 0),
            'approved' => (int) ($counts['approved']->total ?? 0),
            'ready' => (int) ($counts['ready']->total ?? 0),
            'deliveredThisMonth' => (float) Order::where('status', 'delivered')->where('delivered_at', '>=', now()->startOfMonth())->sum('total'),
            'oldestPending' => Order::where('status', 'pending')->min('created_at'),
        ];
    }

    /**
     * Lista de preparación: unidades por producto de los pedidos aprobados (por preparar).
     */
    #[Computed]
    public function pickingList()
    {
        return OrderItem::query()
            ->whereHas('order', fn ($order) => $order->where('status', 'approved'))
            ->where('status', '!=', 'cancelled')
            ->with('product:id,code,name,presentation')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($items) => [
                'product' => $items->first()->product,
                'name' => $items->first()->displayName(),
                'quantity' => $items->sum(fn ($item) => $item->effectiveQuantity()),
                'orders' => $items->pluck('order_id')->unique()->count(),
            ])
            ->sortBy('name')
            ->values();
    }

    public function with(): array
    {
        return [
            'statusOptions' => Order::getStatusOptions(),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ];
    }
}; ?>

<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Pedidos</flux:heading>
            <flux:text class="mt-1">
                @if($this->summary['oldestPending'])
                    El pedido pendiente más antiguo tiene {{ \Illuminate\Support\Carbon::parse($this->summary['oldestPending'])->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }} esperando.
                @else
                    No hay pedidos pendientes de aprobar.
                @endif
            </flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:modal.trigger name="picking-list">
                <flux:button icon="clipboard-document-check">Lista de preparación</flux:button>
            </flux:modal.trigger>
            <flux:button icon="arrow-down-tray" wire:click="export">Exportar</flux:button>
            <flux:button :href="route('orders.create')" variant="primary" icon="plus" wire:navigate>Nuevo pedido</flux:button>
        </div>
    </div>

    {{-- Resumen --}}
    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach([
            ['label' => 'Por aprobar', 'value' => $this->summary['pending'], 'status' => 'pending', 'icon' => 'clock'],
            ['label' => 'Por preparar', 'value' => $this->summary['approved'], 'status' => 'approved', 'icon' => 'archive-box'],
            ['label' => 'Listos para entregar', 'value' => $this->summary['ready'], 'status' => 'ready', 'icon' => 'hand-raised'],
        ] as $card)
            <button type="button" wire:click="showStatus('{{ $card['status'] }}')" class="flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 text-start hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:icon :icon="$card['icon']" class="size-6 text-zinc-400" />
                <div>
                    <p class="text-2xl font-semibold tabular-nums">{{ $card['value'] }}</p>
                    <p class="text-xs text-zinc-500">{{ $card['label'] }}</p>
                </div>
            </button>
        @endforeach
        <div class="flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:icon.banknotes class="size-6 text-zinc-400" />
            <div>
                <p class="text-2xl font-semibold tabular-nums">RD$ {{ number_format($this->summary['deliveredThisMonth'], 0) }}</p>
                <p class="text-xs text-zinc-500">Entregado este mes</p>
            </div>
        </div>
    </div>

    {{-- Filtros --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <flux:radio.group wire:model.live="view" variant="segmented" size="sm">
            <flux:radio value="board" icon="view-columns" label="Tablero" />
            <flux:radio value="list" icon="list-bullet" label="Lista" />
        </flux:radio.group>

        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Pedido, integrante, código, cédula o factura" class="min-w-64 flex-1" clearable />

        @if($view === 'list')
            <flux:select wire:model.live="statusFilter" variant="listbox" placeholder="Estado" class="max-w-48" clearable>
                <flux:select.option value="sold">Vendidos (aprobados, listos, entregados)</flux:select.option>
                @foreach($statusOptions as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

        <flux:select wire:model.live="companyFilter" variant="listbox" placeholder="Empresa" class="max-w-48" clearable>
            @foreach($companies as $company)
                <flux:select.option value="{{ $company->id }}">{{ $company->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:date-picker wire:model.live="dateRange" mode="range" with-presets placeholder="Fechas" class="max-w-64" clearable />

        @if($search || $statusFilter || $companyFilter || ! empty($dateRange['start']))
            <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="clearFilters">Limpiar</flux:button>
        @endif
    </div>

    @if($view === 'board')
        {{-- Tablero --}}
        <flux:kanban class="overflow-x-auto pb-4">
            @foreach(['pending' => 'Por aprobar', 'approved' => 'Por preparar', 'ready' => 'Listos para entregar'] as $status => $label)
                @php($orders = $this->board->get($status, collect()))
                <flux:kanban.column class="w-80 shrink-0">
                    <flux:kanban.column.header :heading="$label" :count="$orders->count()" />
                    <flux:kanban.column.cards>
                        @forelse($orders as $order)
                            <flux:kanban.card wire:key="card-{{ $order->id }}">
                                <x-slot name="header">
                                    <flux:badge size="sm" :color="$order->getStatusColor()">{{ $order->order_number }}</flux:badge>
                                    <flux:spacer />
                                    <span class="text-xs text-zinc-400">{{ $order->created_at->diffForHumans(short: true) }}</span>
                                </x-slot>

                                <a href="{{ route('orders.view', $order->id) }}" wire:navigate class="block">
                                    <p class="font-medium text-zinc-900 dark:text-white">{{ $order->employee?->name }}</p>
                                    <p class="text-xs text-zinc-500">{{ $order->employee?->department }}</p>
                                    <p class="mt-2 text-sm">
                                        <span class="font-semibold tabular-nums">RD$ {{ number_format($order->total, 2) }}</span>
                                        <span class="text-zinc-500">· {{ $order->items_count }} {{ $order->items_count === 1 ? 'producto' : 'productos' }}</span>
                                    </p>
                                    @if($order->notes)
                                        <p class="mt-1 line-clamp-2 text-xs text-zinc-500 italic">“{{ $order->notes }}”</p>
                                    @endif
                                </a>

                                <x-slot name="footer">
                                    @if($status === 'pending')
                                        <flux:button size="xs" :href="route('orders.view', $order->id)" wire:navigate>Revisar</flux:button>
                                        <flux:button size="xs" variant="primary" icon="check" wire:click="approve({{ $order->id }})">Aprobar</flux:button>
                                    @elseif($status === 'approved')
                                        <flux:button size="xs" variant="primary" icon="archive-box" wire:click="markReady({{ $order->id }})">Marcar listo</flux:button>
                                    @else
                                        <flux:button size="xs" variant="primary" icon="truck" wire:click="openDeliver({{ $order->id }})">Entregar</flux:button>
                                    @endif
                                </x-slot>
                            </flux:kanban.card>
                        @empty
                            <p class="px-2 py-6 text-center text-sm text-zinc-400">Sin pedidos</p>
                        @endforelse
                    </flux:kanban.column.cards>
                </flux:kanban.column>
            @endforeach
        </flux:kanban>
    @else
        {{-- Lista --}}
        @if($selected !== [])
            <div class="mb-3 flex flex-wrap items-center gap-2 rounded-xl bg-brand-50 px-4 py-2 dark:bg-brand-950">
                <flux:text class="font-medium">{{ count($selected) }} seleccionados</flux:text>
                <flux:spacer />
                <flux:button size="sm" icon="check" wire:click="bulk('approve')">Aprobar</flux:button>
                <flux:button size="sm" icon="archive-box" wire:click="bulk('ready')">Marcar listos</flux:button>
                <flux:button size="sm" icon="truck" wire:click="bulk('deliver')">Entregar</flux:button>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('selected', [])" aria-label="Limpiar selección" />
            </div>
        @endif

        <flux:checkbox.group wire:model.live="selected">
            <flux:table :paginate="$this->orders">
                <flux:table.columns>
                    <flux:table.column class="w-8"><flux:checkbox.all /></flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'order_number'" :direction="$sortDirection" wire:click="sort('order_number')">Pedido</flux:table.column>
                    <flux:table.column>Integrante</flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'created_at'" :direction="$sortDirection" wire:click="sort('created_at')">Fecha</flux:table.column>
                    <flux:table.column align="end">Productos</flux:table.column>
                    <flux:table.column align="end" sortable :sorted="$sortBy === 'total'" :direction="$sortDirection" wire:click="sort('total')">Total</flux:table.column>
                    <flux:table.column>Estado</flux:table.column>
                    <flux:table.column>Factura ERP</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($this->orders as $order)
                        <flux:table.row :key="$order->id">
                            <flux:table.cell><flux:checkbox value="{{ $order->id }}" aria-label="Seleccionar {{ $order->order_number }}" /></flux:table.cell>
                            <flux:table.cell>
                                <a href="{{ route('orders.view', $order->id) }}" wire:navigate class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $order->order_number }}</a>
                            </flux:table.cell>
                            <flux:table.cell>
                                <span class="block font-medium">{{ $order->employee?->name }}</span>
                                <span class="text-xs text-zinc-500">{{ collect([$order->employee?->code, $order->employee?->company?->name])->filter()->implode(' · ') }}</span>
                            </flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap text-zinc-600 dark:text-zinc-400">{{ $order->created_at->format('d/m/Y h:i A') }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $order->items_count }}</flux:table.cell>
                            <flux:table.cell align="end" class="font-medium tabular-nums">RD$ {{ number_format($order->total, 2) }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$order->getStatusColor()">{{ $order->getStatusText() }}</flux:badge></flux:table.cell>
                            <flux:table.cell class="text-zinc-500">{{ $order->invoice_reference ?? '—' }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="8" class="py-12 text-center text-zinc-500">No hay pedidos con estos filtros.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:checkbox.group>
    @endif

    {{-- Entregar --}}
    <flux:modal name="deliver-order" class="w-full max-w-sm">
        <form wire:submit="deliver" class="space-y-5">
            <div>
                <flux:heading size="lg">Entregar pedido</flux:heading>
                <flux:text class="mt-1">Confirma que el integrante recibió su pedido.</flux:text>
            </div>
            <flux:input wire:model="invoiceReference" label="Factura o NCF del ERP" placeholder="Opcional" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="truck">Confirmar entrega</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Lista de preparación --}}
    <flux:modal name="picking-list" class="w-full max-w-2xl">
        <div class="space-y-4" id="picking-list">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <flux:heading size="lg">Lista de preparación</flux:heading>
                    <flux:text>Unidades a separar de los {{ $this->summary['approved'] }} pedidos aprobados · {{ now()->format('d/m/Y h:i A') }}</flux:text>
                </div>
                <flux:button size="sm" icon="printer" x-on:click="window.print()" class="print:hidden">Imprimir</flux:button>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Código</flux:table.column>
                    <flux:table.column>Producto</flux:table.column>
                    <flux:table.column align="end">Pedidos</flux:table.column>
                    <flux:table.column align="end">Unidades</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($this->pickingList as $line)
                        <flux:table.row>
                            <flux:table.cell class="text-zinc-500">{{ $line['product']?->code }}</flux:table.cell>
                            <flux:table.cell>
                                {{ $line['name'] }}
                                @if($line['product']?->presentation)
                                    <span class="block text-xs text-zinc-500">{{ $line['product']->presentation }}</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $line['orders'] }}</flux:table.cell>
                            <flux:table.cell align="end" class="text-base font-semibold tabular-nums">{{ $line['quantity'] }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="py-8 text-center text-zinc-500">No hay pedidos aprobados por preparar.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:modal>
</div>
