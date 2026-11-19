<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $response = $this->get('/dashboard');
    $response->assertRedirect('/login');
});

test('administrators can visit the dashboard', function () {
    $this->actingAs(crearAdmin());

    $this->get('/dashboard')->assertSuccessful();
});

test('users without an admin role cannot see the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/dashboard')->assertForbidden();
});

test('employees are sent to the store instead of the dashboard', function () {
    $this->actingAs(crearIntegrante()->user);

    $this->get('/dashboard')->assertRedirect(route('public.orders'));
});
