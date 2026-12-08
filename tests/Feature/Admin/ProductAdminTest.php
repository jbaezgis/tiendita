<?php

use App\Enums\TaxType;
use App\Exports\ProductsExport;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = crearAdmin();
    $this->category = ProductCategory::factory()->create(['name' => 'Café', 'specification_fields' => ['Contenido neto', 'Registro sanitario']]);
    $this->brand = Brand::factory()->create(['name' => 'Borbone']);
});

it('solo los administradores pueden entrar al catálogo', function () {
    $employee = crearIntegrante();

    $this->actingAs($employee->user)->get(route('products.index'))->assertRedirect();
    $this->actingAs($this->admin)->get(route('products.index'))->assertSuccessful();
    $this->actingAs($this->admin)->get(route('products.create'))->assertSuccessful();
});

it('crea un producto con ITBIS, costo, inventario, ficha técnica e imágenes', function () {
    Storage::fake('public');

    Volt::actingAs($this->admin)
        ->test('products.form')
        ->set('name', 'Café Borbone Molido Classico 250 g')
        ->set('code', 'CAF-001')
        ->set('barcode', '8032606870137')
        ->set('product_category_id', (string) $this->category->id)
        ->assertSet('specifications', [['label' => 'Contenido neto', 'value' => ''], ['label' => 'Registro sanitario', 'value' => '']])
        ->set('specifications.0.value', '250 g')
        ->set('brand_id', (string) $this->brand->id)
        ->set('presentation', 'Paquete 1/250 g')
        ->set('price', '450')
        ->set('tax_type', 'itbis_16')
        ->set('price_includes_tax', false)
        ->set('cost', '300')
        ->assertSet('pricing.final', 522.0)
        ->set('track_inventory', true)
        ->set('stock', 24)
        ->set('min_stock', 5)
        ->set('max_per_order', '4')
        ->set('description', '<p>Café italiano <strong>intenso</strong></p><script>alert(1)</script>')
        ->set('mainImage', UploadedFile::fake()->image('cafe.png', 800, 800))
        ->set('galleryUpload', UploadedFile::fake()->image('empaque.png', 600, 600))
        ->assertCount('newGalleryImages', 1)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $product = Product::where('code', 'CAF-001')->firstOrFail();

    expect($product->tax_type)->toBe(TaxType::Itbis16)
        ->and($product->finalPrice())->toBe(522.0)
        ->and($product->marginPercent())->toBe(33.3)
        ->and($product->brand_id)->toBe($this->brand->id)
        ->and($product->stock)->toBe(24)
        ->and($product->max_per_order)->toBe(4)
        ->and($product->specifications)->toBe(['Contenido neto' => '250 g'])
        ->and($product->description)->toBe('<p>Café italiano <strong>intenso</strong></p>')
        ->and($product->getMedia('images'))->toHaveCount(1)
        ->and($product->getMedia('gallery'))->toHaveCount(1)
        ->and($product->getFirstMedia('images')->hasGeneratedConversion('thumb'))->toBeTrue();
});

it('valida código único y precio mayor que cero', function () {
    Product::factory()->create(['code' => 'DUP-1']);

    Volt::actingAs($this->admin)
        ->test('products.form')
        ->set('name', 'Otro')
        ->set('code', 'DUP-1')
        ->set('product_category_id', (string) $this->category->id)
        ->set('price', '0')
        ->call('save')
        ->assertHasErrors(['code' => 'unique', 'price' => 'min']);
});

it('edita un producto existente conservando su ficha', function () {
    $product = Product::factory()->create(['product_category_id' => $this->category->id, 'specifications' => ['Contenido neto' => '500 g']]);

    Volt::actingAs($this->admin)
        ->test('products.form', ['product' => $product])
        ->assertSet('specifications.0', ['label' => 'Contenido neto', 'value' => '500 g'])
        ->set('price', '99.50')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $product->fresh()->price)->toBe(99.5);
});

it('desactiva en lugar de borrar un producto con pedidos', function () {
    StoreConfig::create(['is_open' => true]);
    $employee = crearIntegrante();
    $conPedidos = Product::factory()->create();
    $sinPedidos = Product::factory()->create();
    app(OrderPlacement::class)->place($employee, [$conPedidos->id => 1], $employee->user, payrollAuthorized: true);

    $component = Volt::actingAs($this->admin)->test('products.index');
    $component->call('confirmDelete', $conPedidos->id)->call('delete');
    $component->call('confirmDelete', $sinPedidos->id)->call('delete');

    expect($conPedidos->fresh()->is_active)->toBeFalse()
        ->and(Product::find($sinPedidos->id))->toBeNull();
});

it('filtra por existencia baja y aplica acciones masivas', function () {
    $bajo = Product::factory()->withStock(2, minStock: 5)->create(['name' => 'Bajo']);
    $normal = Product::factory()->withStock(50, minStock: 5)->create(['name' => 'Normal']);

    $component = Volt::actingAs($this->admin)
        ->test('products.index')
        ->assertSet('alerts.low_stock', 1)
        ->set('statusFilter', 'low_stock');

    expect($component->get('products')->pluck('name')->all())->toBe(['Bajo']);

    $component->set('selected', [(string) $bajo->id, (string) $normal->id])->call('bulk', 'deactivate');

    expect(Product::where('is_active', true)->count())->toBe(0);
});

it('el switch de visible cambia solo su producto y refleja su estado', function () {
    $visible = Product::factory()->create(['product_category_id' => $this->category->id, 'name' => 'Visible']);
    $oculto = Product::factory()->inactive()->create(['product_category_id' => $this->category->id, 'name' => 'Oculto']);

    $component = Volt::actingAs($this->admin)->test('products.index');

    expect(substr_count($component->html(), 'role="switch"'))->toBe(2)
        ->and(substr_count($component->html(), 'aria-checked="true"'))->toBe(1)
        ->and($component->html())->not->toContain('data-flux-switch');

    $component->call('toggleActive', $oculto->id);

    expect($oculto->fresh()->is_active)->toBeTrue()
        ->and($visible->fresh()->is_active)->toBeTrue()
        ->and($component->get('selected'))->toBe([]);

    $component->call('toggleActive', $visible->id);

    expect($visible->fresh()->is_active)->toBeFalse()
        ->and($oculto->fresh()->is_active)->toBeTrue();
});

it('administra marcas y los campos de ficha de las categorías', function () {
    Volt::actingAs($this->admin)
        ->test('products.brands')
        ->call('create')
        ->set('name', 'Munné')
        ->call('save')
        ->assertHasNoErrors();

    Volt::actingAs($this->admin)
        ->test('products.product-categories')
        ->call('edit', $this->category->id)
        ->set('newField', 'Intensidad')
        ->call('addField')
        ->call('removeField', 0)
        ->call('save')
        ->assertHasNoErrors();

    expect(Brand::where('name', 'Munné')->exists())->toBeTrue()
        ->and($this->category->fresh()->specification_fields)->toBe(['Registro sanitario', 'Intensidad']);
});

it('no borra una categoría con productos', function () {
    Product::factory()->create(['product_category_id' => $this->category->id]);

    Volt::actingAs($this->admin)->test('products.product-categories')->call('delete', $this->category->id);

    expect(ProductCategory::find($this->category->id))->not->toBeNull();
});

it('exporta a Excel los productos filtrados', function () {
    Product::factory()->create(['name' => 'Café Borbone Rojo', 'brand_id' => $this->brand->id]);

    Volt::actingAs($this->admin)
        ->test('products.index')
        ->set('brandFilter', (string) $this->brand->id)
        ->call('export')
        ->assertFileDownloaded('productos-'.now()->format('Y-m-d').'.xlsx');
});

it('la exportación respeta los filtros y calcula el ITBIS y el margen', function () {
    Product::factory()->create([
        'code' => '00123', 'barcode' => '0074600000017', 'name' => 'Café Borbone Rojo', 'brand_id' => $this->brand->id,
        'price' => 118, 'price_includes_tax' => true, 'tax_type' => TaxType::Itbis18, 'cost' => 60,
    ]);
    Product::factory()->create(['name' => 'Lapicero BIC']);

    $export = new ProductsExport(['brand' => (string) $this->brand->id]);
    $products = $export->query()->get();
    $row = $export->map($products->first());

    expect($products)->toHaveCount(1)
        ->and($row[0])->toBe('00123')
        ->and($row[2])->toBe('Café Borbone Rojo')
        ->and($row[9])->toBe(100.0)
        ->and($row[10])->toBe(18.0)
        ->and($row[11])->toBe(118.0)
        ->and($row[13])->toBe(40.0);
});
