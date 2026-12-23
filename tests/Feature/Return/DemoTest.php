<?php

declare(strict_types=1);

use App\Domain\RentalStatus;
use App\Models\Fine;
use App\Models\Rental;
use App\Services\RentalService;
use Database\Seeders\DemoSeeder;

require_once __DIR__.'/../../Support/overlaps.php';

test('a demonstração traz locação encerrada com lançamentos, multa ligada e carro atrasado sobre uma reserva', function (): void {
    $this->seed(DemoSeeder::class);

    $closed = Rental::query()->with('charges')->where('status', RentalStatus::Closed)->get();
    $late = Rental::query()->where('status', RentalStatus::Open)->where('ends_at', '<=', now())->whereHas('inspections')->sole();
    $period = resolve(RentalService::class)->returnPeriod($late);

    expect($closed)->toHaveCount(3)
        ->and($closed->every(fn (Rental $rental): bool => $rental->total_cents === $rental->charges->sum('total_cents')))->toBeTrue()
        ->and($closed->every(fn (Rental $rental): bool => $rental->ends_at->isPast()))->toBeTrue()
        ->and(Fine::query()->whereNotNull('rental_id')->exists())->toBeTrue()
        ->and(Rental::query()->where('vehicle_id', $late->vehicle_id)->where('status', RentalStatus::Reserved)->where('starts_at', '<', $period->end)->count())->toBe(1)
        ->and(countOverlaps())->toBe(0);
});
