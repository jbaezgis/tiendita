<?php

use App\Models\Category;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Crea un integrante activo con su usuario (rol empleado) y una categoría salarial con límite.
 */
function crearIntegrante(float $purchaseLimit = 8500, string $cedula = '00112345678'): Employee
{
    Role::findOrCreate('empleado');

    $category = Category::create([
        'code' => 'CAT-'.$cedula,
        'salary_from' => 0,
        'salary_to' => 100000,
        'purchase_limit' => $purchaseLimit,
    ]);

    $company = Company::firstOrCreate(['name' => 'Valora']);

    $employee = Employee::create([
        'company_id' => $company->id,
        'code' => 'E-'.$cedula,
        'name' => 'Integrante '.$cedula,
        'cedula' => $cedula,
        'position' => 'Analista',
        'department' => 'Tecnología',
        'category_id' => $category->id,
        'active' => true,
    ]);
    $employee->syncUser();

    return $employee->fresh(['user', 'category']);
}

/**
 * Crea un usuario administrador.
 */
function crearAdmin(): User
{
    Role::findOrCreate('admin');

    $admin = User::factory()->create(['cedula' => fake()->unique()->numerify('###########')]);
    $admin->assignRole('admin');

    return $admin;
}
