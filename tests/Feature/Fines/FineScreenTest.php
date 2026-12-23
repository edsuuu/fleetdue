<?php

declare(strict_types=1);

use App\Domain\FineStatus;
use App\Livewire\Fines\Index;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-02-01 08:00:00');
    config(['locadora.fine_admin_fee_cents' => 2_000]);
    $this->actingAs(User::factory()->create());
    $this->vehicle = Vehicle::factory()->create(['plate' => 'ABC1D23']);
    $this->filled = fn (array $values = []) => Livewire::test(Index::class)->call('create')->set([
        'plate' => 'abc1d23',
        'infraction_at' => '2027-01-30T15:00',
        'notice_number' => 'AIT123',
        'description' => 'Avanço de sinal',
        'amount' => '293,47',
        'due_on' => '2027-03-01',
        ...$values,
    ]);
});

test('lança pela placa e aponta a locação e o cliente, com a taxa padrão', function (): void {
    $customer = Customer::factory()->create(['name' => 'Cliente Inventado']);
    $rental = Rental::factory()->for($this->vehicle)->for($customer)->open()
        ->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-22 10:00:00']);

    ($this->filled)()
        ->assertSet('admin_fee', 'R$ 20,00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertDispatched('toast', text: sprintf('Multa lançada na locação nº %d, de Cliente Inventado.', $rental->id))
        ->assertSee('Cliente Inventado')
        ->assertSee('R$ 313,47');

    expect(Fine::query()->sole()->only(['rental_id', 'amount_cents', 'admin_fee_cents']))
        ->toBe(['rental_id' => $rental->id, 'amount_cents' => 29_347, 'admin_fee_cents' => 2_000]);
});

test('sem locação na data a tela diz isso', function (): void {
    ($this->filled)(['admin_fee' => ''])->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', text: 'Multa lançada: sem locação no momento da infração.')
        ->assertSee('Sem locação no momento');

    expect(Fine::query()->sole()->admin_fee_cents)->toBe(0);
});

test('entrada inválida para na tela', function (array $input, string $field): void {
    ($this->filled)($input)->call('save')->assertHasErrors($field);

    expect(Fine::query()->count())->toBe(0);
})->with([
    'placa torta' => [['plate' => 'AB'], 'plate'],
    'placa de fora da frota' => [['plate' => 'ZZZ9Z99'], 'plate'],
    'infração no futuro' => [['infraction_at' => '2027-02-02T10:00'], 'infraction_at'],
    'data torta' => [['infraction_at' => 'ontem'], 'infraction_at'],
    'sem auto' => [['notice_number' => ' '], 'notice_number'],
    'sem descrição' => [['description' => ''], 'description'],
    'valor zero' => [['amount' => '0'], 'amount'],
    'taxa que não é dinheiro' => [['admin_fee' => 'vinte'], 'admin_fee'],
    'vencimento torto' => [['due_on' => '01/03/2027'], 'due_on'],
]);

test('auto de infração repetido é recusado', function (): void {
    Fine::factory()->create(['notice_number' => 'AIT123']);

    ($this->filled)()->call('save')->assertHasErrors('notice_number');

    expect(Fine::query()->count())->toBe(1);
});

test('repassa, quita, exclui e filtra pela tela', function (): void {
    $rental = Rental::factory()->for($this->vehicle)->open()->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-22 10:00:00']);
    $fine = Fine::factory()->for($this->vehicle)->for($rental)->create(['notice_number' => 'LIGADA1']);
    $loose = Fine::factory()->for($this->vehicle)->create(['notice_number' => 'SOLTA1']);

    Livewire::test(Index::class)
        ->call('charge', $fine->id)->assertSee('Repassada')
        ->call('pay', $fine->id)
        ->call('discard', $loose->id)->assertDontSee('SOLTA1')
        ->call('charge', $fine->id)->assertDispatched('toast', variant: 'danger')
        ->set('filter', 'pending')->assertSee('Nenhuma multa com esse estado')
        ->set('filter', 'paid')->assertSee('LIGADA1');

    expect($fine->refresh()->status)->toBe(FineStatus::Paid)
        ->and(Fine::query()->count())->toBe(1);
});

test('a última multa da página 2 sai e a tela volta para a anterior', function (string $filter, string $action): void {
    $rental = Rental::factory()->for($this->vehicle)->open()->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-22 10:00:00']);
    $fines = Fine::factory()->count(21)->for($this->vehicle)->for($rental)->create();

    Livewire::test(Index::class)->set('filter', $filter)->call('setPage', 2)
        ->call($action, $fines->first()->id)
        ->assertDontSee('Nenhuma multa')
        ->assertSee($fines->last()->notice_number)
        ->assertSet('paginators.page', 1);
})->with([
    'excluir' => ['', 'discard'],
    'repassar com o filtro em pendente' => ['pending', 'charge'],
]);
