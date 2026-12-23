<?php

declare(strict_types=1);

use App\Exceptions\OperationRefusedException;
use App\Models\Rental;
use App\Models\User;
use App\Services\RentalService;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

test('o comando cria o gerente', function (): void {
    $this->artisan('locadora:criar-gerente')
        ->expectsQuestion('Nome', 'Pessoa Inventada')
        ->expectsQuestion('E-mail', 'gerente@example.com')
        ->expectsQuestion('Senha (não aparece enquanto você digita)', 'senha-de-teste')
        ->expectsQuestion('Repita a senha', 'senha-de-teste')
        ->assertSuccessful();

    expect(User::query()->sole()->hasRole('Gerente'))->toBeTrue();
});

test('o comando recusa entrada inválida', function (): void {
    $this->artisan('locadora:criar-gerente')
        ->expectsQuestion('Nome', '')
        ->expectsQuestion('E-mail', 'gerente')
        ->expectsQuestion('Senha (não aparece enquanto você digita)', 'senha-de-teste')
        ->expectsQuestion('Repita a senha', 'outra')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

test('a demonstração cria os dois papéis e reservas, e rodar de novo não duplica', function (): void {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $manager = User::query()->where('email', 'gerente@example.com')->sole();
    $clerk = User::query()->where('email', 'atendente@example.com')->sole();

    expect(Rental::query()->count())->toBeGreaterThanOrEqual(4);

    foreach (['manage-rates', 'manage-users', 'manage-personal-data', 'viewLogViewer'] as $ability) {
        expect(Gate::forUser($manager)->allows($ability))->toBeTrue()
            ->and(Gate::forUser($clerk)->allows($ability))->toBeFalse();
    }
});

test('a demonstração não roda em produção', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => resolve(DemoSeeder::class)->run(resolve(RentalService::class)))->toThrow(OperationRefusedException::class)
        ->and(User::query()->count())->toBe(0);
});

test('senha e segredos do usuário não entram na auditoria', function (): void {
    config(['audit.console' => true]);

    User::factory()->withTwoFactor()->create()->update(['name' => 'Outro Nome', 'password' => 'nova-senha']);

    $audits = DB::table('audits')->get();

    expect($audits)->toHaveCount(2)
        ->and($audits->toJson())->toContain('Outro Nome')
        ->not->toContain('password')
        ->not->toContain('two_factor_secret')
        ->not->toContain('two_factor_recovery_codes')
        ->not->toContain('remember_token');
});
