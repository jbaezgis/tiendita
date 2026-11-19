<?php

use App\Models\StoreConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = crearAdmin();
    StoreConfig::create(['is_open' => true]);
});

it('la tienda está abierta por defecto', function () {
    StoreConfig::query()->delete();

    expect(StoreConfig::isStoreOpen())->toBeTrue();
});

it('cierra la tienda temporalmente con mensaje y fecha de reapertura', function () {
    $reopenDate = now()->addDays(2)->format('Y-m-d');

    Volt::actingAs($this->admin)
        ->test('store-config.index')
        ->call('openCloseModal')
        ->set('closureMessage', 'Estamos haciendo inventario.')
        ->set('reopenDate', $reopenDate)
        ->set('reopenTime', '09:30')
        ->call('closeStore')
        ->assertHasNoErrors()
        ->assertSee('Tienda cerrada temporalmente');

    $config = StoreConfig::getCurrentConfig();

    expect(StoreConfig::isStoreOpen())->toBeFalse()
        ->and($config->reopens_at->format('Y-m-d H:i'))->toBe("{$reopenDate} 09:30")
        ->and($config->updated_by)->toBe($this->admin->id)
        ->and($config->closureMessageForEmployees())->toContain('Estamos haciendo inventario.');
});

it('exige el mensaje de cierre y no acepta reaperturas en el pasado', function () {
    Volt::actingAs($this->admin)
        ->test('store-config.index')
        ->set('reopenDate', now()->subDay()->format('Y-m-d'))
        ->call('closeStore')
        ->assertHasErrors(['closureMessage', 'reopenDate']);

    expect(StoreConfig::isStoreOpen())->toBeTrue();
});

it('muestra el mensaje de cierre al integrante y lo vuelve a abrir', function () {
    StoreConfig::getCurrentConfig()->close('Cierre fiscal', null);
    $employee = crearIntegrante();

    $this->actingAs($employee->user)->get(route('public.orders'))->assertSee('Cierre fiscal');

    Volt::actingAs($this->admin)->test('store-config.index')->call('openStore');

    expect(StoreConfig::isStoreOpen())->toBeTrue();
});

it('guarda las reglas de compra y las políticas', function () {
    Volt::actingAs($this->admin)
        ->test('store-config.index')
        ->set('purchase_limit_period', 'month')
        ->set('max_order_amount', '7500')
        ->set('max_installments', 3)
        ->call('useDefaultPolicies')
        ->call('saveRules')
        ->assertHasNoErrors();

    $config = StoreConfig::getCurrentConfig();

    expect($config->purchase_limit_period)->toBe('month')
        ->and((float) $config->max_order_amount)->toBe(7500.0)
        ->and($config->max_installments)->toBe(3)
        ->and($config->store_policies)->toContain('descuento de nómina');
});

it('el comando cierra y abre la tienda', function () {
    $this->artisan('store:status', ['action' => 'close', '--message' => 'Inventario', '--reopens-at' => now()->addDay()->format('Y-m-d H:i')])
        ->assertSuccessful();

    expect(StoreConfig::isStoreOpen())->toBeFalse();

    $this->artisan('store:status', ['action' => 'open'])->assertSuccessful();

    expect(StoreConfig::isStoreOpen())->toBeTrue();
});
