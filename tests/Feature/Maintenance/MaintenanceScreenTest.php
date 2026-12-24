<?php

declare(strict_types=1);

use App\Livewire\Maintenances\Index;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-05 08:00:00');
    $this->actingAs(User::factory()->create());
    $this->vehicle = Vehicle::factory()->create(['plate' => 'ABC1234', 'odometer_km' => 10_000, 'next_service_km' => 20_000]);
});

test('visitante vai para o login', function (string $route): void {
    auth()->logout();

    $this->get(route($route))->assertRedirect(route('login'));
})->with(['fleet.index', 'maintenances.index', 'fines.index']);

test('modelo com hífen não quebra no assunto de remarcar e concluir', function (): void {
    $this->vehicle->update(['brand' => 'Volkswagen', 'model' => 'T-Cross']);
    $maintenance = Maintenance::factory()->for($this->vehicle)->create(['kind' => 'Revisão']);

    $html = Livewire::test(Index::class)->call('edit', $maintenance->id)->html();

    expect(preg_match_all('~<p class="soft">\s*Revisão, Volkswagen <span class="whitespace-nowrap">T-Cross</span>~u', $html))->toBe(2);
});

test('agenda, remarca, conclui e lista pela tela', function (): void {
    $component = Livewire::test(Index::class)
        ->call('create')
        ->set(['vehicle_id' => (string) $this->vehicle->id, 'starts_at' => '2027-01-10T08:00', 'ends_at' => '2027-01-12T18:00', 'kind' => 'Revisão'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('dialog', '')
        ->assertSee('ABC-1234')
        ->assertSee('Agendada');

    $maintenance = Maintenance::query()->sole();

    $component->call('edit', $maintenance->id)
        ->assertSet('starts_at', '2027-01-10T08:00')
        ->set('ends_at', '2027-01-13T18:00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('13/01/2027 18:00');

    $this->travelTo('2027-01-11 09:00:00');

    $component->call('finish', $maintenance->id)
        ->assertSet('dialog', 'complete')
        ->set(['cost' => '350,00', 'odometer_km' => '10200'])
        ->call('complete')
        ->assertHasNoErrors()
        ->assertSet('dialog', '')
        ->set('show', 'done')
        ->assertSee('Concluída')
        ->assertSee('R$ 350,00');
});

test('concluir antes do início mostra a orientação e não abre o quadro', function (): void {
    $maintenance = Maintenance::factory()->for($this->vehicle)->create();

    Livewire::test(Index::class)->call('finish', $maintenance->id)
        ->assertSet('dialog', '')
        ->assertDispatched('toast', variant: 'danger', text: 'A manutenção ainda não começou: cancele ou remarque.');
});

test('conflito aparece no quadro e nada é gravado', function (): void {
    $rental = Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-11 10:00:00', 'ends_at' => '2027-01-13 10:00:00']);

    Livewire::test(Index::class)->call('create')
        ->set(['vehicle_id' => (string) $this->vehicle->id, 'starts_at' => '2027-01-10T08:00', 'ends_at' => '2027-01-12T18:00', 'kind' => 'Revisão'])
        ->call('save')
        ->assertHasErrors('ends_at')
        ->assertSet('dialog', 'schedule')
        ->assertSee('locação nº '.$rental->id);

    expect(Maintenance::query()->count())->toBe(0);
});

test('entrada inválida para na tela', function (array $input, string $field): void {
    Livewire::test(Index::class)->call('create')
        ->set([
            'vehicle_id' => (string) $this->vehicle->id, 'starts_at' => '2027-01-10T08:00',
            'ends_at' => '2027-01-12T18:00', 'kind' => 'Revisão', ...$input,
        ])
        ->call('save')
        ->assertHasErrors($field);

    expect(Maintenance::query()->count())->toBe(0);
})->with([
    'sem veículo' => [['vehicle_id' => ''], 'vehicle_id'],
    'data torta' => [['starts_at' => '10/01/2027'], 'starts_at'],
    'fim antes do início' => [['ends_at' => '2027-01-09T08:00'], 'ends_at'],
    'fim que já passou' => [['starts_at' => '2027-01-02T08:00', 'ends_at' => '2027-01-03T08:00'], 'ends_at'],
    'sem tipo' => [['kind' => ' '], 'kind'],
]);

test('cancela pela tela', function (): void {
    $maintenance = Maintenance::factory()->for($this->vehicle)->create();

    Livewire::test(Index::class)->call('cancel', $maintenance->id)->assertSee('Nenhuma manutenção em aberto');

    expect(Maintenance::query()->count())->toBe(0);
});

test('o alerta de revisão pega quem chegou ou passou da quilometragem', function (): void {
    Vehicle::factory()->create(['plate' => 'IGU1A11', 'odometer_km' => 30_000, 'next_service_km' => 30_000]);
    Vehicle::factory()->create(['plate' => 'PAS2B22', 'odometer_km' => 31_000, 'next_service_km' => 30_000]);
    Vehicle::factory()->create(['plate' => 'FAL3C33', 'odometer_km' => 29_999, 'next_service_km' => 30_000]);
    Vehicle::factory()->create(['plate' => 'SEM4D44', 'odometer_km' => 90_000, 'next_service_km' => null]);
    Vehicle::factory()->create(['plate' => 'OFF5E55', 'odometer_km' => 90_000, 'next_service_km' => 30_000, 'active' => false]);

    expect(Vehicle::query()->serviceDue()->orderBy('plate')->pluck('plate')->all())->toBe(['IGU1A11', 'PAS2B22']);

    Livewire::test(Index::class)->assertSee('Revisão vencida')->assertSee('IGU1A11')->assertSee('PAS2B22')->assertDontSee('FAL3C33');
});

test('a última manutenção da página 2 sai e a tela volta para a anterior', function (Closure $leave): void {
    $maintenances = Maintenance::factory()->count(21)
        ->sequence(fn (Sequence $sequence): array => ['starts_at' => now()->subDays(30 - $sequence->index), 'ends_at' => now()->addDay()])
        ->create();

    $component = Livewire::test(Index::class)->call('setPage', 2);
    $leave($component, $maintenances->last()->id);

    $component->assertHasNoErrors()
        ->assertDontSee('Nenhuma manutenção em aberto')
        ->assertSee($maintenances->first()->kind)
        ->assertSet('paginators.page', 1);

    expect(Maintenance::query()->whereNull('completed_at')->count())->toBe(20);
})->with([
    'cancelar' => [fn (Testable $component, int $id) => $component->call('cancel', $id)],
    'concluir' => [fn (Testable $component, int $id) => $component->call('finish', $id)->set('cost', '100,00')->call('complete')],
]);
