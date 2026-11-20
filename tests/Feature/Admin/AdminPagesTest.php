<?php

use App\Models\Product;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    StoreConfig::create(['is_open' => true]);
    $this->admin = crearAdmin();
    $employee = crearIntegrante();
    $this->product = Product::factory()->withStock(5, 10)->create();
    $this->order = app(OrderPlacement::class)->place($employee, [$this->product->id => 1], $employee->user, payrollAuthorized: true);
});

it('todas las pantallas del admin cargan', function (string $route, array $parameters = []) {
    $parameters = array_map(fn ($value) => $value === ':order' ? $this->order->id : ($value === ':product' ? $this->product->id : $value), $parameters);

    $this->actingAs($this->admin)->get(route($route, $parameters))->assertSuccessful();
})->with([
    'dashboard' => ['dashboard'],
    'pedidos (lista)' => ['orders.index'],
    'pedidos (tablero)' => ['orders.index', ['view' => 'board']],
    'detalle de pedido' => ['orders.view', ['id' => ':order']],
    'nuevo pedido' => ['orders.create'],
    'productos' => ['products.index'],
    'nuevo producto' => ['products.create'],
    'editar producto' => ['products.edit', ['product' => ':product']],
    'categorías de producto' => ['product-categories.index'],
    'marcas' => ['brands.index'],
    'configuración' => ['store-config.index'],
    'límites de compra' => ['categories.index'],
    'reporte de ventas' => ['reports.sales'],
    'nómina' => ['reports.payroll'],
    'ajustes' => ['settings.profile'],
]);
