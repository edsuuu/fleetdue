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

test('a faixa do balcão tem os sete contadores, a reserva e o menu de cadastros', function (): void {
    $this->seed(RolesSeeder::class);

    $html = (string) $this->actingAs(User::factory()->create()->assignRole('Gerente'))->get(route('rentals.index'))->assertOk()->getContent();

    foreach (['pickups' => 'Retiradas', 'returns' => 'Devoluções', 'overdue' => 'Atrasadas', 'missed' => 'Não retiradas', 'maintenance' => 'Oficina', 'service' => 'Revisões', 'fines' => 'Multas'] as $key => $label) {
        expect($html)->toMatch('~href="[^"]*/hoje\?lista='.$key.'"[^>]*>\s*<strong[^>]*>0</strong>\s*<span>'.$label.'</span>~u');
    }

    foreach (['Clientes', 'Tarifas', 'Usuários'] as $label) {
        expect($html)->toMatch('~class="menu-item"[^>]*>\s*'.$label.'\s*<~u');
    }

    expect($html)->toMatch('~href="[^"]*/locacoes/nova"[^>]*>\s*Nova reserva~');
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

test('o contador escolhido fica marcado', function (): void {
    $html = (string) $this->actingAs(User::factory()->create())->get('/hoje?lista=overdue')->assertOk()->getContent();

    expect(mb_substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and($html)->toMatch('~lista=overdue"[^>]*aria-current="page"~');
});

test('página de erro usa o mesmo leiaute, em português', function (): void {
    $this->get('/nao-existe')
        ->assertNotFound()
        ->assertSee('<html lang="pt-BR">', false)
        ->assertSee('Página não encontrada')
        ->assertSee('Voltar ao início');
});
