<?php

use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('/', 'home')->name('home');

Route::middleware(['auth', 'role.redirect', 'ensure.admin.access'])->group(function () {
    Volt::route('dashboard', 'dashboard')->name('dashboard');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');

    // Rutas administrativas - solo para Super Admin y Admin
    Route::middleware(['ensure.admin.access'])->group(function () {
        // Catálogo
        Volt::route('products', 'products.index')->name('products.index');
        Volt::route('products/create', 'products.form')->name('products.create');
        Volt::route('products/{product}/edit', 'products.form')->name('products.edit');
        Volt::route('product-categories', 'products.product-categories')->name('product-categories.index');
        Volt::route('brands', 'products.brands')->name('brands.index');

        // Categories routes
        Volt::route('categories', 'categories.index')->name('categories.index');

        // Employees routes
        Volt::route('employees', 'employees.index')->name('employees.index');
        Volt::route('employees/inactivos', 'employees.inactivos')->name('employees.inactivos');

        // Users management routes
        Volt::route('users', 'users.index')->name('users.index');
        Volt::route('users/{id}/assign-roles', 'users.assign-roles')->name('users.assign-roles');
        Route::get('users/download-template', [UserController::class, 'downloadCategoryTemplate'])->name('users.download-template');

        // Internal Orders routes
        Volt::route('orders', 'orders.index')->name('orders.index');
        Volt::route('orders/create', 'orders.create')->name('orders.create');
        Volt::route('orders/{id}/view', 'orders.view')->name('orders.view');

        // Store Configuration routes
        Volt::route('store-config', 'store-config.index')->name('store-config.index');

        // Reports routes
        Volt::route('reports/sales', 'reports.sales')->name('reports.sales');
        Volt::route('reports/payroll', 'reports.payroll')->name('reports.payroll');
        Route::redirect('reports/products-sales', 'reports/sales')->name('reports.products-sales');
    });

    // Public Orders routes (for employees and supervisors) - con middleware de redirección y verificación
    Route::middleware(['role.redirect', 'ensure.employee'])->group(function () {
        // Ruta de historial - siempre accesible
        Volt::route('public/orders/history', 'public.orders-history')->name('public.orders.history');

        // Perfil del integrante (solo cambio de contraseña) - siempre accesible
        Volt::route('public/profile', 'public.profile')->name('public.profile');

        // Ruta de creación de pedidos - protegida por estado de tienda
        Route::middleware(['ensure.store.open'])->group(function () {
            Volt::route('public/orders', 'public.orders')->name('public.orders');
        });
    });
});

require __DIR__.'/auth.php';
