<?php

declare(strict_types=1);

/*
 * Base do roteiro E2E: além da demonstração, um carro retirado há 2 dias, 2 h e 30 min, para a
 * devolução ter hora extra a qualquer hora do dia. Passa pelos mesmos serviços da tela.
 */

use App\Domain\InspectionKind;
use App\Domain\Period;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('e2e')) {
    exit('preparar.php só roda com APP_ENV=e2e.'.PHP_EOL);
}

$pickedUpAt = CarbonImmutable::now()->subDays(2)->subMinutes(150);

CarbonImmutable::withTestNow($pickedUpAt, function () use ($pickedUpAt): void {
    $rentals = resolve(RentalService::class);
    $user = User::query()->firstOrFail();
    $vehicle = Vehicle::query()->where('model', 'Onix Plus')->firstOrFail();
    $customer = Customer::query()->orderBy('id')->firstOrFail();
    $rental = $rentals->pickUp($rentals->reserve($customer, $vehicle, new Period($pickedUpAt, $pickedUpAt->addDays(3)), $user));

    Inspection::query()->create([
        'rental_id' => $rental->id,
        'kind' => InspectionKind::Pickup,
        'odometer_km' => $vehicle->odometer_km,
        'fuel_eighths' => 8,
        'checklist' => ['spare_tire' => true, 'tools' => true, 'triangle' => true, 'documents' => true, 'mats' => true],
        'notes' => null,
        'user_id' => $user->id,
    ]);
});
