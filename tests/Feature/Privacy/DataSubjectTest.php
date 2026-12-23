<?php

declare(strict_types=1);

use App\Domain\FineStatus;
use App\Domain\RentalStatus;
use App\Livewire\Customers\Form;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Models\RentalCharge;
use App\Models\User;
use App\Services\CustomerPrivacy;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->lgpd = storage_path('framework/testing/lgpd-'.bin2hex(random_bytes(6)));
    config(['audit.console' => true, 'logging.channels.lgpd.path' => $this->lgpd.'/lgpd.log']);

    $this->seed(RolesSeeder::class);
    $this->manager = User::factory()->create()->assignRole('Gerente');
    $this->actingAs($this->manager);
});

afterEach(function (): void {
    File::deleteDirectory($this->lgpd);
});

function personalCustomer(array $attributes = []): Customer
{
    return Customer::factory()->create([
        'name' => 'Joana Inventada',
        'cpf' => '12345678909',
        'cnh_number' => '98765432100',
        'cnh_category' => 'AB',
        'cnh_expires_on' => '2031-07-19',
        'birth_date' => '1984-03-27',
        'phone' => '(11) 91111-1111',
        'email' => 'joana.inventada@example.com',
        ...$attributes,
    ]);
}

function closedRental(Customer $customer, string $endsAt = '-30 days'): Rental
{
    $end = now()->modify($endsAt)->startOfHour();

    return Rental::factory()->for($customer)->create([
        'status' => RentalStatus::Closed,
        'starts_at' => $end->subDays(2),
        'ends_at' => $end,
        'contracted_ends_at' => $end,
        'total_cents' => 24_000,
    ]);
}

function lgpdLog(string $directory): string
{
    return File::exists($directory) ? (string) file_get_contents(File::files($directory)[0]->getPathname()) : '';
}

test('exportação traz os dados do titular, as locações e as multas, e fica registrada', function (): void {
    $customer = personalCustomer();
    $rental = closedRental($customer);
    Fine::factory()->for($rental)->create(['vehicle_id' => $rental->vehicle_id, 'notice_number' => 'AIT00000001']);
    closedRental(Customer::factory()->create(['name' => 'Outra Pessoa']), '-10 days');

    $data = resolve(CustomerPrivacy::class)->export($customer, $this->manager);
    $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($data['cliente'])->toMatchArray([
        'nome' => 'Joana Inventada',
        'cpf' => '123.456.789-09',
        'cnh_numero' => '98765432100',
        'cnh_categoria' => 'AB',
        'cnh_validade' => '2031-07-19',
        'nascimento' => '1984-03-27',
        'telefone' => '(11) 91111-1111',
        'email' => 'joana.inventada@example.com',
    ])
        ->and($data['locacoes'])->toHaveCount(1)
        ->and($data['locacoes'][0]['numero'])->toBe($rental->id)
        ->and($data['locacoes'][0]['multas'][0]['auto'])->toBe('AIT00000001')
        ->and($json)->not->toContain('Outra Pessoa')
        ->and(lgpdLog($this->lgpd))->toContain('dados do cliente exportados');

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->call('export')
        ->assertFileDownloaded(sprintf('cliente-%d.json', $customer->id));
});

test('depois de anonimizar nada do titular sobra em customers nem em audits', function (): void {
    $customer = personalCustomer();
    $rental = closedRental($customer);
    Fine::factory()->for($rental)->create(['vehicle_id' => $rental->vehicle_id, 'status' => FineStatus::Paid]);
    $customer->update(['phone' => '(11) 92222-2222']);
    $hash = $customer->cpf_hash;

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->call('anonymize')
        ->assertHasNoErrors()
        ->assertRedirect(route('customers.index'));

    $rows = json_encode([
        DB::table('customers')->get(),
        DB::table('audits')->get(),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    foreach ([
        'Joana', '12345678909', '123.456.789-09', '98765432100', '1984-03-27', '2031-07-19',
        '91111-1111', '92222-2222', 'joana.inventada@example.com', $hash,
    ] as $personal) {
        expect($rows)->not->toContain($personal);
    }

    expect(DB::table('audits')->where('auditable_type', Customer::class)->where('auditable_id', $customer->id)->count())->toBeGreaterThanOrEqual(3)
        ->and((array) DB::table('customers')->find($customer->id))->toMatchArray([
            'name' => 'Cliente anonimizado',
            'cpf' => null,
            'cpf_hash' => null,
            'cnh_number' => null,
            'cnh_category' => null,
            'cnh_expires_on' => null,
            'birth_date' => null,
            'phone' => null,
            'email' => null,
        ])
        ->and($customer->refresh()->anonymized_at)->not->toBeNull()
        ->and($rental->refresh()->customer?->name)->toBe('Cliente anonimizado')
        ->and(lgpdLog($this->lgpd))->toContain('cliente anonimizado')
        ->toContain(sprintf('"customer_id":%d,"user_id":%d', $customer->id, $this->manager->id));
});

dataset('impedimentos', [
    'reserva' => [fn (Customer $customer) => Rental::factory()->for($customer)->create(), 'reserva nº'],
    'locação em aberto' => [fn (Customer $customer) => Rental::factory()->for($customer)->open()->create(), 'em aberto'],
    'multa pendente' => [function (Customer $customer): void {
        $rental = closedRental($customer);
        Fine::factory()->for($rental)->create(['vehicle_id' => $rental->vehicle_id, 'notice_number' => 'AIT00000007']);
    }, 'multa AIT00000007 pendente'],
]);

test('a tela recusa anonimizar e diz o motivo', function (Closure $arrange, string $reason): void {
    $customer = personalCustomer();
    $arrange($customer);

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->call('anonymize')
        ->assertNoRedirect()
        ->assertHasErrors('anonymize')
        ->assertSee($reason);

    expect($customer->refresh()->name)->toBe('Joana Inventada')
        ->and($customer->anonymized_at)->toBeNull()
        ->and(lgpdLog($this->lgpd))->not->toContain('cliente anonimizado');
})->with('impedimentos');

test('ficha aberta antes da anonimização não grava os dados de volta', function (): void {
    $customer = personalCustomer();
    $stale = Livewire::test(Form::class, ['customer' => $customer->id]);

    resolve(CustomerPrivacy::class)->anonymize($customer, $this->manager);

    $stale->call('save')->assertHasErrors('form');

    expect($customer->refresh()->name)->toBe('Cliente anonimizado')->and($customer->cpf)->toBeNull();
});

test('cliente já anonimizado não é anonimizado de novo, e o CPF pode ser cadastrado outra vez', function (): void {
    $customer = personalCustomer();
    resolve(CustomerPrivacy::class)->anonymize($customer, $this->manager);

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->assertDontSee('123.456.789-09')
        ->call('anonymize')
        ->assertHasErrors('anonymize');

    Livewire::test(Form::class)
        ->set(['name' => 'Joana Inventada', 'cpf' => '12345678909'])
        ->call('save')
        ->assertHasNoErrors();
});

test('o comando anonimiza só quem está parado há mais de N anos', function (): void {
    $this->travelTo('2020-03-01 10:00:00');
    $inactive = personalCustomer();
    closedRental($inactive);
    $neverRented = Customer::factory()->create();
    $returning = Customer::factory()->create();
    $edited = Customer::factory()->create();

    $this->travelBack();
    closedRental($returning);
    $edited->update(['phone' => '(11) 95555-5555']);
    $new = Customer::factory()->create();

    $this->artisan('fleetdue:anonimizar-inativos')
        ->expectsOutputToContain('Anonimizados: 2. Pulados: 0.')
        ->assertSuccessful();

    expect($inactive->refresh()->anonymized_at)->not->toBeNull()
        ->and($neverRented->refresh()->anonymized_at)->not->toBeNull()
        ->and($returning->refresh()->anonymized_at)->toBeNull()
        ->and($edited->refresh()->anonymized_at)->toBeNull()
        ->and($new->refresh()->anonymized_at)->toBeNull()
        ->and((string) json_encode(DB::table('audits')->get()))->not->toContain('Inventada')
        ->and(lgpdLog($this->lgpd))->toContain(sprintf('"customer_id":%d,"user_id":null,"origin":"comando"', $inactive->id));
});

test('o comando poupa quem voltou enquanto ele rodava', function (): void {
    $this->travelTo('2020-03-01 10:00:00');
    [$first, $edited, $returning, $last] = Customer::factory()->count(4)->create()->all();
    $this->travelBack();

    // O lote já está carregado quando o primeiro é gravado: é aí que o balcão mexe nos outros.
    Customer::saved(function (Customer $saved) use ($first, $edited, $returning): void {
        if ($saved->is($first)) {
            Customer::query()->findOrFail($edited->id)->update(['phone' => '(11) 95555-5555']);
            closedRental($returning);
        }
    });

    $this->artisan('fleetdue:anonimizar-inativos')
        ->expectsOutputToContain('Anonimizados: 2. Pulados: 2.')
        ->assertSuccessful();

    expect($edited->refresh()->anonymized_at)->toBeNull()
        ->and($edited->phone)->toBe('(11) 95555-5555')
        ->and($returning->refresh()->anonymized_at)->toBeNull()
        ->and($last->refresh()->anonymized_at)->not->toBeNull();
});

test('o comando usa a mesma recusa da tela e diz quantos pulou', function (Closure $arrange, string $reason): void {
    $this->travelTo('2020-03-01 10:00:00');
    $customer = personalCustomer();
    $arrange($customer);
    $this->travelBack();

    $this->artisan('fleetdue:anonimizar-inativos', ['--anos' => '5'])
        ->expectsOutputToContain($reason)
        ->expectsOutputToContain('Anonimizados: 0. Pulados: 1.')
        ->assertSuccessful();

    expect($customer->refresh()->name)->toBe('Joana Inventada');
})->with('impedimentos');

test('o comando recusa prazo que apagaria todo mundo', function (string $years): void {
    $customer = personalCustomer();
    $this->travel(1)->days();

    $this->artisan('fleetdue:anonimizar-inativos', ['--anos' => $years])->assertFailed();

    expect($customer->refresh()->anonymized_at)->toBeNull();
})->with(['0', '-1', 'abc', '1.5', '']);

test('o comando apaga as fotos das locações de quem anonimiza, e só dessas', function (): void {
    Storage::fake('local');
    $this->travelTo('2020-03-01 10:00:00');
    $inactive = personalCustomer();
    $old = photographedRental($inactive, 'inspections/antiga.jpg');
    $this->travelBack();
    $recent = photographedRental(Customer::factory()->create(), 'inspections/recente.jpg');

    $this->artisan('fleetdue:anonimizar-inativos')->assertSuccessful();

    Storage::disk('local')->assertMissing('inspections/antiga.jpg');
    Storage::disk('local')->assertExists('inspections/recente.jpg');
    expect($old->inspections()->sole()->photos()->count())->toBe(0)
        ->and($old->inspections()->sole()->notes)->toBeNull()
        ->and($recent->inspections()->sole()->photos()->count())->toBe(1);
});

test('passada a retenção, o comando apaga também as fotos de quem foi anonimizado pela tela', function (): void {
    Storage::fake('local');
    $this->travelTo('2020-03-01 10:00:00');
    $customer = personalCustomer();
    $rental = photographedRental($customer, 'inspections/antiga.jpg');
    $this->travelBack();
    resolve(CustomerPrivacy::class)->anonymize($customer, $this->manager);
    Storage::disk('local')->assertExists('inspections/antiga.jpg');

    $this->artisan('fleetdue:anonimizar-inativos')->assertSuccessful();

    Storage::disk('local')->assertMissing('inspections/antiga.jpg');
    expect($rental->inspections()->sole()->photos()->count())->toBe(0)
        ->and($rental->inspections()->sole()->notes)->toBeNull();
});

test('a exportação traz a vistoria e os lançamentos das locações do titular', function (): void {
    Storage::fake('local');
    $customer = personalCustomer();
    RentalCharge::factory()->for(photographedRental($customer, 'inspections/exemplo.jpg'))->create();

    $data = resolve(CustomerPrivacy::class)->export($customer, $this->manager);

    expect($data['locacoes'][0]['vistorias'][0])->toMatchArray([
        'tipo' => 'Retirada',
        'quilometragem' => 10_500,
        'combustivel_oitavos' => 6,
        'observacoes' => 'Risco no para-choque.',
        'fotos' => [['legenda' => 'Frente']],
    ])->and($data['locacoes'][0]['lancamentos'])->toBe([
        ['descricao' => 'Diárias', 'quantidade' => 2, 'valor_unitario_centavos' => 12_000, 'valor_total_centavos' => 24_000],
    ]);
});

function photographedRental(Customer $customer, string $path): Rental
{
    $rental = closedRental($customer);
    Storage::disk('local')->put($path, 'jpeg de mentira');
    InspectionPhoto::factory()->for(Inspection::factory()->for($rental))->create(['path' => $path]);

    return $rental;
}
