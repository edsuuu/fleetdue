<?php

declare(strict_types=1);

use App\Livewire\Customers\Form;
use App\Livewire\Customers\Index;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
});

function registerCustomer(array $input = []): mixed
{
    return Livewire::test(Form::class)
        ->set([
            'name' => 'Cliente Inventado',
            'cpf' => '123.456.789-09',
            'cnh_number' => '987 654 321 00',
            ...$input,
        ])
        ->call('save');
}

test('cadastro pela tela grava CPF e CNH cifrados', function (): void {
    registerCustomer()->assertHasNoErrors();

    $row = (string) json_encode(DB::table('customers')->sole());

    expect($row)->not->toContain('12345678909')->not->toContain('123.456.789-09')->not->toContain('98765432100')
        ->and(Customer::query()->sole()->cpf)->toBe('12345678909')
        ->and(Customer::query()->sole()->cnh_number)->toBe('98765432100')
        ->and(Customer::query()->sole()->cnh_expires_on)->toBeNull();
});

test('busca por CPF exato acha o cliente; CPF pela metade não acha', function (string $term, bool $found): void {
    Customer::factory()->create(['name' => 'Procurado Inventado', 'cpf' => '12345678909']);
    Customer::factory()->create(['name' => 'Outro Inventado', 'cpf' => '52998224725']);

    Livewire::test(Index::class)
        ->set('search', $term)
        ->assertDontSee('Outro Inventado')
        ->{$found ? 'assertSee' : 'assertDontSee'}('Procurado Inventado');
})->with([
    'com pontuação' => ['123.456.789-09', true],
    'só dígitos' => ['12345678909', true],
    'por nome' => ['Procurado', true],
    'pela metade' => ['123456', false],
]);

test('CPF repetido é recusado, mesmo escrito de outro jeito', function (): void {
    Customer::factory()->create(['cpf' => '12345678909']);

    registerCustomer(['cpf' => '12345678909'])->assertHasErrors('cpf')->assertSee('Já existe cliente com este CPF.');

    expect(Customer::query()->count())->toBe(1);
});

test('editar o próprio cadastro mantém o CPF sem acusar repetição', function (): void {
    $customer = Customer::factory()->create(['cpf' => '12345678909']);

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->assertSet('cpf', '123.456.789-09')
        ->set('phone', '(11) 93333-3333')
        ->call('save')
        ->assertHasNoErrors();

    expect($customer->refresh()->phone)->toBe('(11) 93333-3333')->and($customer->cpf)->toBe('12345678909');
});

test('entrada inválida para na tela', function (string $field, string $value): void {
    registerCustomer([$field => $value])->assertHasErrors($field);

    expect(Customer::query()->count())->toBe(0);
})->with([
    ['name', '   '],
    ['cpf', ''],
    ['cpf', '111.111.111-11'],
    ['cpf', '123.456.789-00'],
    ['cnh_number', '123'],
    ['cnh_category', 'Z'],
    ['cnh_expires_on', '31/12/2030'],
    ['birth_date', '2999-01-01'],
    ['email', 'sem-arroba'],
]);
