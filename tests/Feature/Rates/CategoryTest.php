<?php

declare(strict_types=1);

use App\Livewire\Rates\Index;
use App\Models\Category;
use App\Models\RateTier;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('Gerente'));
    $this->filled = fn (array $values = []) => Livewire::test(Index::class)->call('create')->set([
        'name' => 'Econômico',
        'km_per_day' => '100',
        'extra_km' => '0,90',
        'fuel_eighth' => '35,00',
        'tiers' => [['min_days' => '1', 'daily' => '1.234,56'], ['min_days' => '7', 'daily' => '100']],
        ...$values,
    ]);
});

test('grava a categoria com os valores em reais virando centavos', function (): void {
    ($this->filled)()->call('save')->assertHasNoErrors()->assertSet('showForm', false);

    $category = Category::query()->sole();

    expect($category->only(['name', 'km_per_day', 'extra_km_cents', 'fuel_eighth_cents']))
        ->toBe(['name' => 'Econômico', 'km_per_day' => 100, 'extra_km_cents' => 90, 'fuel_eighth_cents' => 3_500])
        ->and($category->rateTiers()->orderBy('min_days')->pluck('daily_cents', 'min_days')->all())
        ->toBe([1 => 123_456, 7 => 10_000]);
});

test('franquia em branco é quilometragem livre', function (): void {
    ($this->filled)(['km_per_day' => '', 'extra_km' => ''])->call('save')->assertHasNoErrors();

    expect(Category::query()->sole()->only(['km_per_day', 'extra_km_cents']))->toBe(['km_per_day' => null, 'extra_km_cents' => 0]);
});

test('entrada inválida não grava nada', function (array $input, string $field): void {
    ($this->filled)($input)->call('save')->assertHasErrors($field);

    expect(Category::query()->count())->toBe(0);
})->with([
    'sem nome' => [['name' => '   '], 'name'],
    'sem faixa de 1 dia' => [['tiers' => [['min_days' => '2', 'daily' => '100']]], 'tiers'],
    'sem faixa nenhuma' => [['tiers' => []], 'tiers'],
    'faixa repetida' => [['tiers' => [['min_days' => '1', 'daily' => '100'], ['min_days' => '1', 'daily' => '90']]], 'tiers.0.min_days'],
    'faixa de zero dia' => [['tiers' => [['min_days' => '0', 'daily' => '100']]], 'tiers.0.min_days'],
    'diária zerada' => [['tiers' => [['min_days' => '1', 'daily' => '0']]], 'tiers.0.daily'],
    'diária que não é dinheiro' => [['tiers' => [['min_days' => '1', 'daily' => '10.5']]], 'tiers.0.daily'],
    'diária absurda' => [['tiers' => [['min_days' => '1', 'daily' => '999999999999']]], 'tiers.0.daily'],
    'km negativo' => [['km_per_day' => '-1'], 'km_per_day'],
    'combustível negativo' => [['fuel_eighth' => '-5'], 'fuel_eighth'],
]);

test('nome repetido é recusado, e a própria categoria pode manter o nome', function (): void {
    ($this->filled)()->call('save')->assertHasNoErrors();
    ($this->filled)()->call('save')->assertHasErrors('name');

    Livewire::test(Index::class)->call('edit', Category::query()->sole()->id)->call('save')->assertHasNoErrors();
});

test('editar muda, acrescenta e tira faixas, e a auditoria registra cada uma', function (): void {
    config(['audit.console' => true]);
    ($this->filled)()->call('save');
    $category = Category::query()->sole();

    Livewire::test(Index::class)
        ->call('edit', $category->id)
        ->assertSet('tiers.0.daily', 'R$ 1.234,56')
        ->call('addTier')
        ->set('tiers.2', ['min_days' => '30', 'daily' => '80'])
        ->call('removeTier', 1)
        ->set('tiers.0.daily', '110')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->rateTiers()->orderBy('min_days')->pluck('daily_cents', 'min_days')->all())->toBe([1 => 11_000, 30 => 8_000])
        ->and(DB::table('audits')->where('auditable_type', RateTier::class)->pluck('event')->all())
        ->toContain('created', 'updated', 'deleted');
});

test('a faixa de 1 dia não sai pelo botão', function (): void {
    Livewire::test(Index::class)->call('create')->call('removeTier', 0)->assertCount('tiers', 1);
});

test('sem categoria a tela ensina o primeiro passo', function (): void {
    Livewire::test(Index::class)->assertSee('Nenhuma categoria ainda');
});

test('o quadro aberto antes não desfaz a tarifa que outro gerente gravou', function (): void {
    ($this->filled)()->call('save');
    $category = Category::query()->sole();
    $component = Livewire::test(Index::class)->call('edit', $category->id);

    Livewire::test(Index::class)->call('edit', $category->id)->set('tiers.0.daily', '999,00')->call('save');

    $component->set('km_per_day', '200')->call('save')
        ->assertHasErrors('tiers')
        ->assertSee('mudou enquanto o quadro estava aberto');

    expect($category->rateTiers()->where('min_days', 1)->value('daily_cents'))->toBe(99_900)
        ->and($category->refresh()->km_per_day)->toBe(100);

    $component->call('edit', $category->id)->set('km_per_day', '200')->call('save')->assertHasNoErrors();

    expect($category->refresh()->km_per_day)->toBe(200);
});
