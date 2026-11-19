<?php

use App\Enums\TaxType;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use App\Services\Reports\PayrollReport;
use App\Services\Reports\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

beforeEach(function () {
    StoreConfig::create(['is_open' => true, 'max_installments' => 2]);
    $this->admin = crearAdmin();
    $this->employee = crearIntegrante();
    $this->gravado = Product::factory()->create(['name' => 'Bolígrafo', 'price' => 118, 'cost' => 50, 'tax_type' => TaxType::Itbis18]);
    $this->exento = Product::factory()->create(['name' => 'Libro', 'price' => 200, 'cost' => 150, 'tax_type' => TaxType::Exempt]);
});

function venta(array $lines, string $status = 'approved', int $installments = 1, $employee = null): Order
{
    $employee ??= test()->employee;
    $order = app(OrderPlacement::class)->place($employee, $lines, $employee->user, payrollAuthorized: true, installments: $installments);

    if ($status !== 'pending') {
        $order->approve(test()->admin);
    }

    if ($status === 'delivered') {
        $order->deliver(test()->admin);
    }

    return $order->fresh();
}

it('solo cuenta como venta los pedidos aprobados, listos y entregados', function () {
    venta([$this->gravado->id => 2], 'delivered');
    venta([$this->exento->id => 1], 'pending', employee: crearIntegrante(cedula: '00200000001'));
    venta([$this->exento->id => 1], 'approved', employee: crearIntegrante(cedula: '00200000002'))->cancel($this->admin, 'Duplicado');

    $totals = SalesReport::forRange(null, null)->totals();

    expect($totals['orders'])->toBe(1)
        ->and($totals['total'])->toBe(236.0)
        ->and($totals['tax'])->toBe(36.0)
        ->and($totals['subtotal'])->toBe(200.0)
        ->and($totals['margin'])->toBe(50.0);
});

it('separa la base y el ITBIS por tratamiento fiscal', function () {
    venta([$this->gravado->id => 1, $this->exento->id => 1]);

    $taxes = SalesReport::forRange(null, null)->byTaxType()->keyBy(fn ($row) => $row['type']->value);

    expect($taxes['itbis_18'])->toMatchArray(['base' => 100.0, 'tax' => 18.0])
        ->and($taxes['exento'])->toMatchArray(['base' => 200.0, 'tax' => 0.0]);
});

it('agrupa ventas por producto y llena los días sin ventas en la tendencia', function () {
    venta([$this->gravado->id => 3]);

    $report = new SalesReport(now()->subDays(6)->startOfDay(), now()->endOfDay());

    expect($report->byProduct()->first()->units)->toEqual(3)
        ->and($report->series())->toHaveCount(7)
        ->and(collect($report->series())->sum('total'))->toEqual(354.0);
});

it('muestra el reporte de ventas y lo exporta a Excel', function () {
    venta([$this->gravado->id => 1]);

    Volt::actingAs($this->admin)
        ->test('reports.sales')
        ->assertSee('Bolígrafo')
        ->set('tab', 'brands')
        ->assertSee('Sin marca')
        ->call('export')
        ->assertFileDownloaded();
});

it('calcula los descuentos de nómina por cuota y los marca como enviados', function () {
    venta([$this->exento->id => 2], 'delivered', installments: 2);
    venta([$this->exento->id => 1], 'approved', employee: crearIntegrante(cedula: '00200000003'));

    $report = new PayrollReport(now()->startOfMonth(), now()->endOfDay());
    $rows = $report->rows();

    expect($rows)->toHaveCount(1)
        ->and($rows->first())->toMatchArray(['total' => 400.0, 'installment' => 200.0, 'installments' => 2]);

    Volt::actingAs($this->admin)
        ->test('reports.payroll')
        ->assertSee('Por enviar')
        ->call('export')
        ->assertFileDownloaded()
        ->call('markAsReported');

    expect((new PayrollReport(now()->startOfMonth(), now()->endOfDay()))->rows())->toBeEmpty()
        ->and(Order::where('status', 'delivered')->first()->events->last()->type)->toBe('payroll_reported');
});

it('el dashboard muestra lo pendiente por atender', function () {
    venta([$this->gravado->id => 1], 'pending');

    Volt::actingAs($this->admin)
        ->test('dashboard')
        ->assertSee('pedidos por aprobar')
        ->assertSee('Tienda abierta');
});

it('la ruta antigua del reporte redirige al nuevo', function () {
    $this->actingAs($this->admin)->get('/reports/products-sales')->assertRedirect('/reports/sales');
});
