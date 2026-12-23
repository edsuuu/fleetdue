<?php

declare(strict_types=1);

namespace App\Livewire\Users;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Exceptions\OperationRefusedException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use Spatie\Permission\Models\Role;

/**
 * Cada ação confere a permissão: o navegador consegue chamar qualquer uma delas direto.
 */
final class Index extends Component
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    private const array ROLES = ['Atendente', 'Gerente'];

    public string $name = '';

    public string $email = '';

    public string $role = 'Atendente';

    public string $password = '';

    public string $password_confirmation = '';

    #[Locked]
    public ?int $resetUserId = null;

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public function mount(): void
    {
        Gate::authorize('manage-users');
    }

    public function create(): void
    {
        Gate::authorize('manage-users');

        /** @var array{name: string, email: string, role: string, password: string} $input */
        $input = $this->validate([
            ...$this->profileRules(),
            'role' => ['required', 'in:'.implode(',', self::ROLES)],
            'password' => $this->passwordRules(),
        ], attributes: ['name' => 'nome', 'email' => 'e-mail', 'role' => 'papel', 'password' => 'senha']);

        $saved = $this->attempt(function () use ($input): void {
            $user = User::query()->create(['name' => $input['name'], 'email' => $input['email'], 'password' => $input['password']]);
            $user->assignRole(Role::findOrCreate($input['role']));

            $this->log('[INFO] usuário criado', $user->id);
        });

        if (! $saved) {
            return;
        }

        $this->reset('name', 'email', 'role', 'password', 'password_confirmation');
        $this->dispatch('toast', variant: 'success', text: 'Usuário criado.');
    }

    public function deactivate(int $userId): void
    {
        Gate::authorize('manage-users');

        $saved = $this->attempt(function () use ($userId): void {
            $user = $this->otherUser($userId);
            // O remember_token novo impede que um "lembrar de mim" antigo volte a valer na reativação.
            $user->forceFill(['deactivated_at' => now(), 'remember_token' => Str::random(60)])->save();

            $this->log('[INFO] usuário desativado', $user->id);
        });

        if ($saved) {
            $this->dispatch('toast', variant: 'success', text: 'Usuário desativado.');
        }
    }

    public function reactivate(int $userId): void
    {
        Gate::authorize('manage-users');

        $saved = $this->attempt(function () use ($userId): void {
            $user = $this->otherUser($userId);
            $user->forceFill(['deactivated_at' => null])->save();

            $this->log('[INFO] usuário reativado', $user->id);
        });

        if ($saved) {
            $this->dispatch('toast', variant: 'success', text: 'Usuário reativado.');
        }
    }

    public function askPassword(int $userId): void
    {
        Gate::authorize('manage-users');
        $this->resetValidation();
        $this->reset('new_password', 'new_password_confirmation', 'resetUserId');

        if ($userId === Auth::id()) {
            $this->addError('users', 'Troque a sua própria senha em Configurações.');

            return;
        }

        $this->resetUserId = User::query()->findOrFail($userId)->id;
    }

    public function cancelPassword(): void
    {
        Gate::authorize('manage-users');
        $this->resetValidation();
        $this->reset('new_password', 'new_password_confirmation', 'resetUserId');
    }

    public function resetPassword(): void
    {
        Gate::authorize('manage-users');

        /** @var array{new_password: string} $input */
        $input = $this->validate(['new_password' => $this->passwordRules()], attributes: ['new_password' => 'senha']);

        $saved = $this->attempt(function () use ($input): void {
            $user = $this->otherUser((int) $this->resetUserId);
            $user->forceFill(['password' => $input['new_password'], 'remember_token' => Str::random(60)])->save();

            $this->log('[INFO] senha redefinida pelo gerente', $user->id);
        });

        if (! $saved) {
            return;
        }

        $this->reset('new_password', 'new_password_confirmation', 'resetUserId');
        $this->dispatch('toast', variant: 'success', text: 'Senha redefinida.');
    }

    public function render(): View
    {
        $users = User::query()->with('roles')->orderBy('name')->orderBy('id')->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleNames()->implode(', '),
                'active' => is_null($user->deactivated_at),
                'self' => $user->id === Auth::id(),
            ]);

        return view('livewire.users.index', [
            'users' => $users,
            'roles' => self::ROLES,
            'resetName' => $users->firstWhere('id', $this->resetUserId)['name'] ?? null,
        ]);
    }

    /**
     * Grava numa transação só e devolve falso quando recusa ou quando o banco falha.
     *
     * @param  callable(): void  $operation
     */
    private function attempt(callable $operation): bool
    {
        try {
            DB::transaction(function () use ($operation): void {
                // Dois gerentes se desativando ao mesmo tempo não podem deixar a locadora sem nenhum.
                if (User::query()->whereKey(Auth::id())->whereNotNull('deactivated_at')->exists()) {
                    throw new OperationRefusedException('A sua conta foi desativada.');
                }

                $operation();
            });
        } catch (OperationRefusedException $exception) {
            Log::channel('operacao')->info('[INFO] ação em usuário recusada', ['user_id' => Auth::id(), 'message' => $exception->getMessage()]);
            $this->addError('users', $exception->getMessage());

            return false;
        } catch (PDOException $exception) {
            Log::channel('operacao')->error('[ERRO] falha ao gravar usuário', [
                'user_id' => Auth::id(),
                'message' => ($exception->getPrevious() ?? $exception)->getMessage(),
            ]);
            $this->addError('users', 'Não foi possível gravar agora. Nada foi salvo; tente de novo.');

            return false;
        }

        return true;
    }

    /**
     * @throws OperationRefusedException
     */
    private function otherUser(int $userId): User
    {
        if ($userId === Auth::id()) {
            throw new OperationRefusedException('Você não pode fazer isso com a própria conta.');
        }

        return User::query()->findOrFail($userId);
    }

    private function log(string $message, int $userId): void
    {
        Log::channel('operacao')->info($message, ['target_user_id' => $userId, 'user_id' => Auth::id()]);
    }
}
