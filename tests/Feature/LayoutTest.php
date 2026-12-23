<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Route;

test('página autenticada tem idioma, um main, link de pular e nada de fora', function (string $path): void {
    $response = $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get($path)
        ->assertOk()
        ->assertSee('<html lang="pt-BR">', false)
        ->assertSee('href="#conteudo"', false)
        ->assertSee('Pular para o conteúdo');

    $html = (string) $response->getContent();

    expect(mb_substr_count($html, '<main'))->toBe(1)
        ->and($html)->toContain('id="conteudo"')
        ->and($html)->not->toMatch('~(?:src|href|action)=["\'](?:https?:)?//(?!localhost[/:"\'])~i');
})->with(['/locacoes', '/locacoes/nova', '/settings/profile', '/settings/security', '/settings/appearance']);

test('visitante também tem um main e o link de pular', function (): void {
    $html = (string) $this->get(route('login'))->assertOk()->assertSee('href="#conteudo"', false)->getContent();

    expect(mb_substr_count($html, '<main'))->toBe(1);
});

test('o menu só mostra a área que já tem rota', function (): void {
    $this->seed(RolesSeeder::class);

    $html = (string) $this->actingAs(User::factory()->create()->assignRole('Gerente'))->get(route('rentals.index'))->getContent();

    foreach ([
        'Hoje' => 'today', 'Disponibilidade' => 'availability', 'Clientes' => 'customers.index',
        'Frota' => 'fleet.index', 'Manutenções' => 'maintenances.index', 'Multas' => 'fines.index',
    ] as $label => $route) {
        expect(preg_match('~class="nav-item"[^>]*>\s*'.$label.'\s*<~u', $html) === 1)->toBe(Route::has($route), $label);
    }
});

test('tarifas e usuários só aparecem no menu do gerente', function (): void {
    $this->seed(RolesSeeder::class);

    Route::view('tarifas', 'rentals.index')->middleware('web')->name('rates.index');
    Route::view('usuarios', 'rentals.index')->middleware('web')->name('users.index');
    Route::getRoutes()->refreshNameLookups();

    $this->actingAs(User::factory()->create()->assignRole('Atendente'))
        ->get(route('rentals.index'))->assertDontSee('Tarifas')->assertDontSee('Usuários');

    $this->actingAs(User::factory()->create()->assignRole('Gerente'))
        ->get(route('rentals.index'))->assertSee('Tarifas')->assertSee('Usuários');
});

test('a área aberta fica marcada no menu', function (): void {
    $html = (string) $this->actingAs(User::factory()->create())->get(route('rentals.create'))->getContent();

    expect(mb_substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and($html)->toMatch('~aria-current="page"[^>]*>\s*Nova reserva~');
});

test('página de erro usa o mesmo leiaute, em português', function (): void {
    $this->get('/nao-existe')
        ->assertNotFound()
        ->assertSee('<html lang="pt-BR">', false)
        ->assertSee('Página não encontrada')
        ->assertSee('Voltar ao início');
});
