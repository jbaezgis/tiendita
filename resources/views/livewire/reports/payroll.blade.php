<?php

use App\Exports\PayrollExport;
use App\Models\Company;
use App\Services\Reports\PayrollReport;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Descuentos por nómina de los pedidos entregados en el período, para enviar a Nómina.
 * Al marcarlos como enviados no vuelven a salir en el siguiente corte.
 */
new #[Layout('components.layouts.app')] class extends Component {
    /** @var array{start?: ?string, end?: ?string} */
    public array $range = [];

    public string $companyFilter = '';

    public bool $includeReported = false;

    public function mount(): void
    {
        $this->range = ['start' => now()->startOfMonth()->format('Y-m-d'), 'end' => now()->format('Y-m-d')];
    }

    #[Computed]
    public function report(): PayrollReport
    {
        return new PayrollReport(
            Carbon::parse($this->range['start'] ?? now()->startOfMonth())->startOfDay(),
            Carbon::parse($this->range['end'] ?? now())->endOfDay(),
            $this->includeReported,
            $this->companyFilter ?: null,
        );
    }

    public function export()
    {
        return Excel::download(new PayrollExport($this->report), 'descuentos-nomina-'.$this->report->from->format('Y-m-d').'-a-'.$this->report->to->format('Y-m-d').'.xlsx');
    }

    public function markAsReported(): void
    {
        $count = $this->report->markAsReported(auth()->user());

        Flux::modal('confirm-reported')->close();
        Flux::toast(variant: 'success', heading: 'Enviado a nómina', text: "{$count} pedidos marcados. No volverán a salir en el próximo corte.");
    }

    public function with(): array
    {
        $rows = $this->report->rows();

        return [
            'rows' => $rows,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'pendingCount' => $rows->reject(fn ($row) => $row['reported'])->sum('orders'),
            'totals' => [
                'employees' => $rows->count(),
                'total' => $rows->sum('total'),
                'installment' => $rows->sum('installment'),
            ],
        ];
    }
}; ?>

<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Descuentos por nómina</flux:heading>
            <flux:text class="mt-1">Pedidos entregados en el período, agrupados por integrante, con el monto de cada cuota.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-down-tray" wire:click="export">Exportar para Nómina</flux:button>
            @if($pendingCount > 0)
                <flux:modal.trigger name="confirm-reported">
                    <flux:button variant="primary" icon="check-badge">Marcar como enviados</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <flux:date-picker wire:model.live="range" mode="range" with-presets class="w-72" />
        <flux:select wire:model.live="companyFilter" variant="listbox" placeholder="Todas las empresas" class="max-w-56" clearable>
            @foreach($companies as $company)
                <flux:select.option value="{{ $company->id }}">{{ $company->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:switch wire:model.live="includeReported" label="Incluir los ya enviados" align="left" />
    </div>

    <div class="mb-4 grid grid-cols-3 gap-3">
        <flux:card><flux:text>Integrantes</flux:text><p class="mt-1 text-xl font-semibold tabular-nums">{{ $totals['employees'] }}</p></flux:card>
        <flux:card><flux:text>Total de pedidos</flux:text><p class="mt-1 text-xl font-semibold tabular-nums">RD$ {{ number_format($totals['total'], 2) }}</p></flux:card>
        <flux:card><flux:text>A descontar este corte</flux:text><p class="mt-1 text-xl font-semibold tabular-nums">RD$ {{ number_format($totals['installment'], 2) }}</p></flux:card>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Integrante</flux:table.column>
            <flux:table.column>Empresa</flux:table.column>
            <flux:table.column>Pedidos</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
            <flux:table.column align="end">Cuotas</flux:table.column>
            <flux:table.column align="end">Por cuota</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse($rows as $row)
                <flux:table.row>
                    <flux:table.cell>
                        <span class="block font-medium">{{ $row['employee']?->name }}</span>
                        <span class="text-xs text-zinc-500">{{ $row['employee']?->code }} · {{ $row['employee']?->cedula }}</span>
                    </flux:table.cell>
                    <flux:table.cell class="text-zinc-600 dark:text-zinc-400">{{ $row['employee']?->company?->name }}</flux:table.cell>
                    <flux:table.cell class="max-w-56 truncate text-xs text-zinc-500">{{ $row['order_numbers'] }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">RD$ {{ number_format($row['total'], 2) }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $row['installments'] }}</flux:table.cell>
                    <flux:table.cell align="end" class="font-semibold tabular-nums">RD$ {{ number_format($row['installment'], 2) }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$row['reported'] ? 'zinc' : 'amber'" :icon="$row['reported'] ? 'check' : 'clock'">{{ $row['reported'] ? 'Enviado' : 'Por enviar' }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">No hay pedidos entregados por descontar en este período.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="confirm-reported" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">¿Marcar como enviados a nómina?</flux:heading>
                <flux:text class="mt-2">Se marcarán {{ $pendingCount }} pedidos del período. Exporta el archivo antes si aún no lo has hecho.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button variant="primary" wire:click="markAsReported">Marcar como enviados</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
