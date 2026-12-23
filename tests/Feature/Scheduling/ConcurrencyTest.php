<?php

declare(strict_types=1);

use App\Livewire\Rentals\Create;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Psr\Log\LoggerInterface;

beforeEach(function (): void {
    $this->database = storage_path(sprintf('framework/testing/race-%s.sqlite', bin2hex(random_bytes(6))));
    touch($this->database);

    config(['database.connections.race' => ['database' => $this->database] + config('database.connections.sqlite')]);
    $this->previousConnection = DB::getDefaultConnection();
    $this->environment = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->database];
    Process::path(base_path())->env($this->environment)->run([PHP_BINARY, 'artisan', 'migrate', '--force'])->throw();
});

afterEach(function (): void {
    DB::setDefaultConnection($this->previousConnection);
    DB::purge('race');
    File::delete(File::glob($this->database.'*'));
});

test('oito processos disputam o mesmo carro e um só vence', function (): void {
    DB::setDefaultConnection('race');
    $vehicle = Vehicle::factory()->create();
    $customer = Customer::factory()->create();
    $user = User::factory()->create();
    $startAt = (string) (microtime(true) + 1.5);

    $results = Process::pool(function (Pool $pool) use ($vehicle, $customer, $user, $startAt): void {
        foreach (range(1, 8) as $worker) {
            $pool->as('atendente-'.$worker)->path(base_path())->env($this->environment)->timeout(60)->command([
                PHP_BINARY, 'tests/Support/reserve-worker.php', (string) $customer->id, (string) $vehicle->id, (string) $user->id, $startAt,
            ]);
        }
    })->start()->wait();

    $outputs = $results->collect()->map(fn ($result): string => mb_trim($result->output().$result->errorOutput()))->countBy()->sortKeys()->all();

    expect($outputs)->toBe(['ocupado' => 7, 'reservou' => 1])
        ->and(Rental::query()->count())->toBe(1)
        ->and(DB::scalar('PRAGMA journal_mode'))->toBe('wal');
});

test('banco preso por outro escritor vira mensagem na tela e registro no log', function (): void {
    config(['database.connections.race.busy_timeout' => 100]);
    DB::setDefaultConnection('race');
    $vehicle = Vehicle::factory()->create();
    $customer = Customer::factory()->create();
    $user = User::factory()->create();

    $logger = Mockery::spy(LoggerInterface::class);
    Log::shouldReceive('channel')->with('operacao')->andReturn($logger);

    $screen = Livewire::actingAs($user)->test(Create::class)
        ->set('customer_id', (string) $customer->id)
        ->set('vehicle_id', (string) $vehicle->id)
        ->set('starts_at', now()->addDays(10)->format('Y-m-d\TH:i'))
        ->set('ends_at', now()->addDays(12)->format('Y-m-d\TH:i'));

    $writer = new PDO('sqlite:'.$this->database);
    $writer->exec('BEGIN IMMEDIATE');

    $screen->call('reserve')->assertNoRedirect()->assertSee('Não foi possível gravar agora. Nada foi salvo; tente de novo.');

    $writer->exec('ROLLBACK');

    $logger->shouldHaveReceived('error')->once()
        ->withArgs(fn (string $message, array $context): bool => str_contains($context['exception']->getMessage(), 'database is locked'));
    expect(Rental::query()->count())->toBe(0);

    $screen->call('reserve')->assertRedirect(route('rentals.index'));
    expect(Rental::query()->count())->toBe(1);
});

test('a sessão fica fora do SQLite, senão gravá-la com o banco preso derruba a mensagem com erro 500', function (): void {
    expect(File::get(base_path('.env.example')))->toContain("\nSESSION_DRIVER=file\n");
});
