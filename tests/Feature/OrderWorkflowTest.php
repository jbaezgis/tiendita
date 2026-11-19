<?php

use App\Enums\TaxType;
use App\Exceptions\OrderRuleViolation;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    StoreConfig::create(['is_open' => true, 'max_installments' => 3]);
    $this->employee = crearIntegrante(purchaseLimit: 5000);
    $this->user = $this->employee->user;
    $this->admin = crearAdmin();
    $this->placement = app(OrderPlacement::class);
});

function place(array $lines, array $options = []): Order
{
    return test()->placement->place(
        test()->employee,
        $lines,
        $options['actor'] ?? test()->user,
        payrollAuthorized: $options['authorized'] ?? true,
        installments: $options['installments'] ?? 1,
        byAdmin: $options['byAdmin'] ?? false,
    );
}

describe('precios e ITBIS', function () {
    it('desglosa el ITBIS cuando el precio lo incluye', function () {
        $product = Product::factory()->create(['price' => 118, 'tax_type' => TaxType::Itbis18, 'price_includes_tax' => true]);

        expect($product->finalPrice())->toBe(118.0)
            ->and($product->basePrice())->toBe(100.0)
            ->and($product->taxAmount())->toBe(18.0);
    });

    it('suma el ITBIS cuando el precio es base', function () {
        $product = Product::factory()->create(['price' => 100, 'tax_type' => TaxType::Itbis16, 'price_includes_tax' => false]);

        expect($product->finalPrice())->toBe(116.0)->and($product->basePrice())->toBe(100.0);
    });

    it('no cobra ITBIS a los productos exentos', function () {
        $product = Product::factory()->create(['price' => 250, 'tax_type' => TaxType::Exempt, 'price_includes_tax' => false]);

        expect($product->finalPrice())->toBe(250.0)->and($product->taxAmount())->toBe(0.0);
    });

    it('calcula el margen sobre la base sin ITBIS', function () {
        $product = Product::factory()->create(['price' => 118, 'cost' => 75]);

        expect($product->marginPercent())->toBe(25.0);
    });
});

describe('crear pedidos', function () {
    it('crea el pedido con base, ITBIS, costo y una copia de los datos del producto', function () {
        $product = Product::factory()->create(['name' => 'Bolígrafo BIC', 'price' => 118, 'cost' => 70]);

        $order = place([$product->id => 2]);

        expect($order->status)->toBe('pending')
            ->and((float) $order->total)->toBe(236.0)
            ->and((float) $order->tax_total)->toBe(36.0)
            ->and((float) $order->subtotal)->toBe(200.0)
            ->and((float) $order->cost_total)->toBe(140.0)
            ->and($order->payroll_authorized_at)->not->toBeNull()
            ->and($order->items->first()->product_name)->toBe('Bolígrafo BIC')
            ->and($order->events()->pluck('type')->all())->toBe(['created']);
    });

    it('exige la autorización del descuento por nómina', function () {
        $product = Product::factory()->create();

        place([$product->id => 1], ['authorized' => false]);
    })->throws(OrderRuleViolation::class, 'autorización');

    it('no permite pedir con la tienda cerrada, pero el admin sí', function () {
        StoreConfig::getCurrentConfig()->close('Inventario anual', null);
        $product = Product::factory()->create();

        expect(fn () => place([$product->id => 1]))->toThrow(OrderRuleViolation::class);

        expect(place([$product->id => 1], ['actor' => $this->admin, 'byAdmin' => true])->created_by)->toBe($this->admin->id);
    });

    it('reabre la tienda automáticamente en la fecha indicada', function () {
        StoreConfig::getCurrentConfig()->close('Cierre temporal', now()->subMinute());

        expect(StoreConfig::isStoreOpen())->toBeTrue();
    });

    it('no permite un segundo pedido mientras haya uno pendiente', function () {
        $product = Product::factory()->create();
        place([$product->id => 1]);

        place([$product->id => 1]);
    })->throws(OrderRuleViolation::class, 'pendiente');

    it('rechaza productos inactivos', function () {
        $product = Product::factory()->inactive()->create();

        place([$product->id => 1]);
    })->throws(OrderRuleViolation::class, 'disponible');

    it('respeta la existencia y el tope por pedido', function () {
        $sinExistencia = Product::factory()->withStock(2)->create();
        $conTope = Product::factory()->create(['max_per_order' => 3]);

        expect(fn () => place([$sinExistencia->id => 3]))->toThrow(OrderRuleViolation::class, 'Solo quedan 2')
            ->and(fn () => place([$conTope->id => 4]))->toThrow(OrderRuleViolation::class, 'Solo se permiten 3');
    });

    it('aplica el límite de compra por pedido', function () {
        $product = Product::factory()->create(['price' => 2600]);

        place([$product->id => 2]);
    })->throws(OrderRuleViolation::class, 'límite de compra');

    it('aplica el límite de compra mensual sumando los pedidos del mes', function () {
        StoreConfig::getCurrentConfig()->update(['purchase_limit_period' => 'month']);
        $product = Product::factory()->create(['price' => 2000]);

        place([$product->id => 2])->approve($this->admin);

        expect($this->placement->remainingLimit($this->employee))->toBe(1000.0)
            ->and(fn () => place([$product->id => 1]))->toThrow(OrderRuleViolation::class, 'Disponible: RD$ 1,000.00');
    });

    it('aplica el monto máximo por pedido de la configuración', function () {
        StoreConfig::getCurrentConfig()->update(['max_order_amount' => 300]);
        $product = Product::factory()->create(['price' => 200]);

        place([$product->id => 2]);
    })->throws(OrderRuleViolation::class, 'monto máximo');

    it('solo acepta las cuotas permitidas', function () {
        $product = Product::factory()->create(['price' => 300]);

        expect(fn () => place([$product->id => 1], ['installments' => 4]))->toThrow(OrderRuleViolation::class);

        $order = place([$product->id => 1], ['installments' => 3]);
        expect($order->installmentAmount())->toBe(100.0);
    });
});

describe('flujo del pedido', function () {
    it('aprueba descontando inventario y permite aprobar menos unidades', function () {
        $product = Product::factory()->withStock(10)->create(['price' => 100]);
        $order = place([$product->id => 4]);
        $item = $order->items->first();

        $order->approve($this->admin, [$item->id => 3]);

        $order->refresh();
        expect($order->status)->toBe('approved')
            ->and($item->fresh()->approved_quantity)->toBe(3)
            ->and((float) $order->total)->toBe(300.0)
            ->and($product->fresh()->stock)->toBe(7)
            ->and($order->events->last()->note)->toContain('4 → 3');
    });

    it('no aprueba si la existencia ya no alcanza', function () {
        $product = Product::factory()->withStock(5)->create();
        $order = place([$product->id => 5]);
        $product->update(['stock' => 2]);

        $order->approve($this->admin);
    })->throws(InvalidArgumentException::class, 'quedan 2');

    it('pasa por listo y entregado registrando quién y la factura del ERP', function () {
        $order = place([Product::factory()->create()->id => 1]);

        $order->approve($this->admin);
        $order->markReady($this->admin);
        $order->deliver($this->admin, 'B0200000123');

        $order->refresh();
        expect($order->status)->toBe('delivered')
            ->and($order->delivered_by)->toBe($this->admin->id)
            ->and($order->invoice_reference)->toBe('B0200000123')
            ->and($order->items->first()->delivered_quantity)->toBe(1)
            ->and($order->events->pluck('type')->all())->toBe(['created', 'approved', 'ready', 'delivered']);
    });

    it('repone el inventario al cancelar un pedido aprobado', function () {
        $product = Product::factory()->withStock(10)->create();
        $order = place([$product->id => 4]);
        $order->approve($this->admin);

        $order->cancel($this->admin, 'El integrante ya no lo necesita');

        expect($product->fresh()->stock)->toBe(10)
            ->and($order->fresh()->status)->toBe('cancelled');
    });

    it('no permite saltarse pasos del flujo', function () {
        $order = place([Product::factory()->create()->id => 1]);

        $order->markReady($this->admin);
    })->throws(InvalidArgumentException::class);

    it('rechaza un pedido pendiente con el motivo', function () {
        $order = place([Product::factory()->create()->id => 1]);

        $order->reject($this->admin, 'Producto descontinuado');

        expect($order->fresh()->rejection_reason)->toBe('Producto descontinuado')
            ->and($order->events->last()->type)->toBe('rejected');
    });
});

it('no permite borrar un producto que tiene pedidos', function () {
    $product = Product::factory()->create();
    place([$product->id => 1]);

    $product->delete();
})->throws(QueryException::class);
