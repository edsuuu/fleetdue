<?php

declare(strict_types=1);

use App\Domain\InspectionKind;
use App\Domain\RentalStatus;
use App\Livewire\Return\Form;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\RentalCharge;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/photo.php';
require_once __DIR__.'/../../Support/overlaps.php';

beforeEach(function (): void {
    Storage::fake('local');
    // Com o relógio viajado, a limpeza do Livewire veria o envio recém-gravado como velho e o apagaria.
    config(['livewire.temporary_file_upload.cleanup' => false]);
    $this->travelTo('2027-01-12 13:00:00');
    $this->vehicle = Vehicle::factory()->create(['odometer_km' => 10_000]);
    $this->rental = Rental::factory()->for($this->vehicle)->open()->create([
        'starts_at' => '2027-01-10 10:00:00',
        'ends_at' => '2027-01-12 10:00:00',
    ]);
    Inspection::factory()->for($this->rental)->create(['odometer_km' => 10_000, 'fuel_eighths' => 8, 'notes' => 'Risco na porta.']);
});

function returnForm(Rental $rental, int $photos = 0): Testable
{
    $form = Livewire::actingAs(User::factory()->create())->test(Form::class, ['rentalId' => $rental->id]);

    for ($count = 0; $count < $photos; $count++) {
        $form->set('photo', testPhoto());
    }

    return $form;
}

function filledReturnForm(Rental $rental): Testable
{
    return returnForm($rental, 4)->set('odometer_km', '10350')->set('fuel_eighths', '5')->set('checklist', ['spare_tire']);
}

test('devolver com avaria mostra a prévia, grava a vistoria e leva à ficha com os lançamentos', function (): void {
    filledReturnForm($this->rental)
        ->assertSee(['10000 km', 'Risco na porta.'])
        ->assertSee('R$ 645,00')
        ->call('addDamage')
        ->set('damages.0.description', 'Para-choque quebrado')
        ->set('damages.0.amount', '150,00')
        ->assertSee('R$ 795,00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('rentals.show', $this->rental->id));

    $rental = $this->rental->refresh();
    $inspection = Inspection::query()->with('photos')->where('kind', InspectionKind::Return)->sole();

    expect($rental->status)->toBe(RentalStatus::Closed)
        ->and($rental->total_cents)->toBe(79_500)
        ->and($inspection->only(['rental_id', 'odometer_km', 'fuel_eighths']))->toBe(['rental_id' => $rental->id, 'odometer_km' => 10_350, 'fuel_eighths' => 5])
        ->and($inspection->photos)->toHaveCount(4)
        ->and(Storage::disk('local')->allFiles('inspections'))->toHaveCount(4)
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_350);

    $this->get(route('rentals.show', $rental->id))
        ->assertOk()
        ->assertSee(['Carro devolvido', 'Total devido', 'R$ 795,00', 'Para-choque quebrado', 'Horas extras', 'Quilômetros excedentes', 'Devolução, 12/01/2027 13:00'])
        ->assertSee(route('photos.show', $inspection->photos->first()))
        ->assertDontSee(route('rentals.return', $rental->id));
});

test('vistoria incompleta, km para trás e avaria sem valor não fecham nada', function (): void {
    returnForm($this->rental, 3)
        ->call('addDamage')
        ->call('save')
        ->assertHasErrors(['odometer_km', 'fuel_eighths', 'photos', 'damages.0.description', 'damages.0.amount'])
        ->set('odometer_km', '10000')
        ->assertHasNoErrors('odometer_km')
        ->set('odometer_km', '9999')
        ->set('damages.0.amount', '0')
        ->call('save')
        ->assertHasErrors(['odometer_km', 'damages.0.amount'])
        ->assertSee('O carro saiu com 10000 km')
        ->call('removeDamage', 0)
        ->assertCount('damages', 0);

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Open)
        ->and(RentalCharge::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('inspections'))->toBeEmpty();
});

test('a tela lista cada ocupação que o atraso alcançou e só fecha com a decisão de todas', function (): void {
    $customer = Customer::factory()->create(['name' => 'Cliente Seguinte']);
    $reservation = Rental::factory()->for($customer)->for($this->vehicle)->create(['starts_at' => '2027-01-12 12:00:00', 'ends_at' => '2027-01-14 12:00:00']);
    $maintenance = Maintenance::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-12 10:30:00', 'ends_at' => '2027-01-12 11:30:00', 'kind' => 'Pneus']);
    $free = Vehicle::factory()->create();
    $busy = Vehicle::factory()->create();
    Rental::factory()->for($busy)->create(['starts_at' => '2027-01-13 12:00:00', 'ends_at' => '2027-01-15 12:00:00']);

    $form = filledReturnForm($this->rental)
        ->assertSee(['Reserva nº '.$reservation->id, 'Cliente Seguinte', 'Manutenção nº '.$maintenance->id, 'Pneus'])
        ->assertSeeHtml(sprintf('value="swap-%d"', $free->id))
        ->assertDontSeeHtml(sprintf('value="swap-%d"', $busy->id))
        ->call('save')
        ->assertHasErrors(['decisions.rental-'.$reservation->id, 'decisions.maintenance-'.$maintenance->id])
        ->set('decisions.maintenance-'.$maintenance->id, 'postpone')
        ->set('decisions.rental-'.$reservation->id, 'swap-'.$busy->id)
        ->call('save')
        ->assertHasErrors('decisions.rental-'.$reservation->id)
        ->assertHasNoErrors('decisions.maintenance-'.$maintenance->id);

    expect($maintenance->refresh()->starts_at->format('H:i'))->toBe('10:30')->and($this->rental->refresh()->status)->toBe(RentalStatus::Open);

    $form->set('decisions.rental-'.$reservation->id, 'swap-'.$free->id)->call('save')->assertHasNoErrors();

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Closed)
        ->and($reservation->refresh()->vehicle_id)->toBe($free->id)
        ->and($maintenance->refresh()->starts_at->format('H:i'))->toBe('13:00')
        ->and(countOverlaps())->toBe(0);
});

test('cancelar pela tela resolve reserva e manutenção', function (): void {
    $reservation = Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-12 12:00:00', 'ends_at' => '2027-01-14 12:00:00']);
    $maintenance = Maintenance::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-12 10:30:00', 'ends_at' => '2027-01-12 11:30:00']);

    filledReturnForm($this->rental)
        ->set('decisions.rental-'.$reservation->id, 'cancel')
        ->set('decisions.maintenance-'.$maintenance->id, 'cancel')
        ->call('save')
        ->assertHasNoErrors();

    expect($reservation->refresh()->status)->toBe(RentalStatus::Cancelled)
        ->and(Maintenance::query()->count())->toBe(0)
        ->and(countOverlaps())->toBe(0);
});

test('falha na gravação desfaz o fechamento e apaga as fotos regravadas', function (): void {
    DB::unprepared("CREATE TRIGGER falha BEFORE INSERT ON inspection_photos BEGIN SELECT RAISE(ABORT, 'falha de teste'); END");

    filledReturnForm($this->rental)->call('save')->assertHasErrors('form')->assertSee('Nada foi salvo');

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Open)
        ->and($this->rental->ends_at->format('d H:i'))->toBe('12 10:00')
        ->and(RentalCharge::query()->count())->toBe(0)
        ->and(Inspection::query()->count())->toBe(1)
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_000)
        ->and(Storage::disk('local')->allFiles('inspections'))->toBeEmpty();
});

test('duas abas fecham uma vez só', function (): void {
    $first = filledReturnForm($this->rental);
    $second = filledReturnForm($this->rental);

    $first->call('save')->assertHasNoErrors();
    $second->call('save')->assertHasErrors('form')->assertSee('não está na rua');

    expect(Inspection::query()->where('kind', InspectionKind::Return)->count())->toBe(1)
        ->and(RentalCharge::query()->where('kind', 'daily')->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('inspections'))->toHaveCount(4);
});

test('no minuto da retirada a tela avisa e recusa', function (): void {
    $this->travelTo('2027-01-10 10:00:30');

    filledReturnForm($this->rental)
        ->assertSee('exige ao menos um minuto depois da retirada')
        ->call('save')
        ->assertHasErrors('form');

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Open);
});

test('a tela exige login, a ficha leva a ela e só carro na rua tem formulário', function (): void {
    $this->get(route('rentals.return', $this->rental->id))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('rentals.return', $this->rental->id))->assertOk()->assertSee('Atrasada');
    $this->get(route('rentals.show', $this->rental->id))->assertSee(route('rentals.return', $this->rental->id));
    $this->get('/locacoes/999999/devolucao')->assertNotFound();

    $reserved = Rental::factory()->create();
    $this->get(route('rentals.show', $reserved->id))->assertDontSee(route('rentals.return', $reserved->id));
    $this->get(route('rentals.return', $reserved->id))->assertOk()->assertDontSee('type="file"', false)->assertSee('não está na rua');
});

test('a multa da locação aparece na ficha', function (): void {
    Fine::factory()->for($this->vehicle)->for($this->rental)->create(['notice_number' => 'AUTO123', 'amount_cents' => 13_016, 'admin_fee_cents' => 1_000]);

    $this->actingAs(User::factory()->create())->get(route('rentals.show', $this->rental->id))->assertSee(['AUTO123', 'R$ 140,16', 'Pendente']);
});
