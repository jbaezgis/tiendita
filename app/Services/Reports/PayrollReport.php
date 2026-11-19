<?php

namespace App\Services\Reports;

use App\Models\Employee;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Descuentos por nómina: pedidos entregados en el período, agrupados por integrante, con el
 * monto de cada cuota. Al enviarlos a nómina se marcan para no descontarlos dos veces.
 */
class PayrollReport
{
    public function __construct(
        public readonly Carbon $from,
        public readonly Carbon $to,
        public readonly bool $includeReported = false,
        public readonly ?string $company = null,
    ) {}

    public function orders(): Builder
    {
        return Order::query()
            ->where('status', 'delivered')
            ->whereBetween('delivered_at', [$this->from, $this->to])
            ->when(! $this->includeReported, fn (Builder $query) => $query->whereNull('payroll_reported_at'))
            ->when($this->company, fn (Builder $query) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('company_id', $this->company)));
    }

    /**
     * @return Collection<int, array{employee: Employee, orders: int, order_numbers: string, total: float, installment: float, installments: int, reported: bool}>
     */
    public function rows(): Collection
    {
        return $this->orders()
            ->with(['employee.company'])
            ->get()
            ->groupBy('employee_id')
            ->map(fn (Collection $orders) => [
                'employee' => $orders->first()->employee,
                'orders' => $orders->count(),
                'order_numbers' => $orders->pluck('order_number')->implode(', '),
                'total' => round((float) $orders->sum('total'), 2),
                'installment' => round($orders->sum(fn (Order $order) => $order->installmentAmount()), 2),
                'installments' => (int) $orders->max('installments'),
                'reported' => $orders->every(fn (Order $order) => $order->payroll_reported_at !== null),
            ])
            ->sortBy(fn ($row) => [$row['employee']?->company?->name, $row['employee']?->name])
            ->values();
    }

    /**
     * Marca como enviados a nómina los pedidos del reporte que aún no lo estaban.
     */
    public function markAsReported(User $user): int
    {
        return DB::transaction(function () use ($user) {
            $orders = $this->orders()->whereNull('payroll_reported_at')->lockForUpdate()->get();

            foreach ($orders as $order) {
                $order->update(['payroll_reported_at' => now()]);
                $order->recordEvent('payroll_reported', $user, 'Período '.$this->from->format('d/m/Y').' – '.$this->to->format('d/m/Y'));
            }

            return $orders->count();
        });
    }
}
