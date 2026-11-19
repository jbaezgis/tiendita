<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt as LivewireVolt;

uses(RefreshDatabase::class);

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
});

test('administrators log in with their email and go to the dashboard', function () {
    $admin = crearAdmin();

    LivewireVolt::test('auth.login')
        ->set('login_field', $admin->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertDispatched('redirect-now', route('dashboard'));

    $this->assertAuthenticatedAs($admin);
});

test('employees log in with their cedula and go to the store', function () {
    $employee = crearIntegrante(cedula: '00112345678');

    LivewireVolt::test('auth.login')
        ->set('login_field', '001-1234567-8')
        ->set('password', '12345678')
        ->call('login')
        ->assertHasNoErrors()
        ->assertDispatched('redirect-now', route('public.orders'));

    $this->assertAuthenticatedAs($employee->user);
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = LivewireVolt::test('auth.login')
        ->set('login_field', $user->email)
        ->set('password', 'wrong-password')
        ->call('login');

    $response->assertHasErrors('login_field');

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $response->assertRedirect('/');

    $this->assertGuest();
});
