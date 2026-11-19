<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('public registration is disabled: accounts come from the employee sync', function () {
    $this->get('/register')->assertNotFound();
});

test('the login screen does not offer to create an account', function () {
    $this->get('/login')->assertDontSee('/register');
});
