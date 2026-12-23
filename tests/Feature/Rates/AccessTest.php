<?php

declare(strict_types=1);

use App\Livewire\Rates\Index;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->category = Category::factory()->create(['name' => 'Econômico']);
    $this->manager = User::factory()->create()->assignRole('Gerente');
    $this->attendant = User::factory()->create()->assignRole('Atendente');
});

test('visitante vai para o login', function (): void {
    $this->get(route('rates.index'))->assertRedirect(route('login'));
});

test('só o gerente abre a tela de tarifas', function (): void {
    $this->actingAs($this->attendant)->get(route('rates.index'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('rates.index'))->assertOk()->assertSee('Econômico');
});

test('atendente não monta o componente', function (): void {
    Livewire::actingAs($this->attendant)->test(Index::class)->assertForbidden();
});

test('atendente não chama nenhuma ação direto', function (string $action, array $parameters): void {
    $component = Livewire::actingAs($this->manager)->test(Index::class);

    $this->actingAs($this->attendant);

    $component->call($action, ...($action === 'edit' ? [$this->category->id] : $parameters))->assertForbidden();

    expect(Category::query()->count())->toBe(1);
})->with([
    'nova categoria' => ['create', []],
    'abrir a edição' => ['edit', []],
    'acrescentar faixa' => ['addTier', []],
    'tirar faixa' => ['removeTier', [1]],
    'gravar' => ['save', []],
    'fechar o quadro' => ['dismiss', []],
    'só atualizar a tela' => ['$refresh', []],
]);

test('quem perde o papel com a tela aberta não grava o que digitou', function (): void {
    $component = Livewire::actingAs($this->manager)->test(Index::class)->call('edit', $this->category->id);

    $this->actingAs($this->attendant);

    $component->set('tiers.0.daily', '1,00')->assertForbidden();

    expect($this->category->rateTiers()->where('min_days', 1)->value('daily_cents'))->toBe(12_000);
});
