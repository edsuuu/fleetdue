<?php

declare(strict_types=1);

/*
 * Um atendente disputando o carro: php reserve-worker.php CLIENTE VEICULO USUARIO INSTANTE
 * O banco vem de DB_DATABASE. Saída: "reservou", "ocupado" ou a classe do erro inesperado.
 */
use App\Domain\Period;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Sleep;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $customerId, $vehicleId, $userId, $startAt] = $argv;

$customer = Customer::query()->findOrFail((int) $customerId);
$vehicle = Vehicle::query()->findOrFail((int) $vehicleId);
$user = User::query()->findOrFail((int) $userId);
$period = new Period(new DateTimeImmutable('+10 days 10:00'), new DateTimeImmutable('+12 days 10:00'));

Sleep::usleep((int) max(0, ((float) $startAt - microtime(true)) * 1_000_000));

try {
    $app->make(RentalService::class)->reserve($customer, $vehicle, $period, $user);
    echo 'reservou';
} catch (VehicleUnavailableException) {
    echo 'ocupado';
} catch (Throwable $exception) {
    echo $exception::class.': '.$exception->getMessage();
}
