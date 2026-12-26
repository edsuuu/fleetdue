<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->lgpd = storage_path('framework/testing/lgpd-'.bin2hex(random_bytes(6)));
    config([
        'logging.channels.lgpd.path' => $this->lgpd.'/lgpd.log',
        'fleetdue.company' => ['name' => 'Locadora Inventada', 'document' => '00.000.000/0001-00', 'address' => 'Rua Inventada, 1', 'phone' => '(11) 3000-0000'],
        'fleetdue.privacy.contact' => 'privacidade@example.com',
    ]);
    $this->travelTo('2027-01-10 10:30:00');
    $this->user = User::factory()->create();

    $customer = Customer::factory()->create(['name' => 'Joana Inventada', 'cpf' => '12345678909', 'cnh_number' => '98765432100', 'cnh_expires_on' => '2031-07-19']);
    $vehicle = Vehicle::factory()->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $this->rental = Rental::factory()->for($customer)->for($vehicle)->open()->create([
        'starts_at' => '2027-01-10 10:30:00',
        'ends_at' => '2027-01-12 10:00:00',
    ]);
    $inspection = Inspection::factory()->for($this->rental)->create();
    $this->photo = InspectionPhoto::factory()->for($inspection)->create();
});

afterEach(function (): void {
    File::deleteDirectory($this->lgpd);
});

function contractPage(int $rentalId): string
{
    return (string) test()->actingAs(test()->user)->get(route('rentals.contract', $rentalId))->assertOk()->getContent();
}

test('o contrato traz locadora, cliente, veículo, período, valores, vistoria e privacidade', function (): void {
    $this->actingAs($this->user)->get(route('rentals.contract', $this->rental->id))
        ->assertOk()
        ->assertSeeInOrder(['Locadora Inventada', '00.000.000/0001-00', 'Rua Inventada, 1'])
        ->assertSee(['Joana Inventada', '123.456.789-09', '98765432100', '19/07/2031'])
        ->assertSee(['ABC1D23', 'Fiat Argo'])
        ->assertSee(['10/01/2027 10:30', '12/01/2027 10:00'])
        ->assertSee(['R$ 240,00', 'R$ 120,00', 'R$ 1,50', 'R$ 40,00'])
        ->assertSee(['10500', '6 de 8', 'Estepe', 'Risco no para-choque.', 'Frente'])
        ->assertSee(route('photos.show', $this->photo))
        ->assertSee(['Privacidade', 'privacidade@example.com']);
});

test('depois de o carro voltar, o contrato mostra o período que foi impresso', function (): void {
    $before = contractPage($this->rental->id);

    $this->travelTo('2027-01-14 18:00:00');
    $this->rental->update(['status' => 'closed', 'ends_at' => '2027-01-14 18:00:00']);

    expect(contractPage($this->rental->id))->toContain('12/01/2027 10:00')->not->toContain('14/01/2027')
        ->and($before)->toContain('12/01/2027 10:00');
});

test('abrir o contrato fica registrado no canal lgpd, só com ids', function (): void {
    contractPage($this->rental->id);

    $log = (string) file_get_contents(File::files($this->lgpd)[0]->getPathname());

    expect($log)->toContain(sprintf('"customer_id":%d,"user_id":%d', $this->rental->customer_id, $this->user->id))
        ->not->toContain('12345678909')
        ->not->toContain('123.456.789-09')
        ->not->toContain('98765432100');
});

test('a página é própria, em português, sem menu e sem nada de fora', function (): void {
    $html = contractPage($this->rental->id);

    expect($html)->toContain('lang="pt-BR"')
        ->toContain('data-theme="light"')
        ->not->toContain('class="counter')
        ->not->toMatch('~(?:src|href)=["\'](?:https?:)?//(?!localhost[/:"\'])~i')
        ->and(mb_substr_count($html, '<main'))->toBe(1);
});

test('visitante não abre contrato; reserva que não saiu não tem contrato', function (): void {
    $this->get(route('rentals.contract', $this->rental->id))->assertRedirect(route('login'));

    $reserved = Rental::factory()->create(['starts_at' => '2027-02-01 10:00:00', 'ends_at' => '2027-02-03 10:00:00']);
    $this->actingAs($this->user)->get(route('rentals.contract', $reserved->id))->assertNotFound();
    $this->get('/locacoes/999999/contrato')->assertNotFound();
});
