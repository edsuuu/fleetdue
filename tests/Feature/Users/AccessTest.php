<?php

declare(strict_types=1);

use App\Livewire\Customers\Form;
use App\Livewire\Users\Index;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->manager = User::factory()->create()->assignRole('Gerente');
    $this->attendant = User::factory()->create()->assignRole('Atendente');
});

test('visitante só vê o login', function (string $path): void {
    $this->get($path)->assertRedirect(route('login'));
})->with(['/clientes', '/clientes/novo', '/clientes/1', '/usuarios']);

test('atendente não abre usuários nem o visualizador de logs', function (string $path): void {
    $this->actingAs($this->attendant)->get($path)->assertForbidden();
})->with(['/usuarios', '/log-viewer', '/log-viewer/api/files']);

test('gerente abre usuários e o visualizador de logs', function (string $path): void {
    $this->actingAs($this->manager)->get($path)->assertOk();
})->with(['/usuarios', '/log-viewer']);

test('o componente de usuários não monta para atendente', function (): void {
    Livewire::actingAs($this->attendant)->test(Index::class)->assertForbidden();
});

test('cada ação de usuários recusa atendente, mesmo chamada direto', function (string $action, bool $needsUser): void {
    $target = User::factory()->create()->assignRole('Atendente');
    $component = Livewire::actingAs($this->manager)->test(Index::class)
        ->set(['name' => 'Intruso', 'email' => 'intruso@example.com', 'password' => 'senha-longa-1', 'password_confirmation' => 'senha-longa-1'])
        ->set(['new_password' => 'senha-longa-2', 'new_password_confirmation' => 'senha-longa-2']);

    $this->actingAs($this->attendant);

    $component->call($action, ...($needsUser ? [$target->id] : []))->assertForbidden();

    expect(User::query()->count())->toBe(3)
        ->and($target->refresh()->deactivated_at)->toBeNull();
})->with([
    ['create', false],
    ['deactivate', true],
    ['reactivate', true],
    ['askPassword', true],
    ['resetPassword', false],
]);

test('atendente abre a ficha, mas não exporta nem anonimiza', function (string $action): void {
    $customer = Customer::factory()->create(['name' => 'Cliente Inventado']);

    Livewire::actingAs($this->attendant)->test(Form::class, ['customer' => $customer->id])
        ->assertOk()
        ->assertDontSee('Anonimizar')
        ->assertDontSee('Exportar')
        ->call($action)
        ->assertForbidden();

    expect($customer->refresh()->anonymized_at)->toBeNull();
})->with(['export', 'anonymize']);

test('o navegador não troca o cliente da ficha aberta', function (): void {
    $customer = Customer::factory()->create();

    Livewire::actingAs($this->attendant)->test(Form::class, ['customer' => $customer->id])
        ->set('customerId', Customer::factory()->create()->id);
})->throws(CannotUpdateLockedPropertyException::class);
