<?php

declare(strict_types=1);

use App\Livewire\Settings\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

test('profile page is displayed', function (): void {
    $this->actingAs($user = User::factory()->create());

    $this->get('/settings/profile')->assertOk();
});

test('profile information can be updated', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(Profile::class)
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
});

test('e-mail com maiúscula é recusado no perfil e o login continua valendo', function (): void {
    $user = User::factory()->create(['email' => 'maria@example.com']);

    Livewire::actingAs($user)->test(Profile::class)
        ->set('email', 'Maria@Example.com')
        ->call('updateProfileInformation')
        ->assertHasErrors(['email' => 'lowercase']);

    Auth::logout();
    $this->post(route('login.store'), ['email' => 'Maria@Example.com', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});
