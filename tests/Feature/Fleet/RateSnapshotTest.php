<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Livewire\Rates\Index;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Database\Seeders\RolesSeeder;
use Livewire\Livewire;

test('mudar a tarifa depois da reserva não muda o valor combinado', function (): void {
    $this->travelTo('2027-01-05 08:00:00');
    $this->seed(RolesSeeder::class);
    $manager = User::factory()->create()->assignRole('Gerente');
    $vehicle = Vehicle::factory()->create();
    $period = new Period(new DateTimeImmutable('2027-01-10 10:00'), new DateTimeImmutable('2027-01-12 10:00'));
    $rental = resolve(RentalService::class)->reserve(Customer::factory()->create(), $vehicle, $period, $manager);
    $snapshot = $rental->rate_snapshot;

    Livewire::actingAs($manager)->test(Index::class)
        ->call('edit', $vehicle->category_id)
        ->set('tiers.0.daily', '999,00')
        ->call('save')
        ->assertHasNoErrors();

    expect($rental->refresh()->estimated_total_cents)->toBe(24_000)
        ->and($rental->rate_snapshot)->toBe($snapshot);

    $longer = new Period($period->start, new DateTimeImmutable('2027-01-13 10:00'));

    expect(resolve(RentalService::class)->reschedule($rental, $longer)->estimated_total_cents)->toBe(36_000);
});
