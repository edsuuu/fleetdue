<?php

declare(strict_types=1);

use App\Livewire\Users\Index;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->manager = User::factory()->create()->assignRole('Gerente');
});

function signIn(mixed $test, User $user, string $password = 'password'): mixed
{
    return $test->post(route('login.store'), ['email' => $user->email, 'password' => $password]);
}

test('gerente cria usuário com papel e a pessoa consegue entrar', function (): void {
    Livewire::actingAs($this->manager)->test(Index::class)
        ->set(['name' => 'Pessoa Nova', 'email' => 'nova@example.com', 'role' => 'Atendente', 'password' => 'senha-longa-1', 'password_confirmation' => 'senha-longa-1'])
        ->call('create')
        ->assertHasNoErrors()
        ->assertSet('password', '')
        ->assertSee('nova@example.com');

    $user = User::query()->where('email', 'nova@example.com')->sole();

    expect($user->getRoleNames()->all())->toBe(['Atendente']);

    Auth::logout();
    signIn($this, $user, 'senha-longa-1');
    $this->assertAuthenticatedAs($user);
});

test('cadastro inválido para na tela', function (string $field, string $value): void {
    Livewire::actingAs($this->manager)->test(Index::class)
        ->set([
            'name' => 'Pessoa Nova', 'email' => 'nova@example.com', 'role' => 'Atendente',
            'password' => 'senha-longa-1', 'password_confirmation' => 'senha-longa-1',
            $field => $value,
        ])
        ->call('create')
        ->assertHasErrors($field);

    expect(User::query()->count())->toBe(1);
})->with([
    ['name', ''],
    ['email', 'MAIUSCULA@example.com'],
    ['role', 'Dono'],
    ['password', 'outra-senha'],
]);

test('usuário desativado não entra nem redefine a senha; reativado volta', function (): void {
    $user = User::factory()->create()->assignRole('Atendente');
    $token = $user->getRememberToken();

    Livewire::actingAs($this->manager)->test(Index::class)->call('deactivate', $user->id)->assertHasNoErrors()->assertSee('Desativado');

    expect($user->refresh()->deactivated_at)->not->toBeNull()
        ->and($user->getRememberToken())->not->toBe($token);

    Auth::logout();
    signIn($this, $user)->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(Password::sendResetLink(['email' => $user->email]))->toBe(Password::INVALID_USER);

    Livewire::actingAs($this->manager)->test(Index::class)->call('reactivate', $user->id);
    Auth::logout();
    signIn($this, $user);
    $this->assertAuthenticatedAs($user->refresh());
});

test('quem está com a sessão aberta é desconectado ao ser desativado ou ter a senha redefinida', function (string $change): void {
    $user = User::factory()->create()->assignRole('Atendente');
    signIn($this, $user);
    $this->get(route('rentals.index'))->assertOk();

    $user->forceFill([$change => $change === 'password' ? 'senha-nova-longa' : now()])->save();
    Auth::forgetGuards();

    $this->get(route('rentals.index'))->assertRedirect(route('login'));
})->with(['deactivated_at', 'password']);

test('gerente redefine a senha de outra pessoa', function (): void {
    $user = User::factory()->create()->assignRole('Atendente');

    Livewire::actingAs($this->manager)->test(Index::class)
        ->call('askPassword', $user->id)
        ->assertSee('Nova senha de '.$user->name)
        ->set(['new_password' => 'senha-nova-longa', 'new_password_confirmation' => 'senha-nova-longa'])
        ->call('resetPassword')
        ->assertHasNoErrors()
        ->assertSet('new_password', '')
        ->assertSet('resetUserId', null);

    expect(Hash::check('senha-nova-longa', $user->refresh()->password))->toBeTrue();
});

test('ninguém desativa a própria conta nem redefine a própria senha por aqui', function (string $action): void {
    Livewire::actingAs($this->manager)->test(Index::class)
        ->call($action, $this->manager->id)
        ->assertHasErrors('users');

    expect($this->manager->refresh()->deactivated_at)->toBeNull();
})->with(['deactivate', 'askPassword']);

test('gerente desativado no meio do caminho não desativa mais ninguém', function (): void {
    $other = User::factory()->create()->assignRole('Gerente');
    $component = Livewire::actingAs($this->manager)->test(Index::class);

    $this->manager->forceFill(['deactivated_at' => now()])->save();

    $component->call('deactivate', $other->id)->assertHasErrors('users');

    expect($other->refresh()->deactivated_at)->toBeNull();
});
