<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

beforeEach(function () {
    StoreConfig::create(['is_open' => true, 'max_installments' => 2]);
    $this->admin = crearAdmin();
    $this->employee = crearIntegrante();
    $this->product = Product::factory()->withStock(10)->create(['name' => 'Chocolate Munné', 'price' => 100]);
});

function pedido(?array $lines = null): Order
{
    return app(OrderPlacement::class)->place(test()->employee, $lines ?? [test()->product->id => 3], test()->employee->user, payrollAuthorized: true);
}

it('muestra el tablero con los pedidos abiertos por estado', function () {
    $order = pedido();

    Volt::actingAs($this->admin)
        ->test('orders.index')
        ->assertSee('Por aprobar')
        ->assertSee($order->order_number)
        ->assertSet('summary.pending', 1);
});

it('aprueba, marca listo y entrega desde el tablero', function () {
    $order = pedido();

    Volt::actingAs($this->admin)
        ->test('orders.index')
        ->call('approve', $order->id)
        ->call('markReady', $order->id)
        ->call('openDeliver', $order->id)
        ->set('invoiceReference', 'B0200000099')
        ->call('deliver');

    expect($order->fresh()->status)->toBe('delivered')
        ->and($order->fresh()->invoice_reference)->toBe('B0200000099')
        ->and($this->product->fresh()->stock)->toBe(7);
});

it('busca por integrante sin romper el filtro de estado', function () {
    $order = pedido();
    $order->approve($this->admin);
    $otro = crearIntegrante(cedula: '00299999999');
    app(OrderPlacement::class)->place($otro, [$this->product->id => 1], $otro->user, payrollAuthorized: true);

    $component = Volt::actingAs($this->admin)
        ->test('orders.index')
        ->set('view', 'list')
        ->set('statusFilter', 'pending')
        ->set('search', 'Integrante');

    expect($component->get('orders')->pluck('employee_id')->all())->toBe([$otro->id]);
});

it('aplica acciones masivas e informa los pedidos que no se pudieron actualizar', function () {
    $order = pedido();

    Volt::actingAs($this->admin)
        ->test('orders.index')
        ->set('view', 'list')
        ->set('selected', [(string) $order->id])
        ->call('bulk', 'ready')
        ->assertDispatched('toast-show');

    expect($order->fresh()->status)->toBe('pending');
});

it('arma la lista de preparación con las unidades aprobadas', function () {
    pedido()->approve($this->admin);

    $component = Volt::actingAs($this->admin)->test('orders.index');

    expect($component->get('pickingList')->first())->toMatchArray(['name' => 'Chocolate Munné', 'quantity' => 3, 'orders' => 1]);
});

it('exporta los pedidos filtrados a Excel', function () {
    pedido();

    Volt::actingAs($this->admin)->test('orders.index')->call('export')->assertFileDownloaded('pedidos-'.now()->format('Y-m-d').'.xlsx');
});

it('aprueba con cantidades ajustadas desde el detalle', function () {
    $order = pedido();
    $item = $order->items->first();

    Volt::actingAs($this->admin)
        ->test('orders.view', ['id' => $order->id])
        ->call('openApproval')
        ->assertSet("approvedQuantities.{$item->id}", 3)
        ->set("approvedQuantities.{$item->id}", 2)
        ->set('approvalNote', 'Solo quedaban 2 en exhibición')
        ->call('approve')
        ->assertHasNoErrors()
        ->assertSee('Solo quedaban 2 en exhibición');

    expect((float) $order->fresh()->total)->toBe(200.0);
});

it('exige motivo para rechazar y cancelar', function () {
    $order = pedido();

    Volt::actingAs($this->admin)
        ->test('orders.view', ['id' => $order->id])
        ->call('reject')
        ->assertHasErrors('rejectionReason')
        ->set('cancellationReason', 'Duplicado por error')
        ->call('cancel')
        ->assertHasNoErrors();

    expect($order->fresh()->status)->toBe('cancelled');
});

it('agrega notas al historial y descarga el PDF', function () {
    $order = pedido();

    Volt::actingAs($this->admin)
        ->test('orders.view', ['id' => $order->id])
        ->set('adminNote', 'Llamar antes de entregar')
        ->call('addNote')
        ->assertSee('Llamar antes de entregar')
        ->call('exportPdf')
        ->assertFileDownloaded("pedido-{$order->order_number}.pdf");
});

it('el admin crea un pedido a nombre de un integrante aun con la tienda cerrada', function () {
    StoreConfig::getCurrentConfig()->close('Inventario', null);

    Volt::actingAs($this->admin)
        ->test('orders.create')
        ->set('employeeId', (string) $this->employee->id)
        ->call('addProduct', $this->product->id)
        ->call('setQuantity', $this->product->id, 2)
        ->set('installments', 2)
        ->set('payrollAuthorized', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $order = Order::latest('id')->first();

    expect($order->created_by)->toBe($this->admin->id)
        ->and($order->installments)->toBe(2)
        ->and((float) $order->total)->toBe(200.0);
});

it('el admin no puede saltarse el límite de compra', function () {
    $caro = Product::factory()->create(['price' => 9000]);

    Volt::actingAs($this->admin)
        ->test('orders.create')
        ->set('employeeId', (string) $this->employee->id)
        ->call('addProduct', $caro->id)
        ->set('payrollAuthorized', true)
        ->call('save');

    expect(Order::count())->toBe(0);
});
