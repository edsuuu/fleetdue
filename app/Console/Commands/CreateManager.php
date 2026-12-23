<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

final class CreateManager extends Command
{
    protected $signature = 'locadora:criar-gerente';

    protected $description = 'Cria um usuário com o papel Gerente';

    public function handle(): int
    {
        $validator = Validator::make([
            'name' => $this->ask('Nome'),
            'email' => $this->ask('E-mail'),
            'password' => $this->secret('Senha (não aparece enquanto você digita)'),
            'password_confirmation' => $this->secret('Repita a senha'),
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($validator): User {
            $user = User::query()->create($validator->safe(['name', 'email', 'password']));

            return $user->assignRole(Role::findOrCreate('Gerente'));
        });

        Log::channel('operacao')->info('[INFO] gerente criado pelo terminal', ['user_id' => $user->id]);
        $this->components->info(sprintf('Gerente criado. Entre em %s com o e-mail e a senha informados.', route('login')));

        return self::SUCCESS;
    }
}
