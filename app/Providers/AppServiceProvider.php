<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\RentalPricing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Override;

final class AppServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->bind(RentalPricing::class, fn (): RentalPricing => new RentalPricing(
            toleranceMinutes: config()->integer('fleetdue.late_tolerance_minutes'),
            extraHourDivisor: config()->integer('fleetdue.extra_hour_divisor'),
        ));
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthentication();

        foreach (['manage-rates', 'manage-users', 'manage-personal-data', 'viewLogViewer'] as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->hasRole('Gerente'));
        }
    }

    /**
     * Conta desativada some para o login, a sessão aberta, o "lembrar de mim" e a redefinição de senha.
     */
    private function configureAuthentication(): void
    {
        Auth::provider('active-users', function (Application $app, array $config): EloquentUserProvider {
            /** @var array{model: class-string<User>} $config */
            return new EloquentUserProvider($app->make(HashManager::class), $config['model'])
                ->withQuery(fn (Builder $query): Builder => $query->whereNull('deactivated_at'));
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
