<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Livewire\Availability\Timeline;
use App\Livewire\Rentals\Show;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\VehicleSchedule;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-10 08:00:00');
    $this->vehicle = Vehicle::factory()->create();
    $this->rental = Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-15 10:00:00', 'ends_at' => '2027-01-17 10:00:00']);
});

function openRental(Rental $rental): Testable
{
    return Livewire::actingAs(User::factory()->create())->test(Show::class, ['rentalId' => $rental->id]);
}

test('visitante vai para o login e número que não existe dá 404', function (): void {
    $this->get('/locacoes/'.$this->rental->id)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get('/locacoes/999999')->assertNotFound();
});

test('a ficha mostra o que foi combinado, sem CPF', function (): void {
    $customer = Customer::factory()->create(['name' => 'Cliente Inventado', 'cpf' => '12345678909']);
    $this->rental->update(['customer_id' => $customer->id]);

    $this->actingAs(User::factory()->create())->get(route('rentals.show', $this->rental->id))
        ->assertOk()
        ->assertSee('Cliente Inventado')
        ->assertSee('15/01/2027 10:00')
        ->assertSee('17/01/2027 10:00')
        ->assertSee('R$ 240,00')
        ->assertSee('R$ 120,00')
        ->assertSee('Alterar período')
        ->assertSee('Trocar veículo')
        ->assertSee('Cancelar reserva')
        ->assertDontSee('456.789');
});

test('a ficha, a retirada e a devolução trazem a faixa só do carro da locação, com a barra marcada', function (): void {
    $other = Vehicle::factory()->create();
    $neighbour = Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-21 10:00:00']);
    Rental::factory()->for($other)->create(['starts_at' => '2027-01-15 10:00:00', 'ends_at' => '2027-01-17 10:00:00']);

    foreach (['rentals.show', 'rentals.pickup', 'rentals.return'] as $route) {
        $html = (string) $this->actingAs(User::factory()->create())->get(route($route, $this->rental->id))->assertOk()->getContent();

        preg_match_all('/<a[^>]*class="timeline-bar[^>]*>/', $html, $bars);

        expect($bars[0])->toHaveCount(2)
            ->and($bars[0][0])->toContain(route('rentals.show', $this->rental->id), 'aria-current="true"')
            ->and($bars[0][1])->toContain(route('rentals.show', $neighbour->id))->not->toContain('aria-current')
            ->and($html)->not->toContain('id="regua"')->not->toContain('timeline-legend');
    }
});

test('trocar o carro na ficha troca a faixa', function (): void {
    $other = Vehicle::factory()->create();
    $strip = Livewire::actingAs(User::factory()->create())->test(Timeline::class, ['rentalId' => $this->rental->id]);
    expect(collect($strip->viewData('rows')->items())->pluck('vehicle_id')->all())->toBe([$this->vehicle->id]);

    openRental($this->rental)->set('vehicle_id', (string) $other->id)->call('swap')->assertHasNoErrors()->assertDispatched('rental-changed');

    $strip->dispatch('rental-changed');
    expect(collect($strip->viewData('rows')->items())->pluck('vehicle_id')->all())->toBe([$other->id]);
});

test('a faixa de locação que já acabou, ou que está longe, começa no dia dela', function (string $status, string $from, string $to, string $first, bool $showsNow): void {
    $this->rental->update(['status' => $status, 'starts_at' => $from, 'ends_at' => $to]);

    $strip = Livewire::actingAs(User::factory()->create())->test(Timeline::class, ['rentalId' => $this->rental->id]);

    expect($strip->viewData('days')[0]['date'])->toBe($first)
        ->and(is_null($strip->viewData('now')))->toBe(! $showsNow)
        ->and($strip->viewData('rows')->items()[0]['bars'][0]['current'])->toBeTrue();
})->with([
    'encerrada no mês passado' => ['closed', '2026-12-01 10:00:00', '2026-12-03 10:00:00', '2026-12-01', false],
    'reservada para depois da janela' => ['reserved', '2027-02-01 10:00:00', '2027-02-03 10:00:00', '2027-02-01', false],
    'atrasada desde o mês passado' => ['open', '2026-12-01 10:00:00', '2026-12-03 10:00:00', '2027-01-10', true],
]);

test('alterar período grava o novo valor estimado', function (): void {
    openRental($this->rental)
        ->assertSet('starts_at', '2027-01-15T10:00')
        ->set('ends_at', '2027-01-18T10:00')
        ->call('reschedule')
        ->assertHasNoErrors()
        ->assertDispatched('toast', variant: 'success');

    expect($this->rental->refresh()->ends_at->format('d/m H:i'))->toBe('18/01 10:00')
        ->and($this->rental->estimated_total_cents)->toBe(36_000);
});

test('conflito diz qual ocupação está no caminho e não grava', function (): void {
    $workshop = Maintenance::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-18 08:00:00', 'ends_at' => '2027-01-19 18:00:00']);

    openRental($this->rental)
        ->set('ends_at', '2027-01-18T10:00')
        ->call('reschedule')
        ->assertHasErrors('ends_at')
        ->assertSee(sprintf('ocupado por manutenção nº %d de 18/01/2027 08:00 a 19/01/2027 18:00', $workshop->id));

    expect($this->rental->refresh()->ends_at->format('d/m H:i'))->toBe('17/01 10:00');
});

test('reserva cujo início já passou pode ganhar novo fim, mas não um início antigo', function (): void {
    $this->travelTo('2027-01-16 09:00:00');

    openRental($this->rental)->set('ends_at', '2027-01-18T10:00')->call('reschedule')->assertHasNoErrors();

    openRental($this->rental)->set('starts_at', '2027-01-14T10:00')->call('reschedule')->assertHasErrors('starts_at');

    openRental($this->rental)->set('ends_at', '2027-01-16T08:00')->call('reschedule')->assertHasErrors('ends_at');
});

test('ficha aberta antes não desfaz o período que outra pessoa gravou', function (): void {
    $stale = openRental($this->rental);

    openRental($this->rental)->set('ends_at', '2027-01-20T10:00')->call('reschedule')->assertHasNoErrors();

    $stale->set('starts_at', '2027-01-15T12:00')
        ->call('reschedule')
        ->assertHasErrors('rental')
        ->assertSee('mudou depois que a ficha foi aberta')
        ->assertSet('ends_at', '2027-01-20T10:00');

    expect($this->rental->refresh()->starts_at->format('H:i'))->toBe('10:00')
        ->and($this->rental->ends_at->format('d/m'))->toBe('20/01');
});

test('a troca só oferece carro livre no período inteiro', function (): void {
    $free = Vehicle::factory()->create();
    $busy = Vehicle::factory()->create();
    Rental::factory()->for($busy)->create(['starts_at' => '2027-01-16 10:00:00', 'ends_at' => '2027-01-20 10:00:00']);
    $shop = Vehicle::factory()->create();
    Maintenance::factory()->for($shop)->create(['starts_at' => '2027-01-17 09:00:00', 'ends_at' => '2027-01-17 12:00:00']);
    Vehicle::factory()->create(['active' => false]);
    $late = Vehicle::factory()->create();
    Rental::factory()->for($late)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 10:00:00']);

    $options = fn (): array => array_column(openRental($this->rental)->viewData('options'), 'id');

    expect($options())->toBe([$free->id, $late->id]);

    $this->travelTo('2027-01-10 10:00:00');

    expect($options())->toBe([$free->id]);
});

test('trocar para carro livre grava e mantém o valor; para carro ocupado, recusa', function (): void {
    $free = Vehicle::factory()->create();
    $busy = Vehicle::factory()->create();
    $other = Rental::factory()->for($busy)->create(['starts_at' => '2027-01-16 10:00:00', 'ends_at' => '2027-01-20 10:00:00']);

    openRental($this->rental)
        ->set('vehicle_id', (string) $busy->id)
        ->call('swap')
        ->assertHasErrors('vehicle_id')
        ->assertSee('ocupado por locação nº '.$other->id);

    openRental($this->rental)->call('swap')->assertHasErrors('vehicle_id');

    openRental($this->rental)->set('vehicle_id', (string) $free->id)->call('swap')->assertHasNoErrors()->assertDispatched('toast');

    expect($this->rental->refresh()->vehicle_id)->toBe($free->id)
        ->and($this->rental->estimated_total_cents)->toBe(24_000);
});

test('cancelar libera o período na hora', function (): void {
    openRental($this->rental)->call('cancel')->assertHasNoErrors()->assertSee('Cancelada')->assertDontSee('Alterar período');

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Cancelled)
        ->and(resolve(VehicleSchedule::class)->conflicts($this->vehicle->id, new Period($this->rental->starts_at, $this->rental->ends_at)))->toBeEmpty();
});

test('quem cancelou em outra aba deixa esta avisada', function (): void {
    $stale = openRental($this->rental);

    openRental($this->rental)->call('cancel');

    $stale->call('cancel')->assertHasErrors('rental')->assertSee('locação já cancelada');
});

test('locação que saiu não oferece mudança', function (string $status): void {
    $this->rental->update(['status' => $status, 'contracted_ends_at' => $this->rental->ends_at]);

    openRental($this->rental)
        ->assertDontSee('Alterar período')
        ->assertDontSee('Trocar veículo')
        ->assertDontSee('Cancelar reserva');
})->with(['open', 'closed', 'cancelled']);
