<?php

declare(strict_types=1);

/*
 * Base do roteiro E2E: além da demonstração, um carro retirado há 2 dias, 2 h e 30 min, para a
 * devolução ter hora extra a qualquer hora do dia. Passa pelos mesmos serviços da tela.
 *
 * Com o argumento "telas", entram também listas cheias, textos no tamanho máximo dos campos, fotos e
 * os estados que a demonstração não tem. É a base de telas.spec.js.
 */

use App\Domain\FineStatus;
use App\Domain\InspectionKind;
use App\Domain\Period;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CustomerPrivacy;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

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

if (($argv[1] ?? '') !== 'telas') {
    return;
}

$rentals = resolve(RentalService::class);
$user = User::query()->firstOrFail();
$today = CarbonImmutable::today();
$checklist = ['spare_tire' => true, 'tools' => true, 'triangle' => false, 'documents' => true, 'mats' => false];

$person = Customer::factory()->create([
    'name' => 'Maria Aparecida dos Santos Albuquerque Cavalcanti de Vasconcelos e Figueiredo Neta',
    'email' => 'maria.aparecida.albuquerque.vasconcelos.figueiredo@locacoes-corporativas.example.com',
]);
Customer::factory()->count(30)->create();
User::factory()->withTwoFactor()->create(['name' => 'Conta com Duas Etapas', 'email' => 'duas-etapas@example.com', 'password' => 'demonstracao'])->assignRole('Atendente');
User::factory()->create(['name' => 'Conta que Liga as Duas Etapas', 'email' => 'verificacao@example.com', 'password' => 'demonstracao'])->assignRole('Atendente');
User::factory()->create(['name' => $person->name, 'email' => $person->email, 'deactivated_at' => now()])->assignRole('Atendente');

$category = Category::factory()->create(['name' => 'Utilitário de carga com baú refrigerado e plataforma', 'extra_km_cents' => 123_456, 'fuel_eighth_cents' => 1_234_567]);
$category->rateTiers()->where('min_days', 1)->update(['daily_cents' => 123_456_789]);
$van = Vehicle::factory()->for($category)->create(['brand' => 'Mercedes-Benz', 'model' => 'Sprinter Furgão 417 CDI Extra Longo Teto Alto', 'color' => 'Branco polar perolizado', 'odometer_km' => 1_234_567, 'next_service_km' => 1_234_000]);
$fleet = Vehicle::factory()->count(24)->for($category)->sequence(fn ($sequence): array => ['brand' => 'Volkswagen', 'model' => 'T-Cross '.$sequence->index])->create();
$fleet[0]->update(['active' => false]);

// Na rua, com fotos, legenda e observação longas.
$photo = Storage::disk('local');
$pickup = CarbonImmutable::now()->subDay()->startOfHour();
$open = CarbonImmutable::withTestNow($pickup, fn () => $rentals->pickUp($rentals->reserve($person, $van, new Period($pickup, $pickup->addDays(6)), $user)));
$inspection = Inspection::query()->create(['rental_id' => $open->id, 'kind' => InspectionKind::Pickup, 'odometer_km' => $van->odometer_km, 'fuel_eighths' => 5, 'checklist' => $checklist, 'notes' => str_repeat('Risco comprido na porta traseira direita, do para-lama até a maçaneta, e amassado no teto. ', 6), 'user_id' => $user->id]);

foreach (['Frente', 'Traseira, com o para-choque encostado e a placa torta desde a última locação, sem outro dano aparente', null, 'Lateral direita'] as $index => $caption) {
    $image = imagecreatetruecolor(800, 600);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 90 + $index * 30, 110, 130));
    ob_start();
    imagejpeg($image);
    $photo->put("inspections/tela-{$index}.jpg", (string) ob_get_clean());
    $inspection->photos()->create(['path' => "inspections/tela-{$index}.jpg", 'caption' => $caption]);
}

// Barras de toda largura na linha do tempo, de uma hora a vários dias, e uma lista que passa de uma página.
$hour = $today->addDay()->setTime(8, 0);

foreach ([1, 3, 8, 14, 20, 26, 34, 42, 50] as $hours) {
    $rentals->reserve($person, $fleet[1], new Period($hour, $hour->addHours($hours)), $user);
    $hour = $hour->addHours($hours);
}

foreach ($fleet->slice(2, 14) as $index => $vehicle) {
    $rentals->reserve($person, $vehicle, new Period($today->addDays($index)->setTime(9, 0), $today->addDays($index + 3)->setTime(9, 0)), $user);
}

$rentals->cancel($rentals->reserve($person, $fleet[17], new Period($today->addDays(5), $today->addDays(6)), $user));

foreach ([[18, -3, -1, null], [19, -2, 2, null], [20, -1, 1, 0], [21, 0, 2, 0]] as [$index, $from, $to, $done]) {
    Maintenance::factory()->for($fleet[$index])->create(['starts_at' => $today->addDays($from), 'ends_at' => $today->addDays($to), 'kind' => 'Funilaria e pintura', 'description' => 'Troca do para-choque dianteiro, alinhamento das portas e polimento completo da lataria', 'completed_at' => is_null($done) ? null : now(), 'cost_cents' => is_null($done) ? null : 123_456_789]);
}

foreach ([[$open->id, FineStatus::Pending], [$open->id, FineStatus::Charged], [$open->id, FineStatus::Paid], [null, FineStatus::Pending]] as [$rental, $status]) {
    Fine::factory()->count(6)->for($van)->create(['rental_id' => $rental, 'status' => $status, 'amount_cents' => 293_470, 'admin_fee_cents' => 5_000, 'description' => 'Transitar em velocidade superior à máxima permitida para o local, medida por equipamento, em mais de 50%']);
}

resolve(CustomerPrivacy::class)->anonymize(Customer::factory()->create(['name' => 'Aaa Anonimizado']), $user);
