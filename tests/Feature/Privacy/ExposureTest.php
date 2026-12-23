<?php

declare(strict_types=1);

use App\Livewire\Customers\Form;
use App\Livewire\Customers\Index;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/**
 * Todos os canais de log vão para uma pasta só deste teste, para a varredura não depender do que já existia.
 */
beforeEach(function (): void {
    $this->logs = storage_path('framework/testing/logs-'.bin2hex(random_bytes(6)));

    config([
        'audit.console' => true,
        'logging.default' => 'single',
        'logging.channels.single.path' => $this->logs.'/laravel.log',
        'logging.channels.operacao.path' => $this->logs.'/operacao.log',
        'logging.channels.lgpd.path' => $this->logs.'/lgpd.log',
    ]);

    $this->seed(RolesSeeder::class);
    $this->manager = User::factory()->create()->assignRole('Gerente');
    $this->actingAs($this->manager);
});

afterEach(function (): void {
    File::deleteDirectory($this->logs);
});

function writtenLogs(string $directory): string
{
    return collect(File::exists($directory) ? File::files($directory) : [])
        ->map(fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()))
        ->implode('');
}

test('lista e busca mostram o CPF mascarado, nunca inteiro nem a CNH', function (): void {
    Customer::factory()->create(['cpf' => '12345678909', 'cnh_number' => '98765432100']);

    $this->get(route('customers.index'))
        ->assertOk()
        ->assertSee('***.456.789-**')
        ->assertDontSee('12345678909')
        ->assertDontSee('123.456.789-09')
        ->assertDontSee('98765432100');

    expect(writtenLogs($this->logs))->not->toContain('dado completo aberto');
});

test('abrir a ficha grava quem viu e de qual cliente', function (): void {
    $customer = Customer::factory()->create(['cpf' => '12345678909', 'cnh_number' => '98765432100']);

    $this->get(route('customers.show', $customer->id))
        ->assertOk()
        ->assertSee('123.456.789-09')
        ->assertSee('98765432100');

    $log = (string) file_get_contents(File::files($this->logs)[0]->getPathname());

    expect(mb_substr_count($log, 'dado completo aberto'))->toBe(1)
        ->and($log)->toContain(sprintf('{"customer_id":%d,"user_id":%d}', $customer->id, $this->manager->id))
        ->and($log)->toMatch('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]/');
});

test('ficha de cliente que não existe responde 404', function (): void {
    $this->get('/clientes/999')->assertNotFound();
});

test('CPF e CNH não aparecem em log, auditoria nem URL depois de cadastrar, editar, abrir, buscar e exportar', function (): void {
    Livewire::test(Form::class)
        ->set(['name' => 'Cliente Inventado', 'cpf' => '123.456.789-09', 'cnh_number' => '98765432100'])
        ->call('save')
        ->assertHasNoErrors();

    $customer = Customer::query()->sole();

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->set('cnh_number', '11122233344')
        ->call('save')
        ->assertHasNoErrors()
        ->call('export')
        ->assertFileDownloaded(sprintf('cliente-%d.json', $customer->id));

    Livewire::test(Index::class)->set('search', '123.456.789-09')->assertSee('***.456.789-**');
    $this->get(route('customers.show', $customer->id))->assertOk();

    $audits = DB::table('audits')->where('auditable_type', Customer::class)->where('auditable_id', $customer->id)->get();
    $written = writtenLogs($this->logs).json_encode($audits);

    expect($audits->count())->toBeGreaterThanOrEqual(1)
        ->and($written)->toContain('dado completo aberto')->toContain('dados do cliente exportados')
        ->not->toContain('12345678909')->not->toContain('123.456.789-09')
        ->not->toContain('98765432100')->not->toContain('11122233344')
        ->and(route('customers.show', $customer->id))->not->toContain('12345678909');
});

test('falha ao gravar mostra aviso na tela e não leva dado pessoal para o log', function (): void {
    $customer = Customer::factory()->create(['name' => 'Nome Sigiloso', 'cpf' => '12345678909', 'phone' => '(11) 91111-1111']);
    DB::unprepared("CREATE TRIGGER customers_broken BEFORE UPDATE ON customers BEGIN SELECT RAISE(ABORT, 'disco cheio'); END");

    Livewire::test(Form::class, ['customer' => $customer->id])
        ->set('phone', '(11) 92222-2222')
        ->call('save')
        ->assertHasErrors('form')
        ->assertSee('Nada foi salvo');

    expect(writtenLogs($this->logs))->toContain('falha ao gravar o cliente')->toContain('disco cheio')
        ->not->toContain('Nome Sigiloso')->not->toContain('92222-2222')->not->toContain('12345678909');
});
