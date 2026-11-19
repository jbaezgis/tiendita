<?php

it('la página de inicio presenta la tienda interna con acceso y ayuda', function () {
    $this->get(route('home'))
        ->assertSuccessful()
        ->assertSee('images/logo-tiendita.png')
        ->assertSee('Tu tienda interna de ValoraBrands')
        ->assertSee(route('login'))
        ->assertSee('wa.me/18294522055')
        ->assertDontSee('útiles escolares');
});

it('el login no muestra mensajes de depuración ni la marca anterior', function () {
    $this->get(route('login'))
        ->assertSuccessful()
        ->assertSee('images/logo-tiendita.png')
        ->assertDontSee('Intentando login')
        ->assertDontSee('ajfaweb');
});
