<?php

declare(strict_types=1);

use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Pickup\Form;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/photo.php';

beforeEach(function (): void {
    Storage::fake('local');
    // Com o relógio viajado, a limpeza do Livewire veria o envio recém-gravado como velho e o apagaria.
    config(['livewire.temporary_file_upload.cleanup' => false]);
    $this->travelTo('2027-01-10 10:30:00');
    $this->user = User::factory()->create();
    $this->customer = Customer::factory()->create(['cnh_expires_on' => '2029-05-01']);
    $this->vehicle = Vehicle::factory()->create(['odometer_km' => 10_000]);
    $this->rental = Rental::factory()->for($this->customer)->for($this->vehicle)->create([
        'starts_at' => '2027-01-10 10:00:00',
        'ends_at' => '2027-01-12 10:00:00',
    ]);
});

function pickupForm(Rental $rental, int $photos = 4): Testable
{
    $form = Livewire::actingAs(User::factory()->create())->test(Form::class, ['rentalId' => $rental->id]);

    for ($count = 0; $count < $photos; $count++) {
        $form->set('photo', testPhoto());
    }

    return $form;
}

function filledPickupForm(Rental $rental, int $photos = 4): Testable
{
    return pickupForm($rental, $photos)
        ->set('odometer_km', '10500')
        ->set('fuel_eighths', '6')
        ->set('checklist', ['spare_tire', 'documents']);
}

test('retirada em aberto grava vistoria, fotos, período real e fim combinado', function (): void {
    $form = filledPickupForm($this->rental);
    $first = $form->get('photos')[0];

    $form->set('captions.'.pathinfo($first, PATHINFO_FILENAME), 'Frente')
        ->set('notes', 'Risco no para-choque.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('rentals.contract', $this->rental->id));

    $rental = $this->rental->refresh();
    $inspection = Inspection::query()->with('photos')->sole();

    expect($rental->status)->toBe(RentalStatus::Open)
        ->and($rental->starts_at->format('d/m H:i'))->toBe('10/01 10:30')
        ->and($rental->ends_at->format('d/m H:i'))->toBe('12/01 10:00')
        ->and($rental->contracted_ends_at?->format('d/m H:i'))->toBe('12/01 10:00')
        ->and($rental->estimated_total_cents)->toBe(24_000)
        ->and($inspection->only(['rental_id', 'odometer_km', 'fuel_eighths', 'notes']))->toBe(['rental_id' => $rental->id, 'odometer_km' => 10_500, 'fuel_eighths' => 6, 'notes' => 'Risco no para-choque.'])
        ->and($inspection->checklist)->toBe(['spare_tire' => true, 'tools' => false, 'triangle' => false, 'documents' => true, 'mats' => false])
        ->and($inspection->photos)->toHaveCount(4)
        ->and($inspection->photos->first()?->caption)->toBe('Frente')
        ->and(Storage::disk('local')->allFiles('inspections'))->toHaveCount(4);
});

test('cada foto escolhida entra na lista e pode sair dela', function (): void {
    $form = pickupForm($this->rental, 2)->assertCount('photos', 2)->assertSet('photo', null);

    $form->call('removePhoto', $form->get('photos')[0])->assertCount('photos', 1);
});

test('o campo de arquivo é simples e abre a câmera', function (): void {
    $html = pickupForm($this->rental, 0)->assertSee('capture="environment"', false)->html();

    expect($html)->toContain('type="file"')->not->toContain('multiple');
});

test('o navegador não escolhe arquivo: a lista de fotos é travada', function (): void {
    pickupForm($this->rental, 0)->set('photos', ['../../.env']);
})->throws(Exception::class, 'locked');

test('arquivo que não é foto e foto além do máximo não entram', function (): void {
    config(['locadora.max_photos' => 2]);

    pickupForm($this->rental, 0)
        ->set('photo', UploadedFile::fake()->createWithContent('foto.jpg', 'texto'))
        ->assertHasErrors('photo')
        ->assertSee('JPEG, PNG ou WebP')
        ->assertCount('photos', 0)
        ->set('photo', testPhoto())
        ->set('photo', testPhoto())
        ->assertHasNoErrors()
        ->set('photo', testPhoto())
        ->assertHasErrors('photo')
        ->assertCount('photos', 2);
});

test('envio que falha no servidor vira mensagem clara', function (): void {
    pickupForm($this->rental, 0)
        ->call('_uploadErrored', 'photo', null, false)
        ->assertHasErrors('photo')
        ->assertSee('A foto não foi enviada');
});

test('limite do PHP menor que o da aplicação aparece antes do envio', function (): void {
    config(['locadora.max_photo_kb' => 4 * 1024 * 1024]);
    pickupForm($this->rental, 0)->assertSee('php artisan locadora:servir');

    config(['locadora.max_photo_kb' => 1]);
    pickupForm($this->rental, 0)->assertDontSee('php artisan locadora:servir');
});

test('a vistoria exige km, combustível e o mínimo de fotos', function (): void {
    pickupForm($this->rental, 3)
        ->call('save')
        ->assertHasErrors(['odometer_km', 'fuel_eighths', 'photos']);

    filledPickupForm($this->rental)
        ->set('odometer_km', '9999')
        ->set('fuel_eighths', '9')
        ->call('save')
        ->assertHasErrors(['odometer_km', 'fuel_eighths']);

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Reserved)->and(Inspection::query()->count())->toBe(0);
});

test('sem CNH válida até o fim do período não há retirada', function (?string $number, ?string $expires, string $message): void {
    $this->customer->update(['cnh_number' => $number, 'cnh_expires_on' => $expires]);

    filledPickupForm($this->rental)
        ->assertSee($message)
        ->call('save')
        ->assertHasErrors('form');

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Reserved)
        ->and(Storage::disk('local')->allFiles('inspections'))->toBeEmpty();
})->with([
    'sem número' => [null, '2029-05-01', 'Cadastro sem CNH'],
    'sem validade' => ['12345678901', null, 'Cadastro sem CNH'],
    'vencida' => ['12345678901', '2027-01-09', 'A CNH do cliente vence em 09/01/2027'],
    'vence durante a locação' => ['12345678901', '2027-01-11', 'A CNH do cliente vence em 11/01/2027'],
]);

test('CNH que vence no dia do fim ainda vale', function (): void {
    $this->customer->update(['cnh_expires_on' => '2027-01-12']);

    filledPickupForm($this->rental)->call('save')->assertHasNoErrors();
});

test('reserva retirada depois do fim pede novo fim e conclui com ele', function (): void {
    $this->travelTo('2027-01-12 11:00:00');

    expect(fn () => resolve(RentalService::class)->pickUp($this->rental))->toThrow(OperationRefusedException::class, 'novo fim');

    filledPickupForm($this->rental)
        ->assertSee('Novo fim')
        ->call('save')
        ->assertHasErrors('ends_at')
        ->set('ends_at', '2027-01-12T10:00')
        ->call('save')
        ->assertHasErrors('ends_at')
        ->set('ends_at', '2027-01-15T11:00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('rentals.contract', $this->rental->id));

    $rental = $this->rental->refresh();

    expect($rental->starts_at->format('d/m H:i'))->toBe('12/01 11:00')
        ->and($rental->ends_at->format('d/m H:i'))->toBe('15/01 11:00')
        ->and($rental->contracted_ends_at?->format('d/m H:i'))->toBe('15/01 11:00')
        ->and($rental->estimated_total_cents)->toBe(36_000);
});

test('o novo fim passa pela mesma conferência de conflito', function (): void {
    $next = Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-14 09:00:00', 'ends_at' => '2027-01-16 09:00:00']);
    $this->travelTo('2027-01-12 11:00:00');

    filledPickupForm($this->rental)
        ->set('ends_at', '2027-01-15T11:00')
        ->call('save')
        ->assertHasErrors('form')
        ->assertSee('ocupado por locação nº '.$next->id);

    expect($this->rental->refresh()->status)->toBe(RentalStatus::Reserved);
});

test('o fim combinado não muda quando o fim da reserva ainda está no futuro', function (): void {
    resolve(RentalService::class)->pickUp($this->rental, new DateTimeImmutable('2027-01-20 10:00:00'));

    expect($this->rental->refresh()->contracted_ends_at?->format('d/m'))->toBe('12/01');
});

test('carro que não voltou, ou em manutenção vencida, recusa a retirada e oferece troca', function (Closure $occupy, string $message): void {
    $occupy($this->vehicle);
    $free = Vehicle::factory()->create(['brand' => 'Renault', 'model' => 'Kwid', 'odometer_km' => 500]);

    expect(fn () => resolve(RentalService::class)->pickUp($this->rental))->toThrow(VehicleUnavailableException::class, $message);

    filledPickupForm($this->rental)
        ->assertSee($message)
        ->assertSee('Trocar veículo')
        ->call('save')
        ->assertHasErrors('form')
        ->set('vehicle_id', (string) $free->id)
        ->call('swap')
        ->assertHasNoErrors()
        ->assertDontSee($message)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->rental->refresh()->vehicle_id)->toBe($free->id)->and($this->rental->status)->toBe(RentalStatus::Open);
})->with([
    'na rua' => [fn (Vehicle $vehicle) => Rental::factory()->for($vehicle)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 09:00:00']), 'carro ainda não voltou'],
    'oficina' => [fn (Vehicle $vehicle) => Maintenance::factory()->for($vehicle)->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-09 18:00:00']), 'não foi concluída'],
]);

test('duas abas fazem uma retirada só e a segunda não deixa foto órfã', function (): void {
    $first = filledPickupForm($this->rental);
    $second = filledPickupForm($this->rental);

    $first->call('save')->assertHasNoErrors();
    $second->call('save')->assertHasErrors('form')->assertSee('locação já retirada');

    expect(Inspection::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('inspections'))->toHaveCount(4);
});

test('a retirada fica na auditoria com o estado de antes e de depois', function (): void {
    config(['audit.console' => true]);

    filledPickupForm($this->rental)->call('save')->assertHasNoErrors();

    $audit = DB::table('audits')->where('auditable_type', Rental::class)->where('auditable_id', $this->rental->id)->latest('id')->first();

    expect($audit)->not->toBeNull()
        ->and((string) $audit->old_values)->toContain('reserved')
        ->and((string) $audit->new_values)->toContain('open')->toContain('contracted_ends_at');
});

test('a tela exige login, e a ficha leva à retirada', function (): void {
    $this->get(route('rentals.pickup', $this->rental->id))->assertRedirect(route('login'));

    $this->actingAs($this->user)->get(route('rentals.pickup', $this->rental->id))->assertOk()->assertSee('Retirada');
    $this->get(route('rentals.show', $this->rental->id))->assertSee(route('rentals.pickup', $this->rental->id));
    $this->get('/locacoes/999999/retirada')->assertNotFound();
});

test('locação que já saiu não mostra o formulário', function (): void {
    resolve(RentalService::class)->pickUp($this->rental);

    pickupForm($this->rental, 0)->assertDontSee('type="file"', false)->assertSee(route('rentals.contract', $this->rental->id));

    $this->actingAs($this->user)->get(route('rentals.show', $this->rental->id))
        ->assertSee(route('rentals.contract', $this->rental->id))
        ->assertDontSee(route('rentals.pickup', $this->rental->id));
});
