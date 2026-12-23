<?php

declare(strict_types=1);

namespace App\Livewire\Rates;

use App\Domain\Money;
use App\Domain\RateSnapshot;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Category;
use App\Models\RateTier;
use App\Rules\MoneyRule;
use App\Services\VehicleSchedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Index extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $categoryId = null;

    /** @var array<string, mixed> */
    #[Locked]
    public array $opened = [];

    public string $name = '';

    public string $km_per_day = '';

    public string $extra_km = '';

    public string $fuel_eighth = '';

    /**
     * @var array<int, array{min_days: string, daily: string}>
     */
    public array $tiers = [];

    /**
     * Roda antes da montagem e de cada pedido: nenhuma ação, nem a troca de um campo, passa sem a permissão.
     */
    public function boot(): void
    {
        Gate::authorize('manage-rates');
    }

    public function create(): void
    {
        $this->clearForm();
        $this->tiers = [['min_days' => '1', 'daily' => '']];
        $this->showForm = true;
    }

    public function edit(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);

        $this->clearForm();
        $this->categoryId = $category->id;
        $this->name = $category->name;
        $this->km_per_day = (string) $category->km_per_day;
        $this->extra_km = Money::format($category->extra_km_cents);
        $this->fuel_eighth = Money::format($category->fuel_eighth_cents);
        $this->tiers = $category->rateTiers()->orderBy('min_days')->get()
            ->map(fn (RateTier $tier): array => [
                'min_days' => (string) $tier->min_days,
                'daily' => Money::format($tier->daily_cents),
            ])
            ->values()
            ->all();
        $this->opened = $this->snapshot($category);
        $this->showForm = true;
    }

    public function addTier(): void
    {
        $this->tiers[] = ['min_days' => '', 'daily' => ''];
    }

    /**
     * A primeira linha é a faixa de 1 dia, que toda categoria precisa ter.
     */
    public function removeTier(int $index): void
    {
        if ($index === 0) {
            return;
        }

        unset($this->tiers[$index]);
        $this->tiers = array_values($this->tiers);
    }

    public function save(VehicleSchedule $schedule): void
    {
        $this->name = mb_trim($this->name);

        /** @var array{name: string, km_per_day: string, extra_km: string, fuel_eighth: string, tiers: array<int, array{min_days: string, daily: string}>} $input */
        $input = $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('categories', 'name')->ignore($this->categoryId)],
            'km_per_day' => ['nullable', 'integer', 'between:0,100000'],
            'extra_km' => ['bail', 'required_with:km_per_day', new MoneyRule],
            'fuel_eighth' => ['bail', 'required', new MoneyRule],
            'tiers' => ['required', 'array', 'max:10'],
            'tiers.*.min_days' => ['bail', 'required', 'integer', 'between:1,365', 'distinct'],
            'tiers.*.daily' => ['bail', 'required', 'string', new MoneyRule(1)],
        ], [
            'tiers.required' => 'Informe ao menos a faixa de 1 dia.',
            'extra_km.required_with' => 'Com franquia, informe o preço do quilômetro excedente.',
        ], [
            'name' => 'nome',
            'km_per_day' => 'franquia por dia',
            'extra_km' => 'quilômetro excedente',
            'fuel_eighth' => 'oitavo de combustível',
            'tiers.*.min_days' => 'a partir de quantos dias',
            'tiers.*.daily' => 'diária',
        ]);

        $tiers = [];

        foreach ($input['tiers'] as $tier) {
            $tiers[(int) $tier['min_days']] = Money::parse($tier['daily']);
        }

        $attributes = [
            'name' => $input['name'],
            'km_per_day' => $input['km_per_day'] === '' ? null : (int) $input['km_per_day'],
            'extra_km_cents' => $input['extra_km'] === '' ? 0 : Money::parse($input['extra_km']),
            'fuel_eighth_cents' => Money::parse($input['fuel_eighth']),
        ];

        try {
            new RateSnapshot($tiers, $attributes['km_per_day'], $attributes['extra_km_cents'], $attributes['fuel_eighth_cents']);

            $category = $schedule->write(fn (): Category => $this->store($attributes, $tiers));
        } catch (InvalidArgumentException|OperationRefusedException|VehicleUnavailableException $exception) {
            Log::channel('operacao')->info('[INFO] tarifa recusada', [
                'category_id' => $this->categoryId,
                'user_id' => Auth::id(),
                'message' => $exception->getMessage(),
            ]);

            $this->addError('tiers', $exception->getMessage());

            return;
        }

        Log::channel('operacao')->info('[INFO] tarifa gravada', ['category_id' => $category->id, 'user_id' => Auth::id()]);

        $this->showForm = false;
        $this->dispatch('toast', variant: 'success', text: sprintf('Categoria %s gravada. Reservas já feitas mantêm o preço combinado.', $category->name));
    }

    public function dismiss(): void
    {
        $this->showForm = false;
    }

    public function render(): View
    {
        $categories = Category::query()
            ->with('rateTiers')
            ->withCount('vehicles')
            ->orderByRaw('name COLLATE NOCASE')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'tiers' => $category->rateTiers->sortBy('min_days')
                    ->map(fn (RateTier $tier): array => ['min_days' => $tier->min_days, 'daily_cents' => $tier->daily_cents])
                    ->values()
                    ->all(),
                'km_per_day' => $category->km_per_day,
                'extra_km_cents' => $category->extra_km_cents,
                'fuel_eighth_cents' => $category->fuel_eighth_cents,
                'vehicles' => $category->vehicles_count,
            ]);

        return view('livewire.rates.index', ['categories' => $categories]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Category $category): array
    {
        return [
            ...$category->only($category->getFillable()),
            'tiers' => $category->rateTiers()->orderBy('min_days')->pluck('daily_cents', 'min_days')->all(),
        ];
    }

    private function clearForm(): void
    {
        $this->reset('categoryId', 'opened', 'name', 'km_per_day', 'extra_km', 'fuel_eighth', 'tiers');
        $this->resetValidation();
    }

    /**
     * Faixa por faixa pelo modelo, para a auditoria registrar o preço de antes e de depois.
     *
     * @param  array{name: string, km_per_day: int|null, extra_km_cents: int, fuel_eighth_cents: int}  $attributes
     * @param  array<int, int>  $tiers
     */
    private function store(array $attributes, array $tiers): Category
    {
        $category = is_null($this->categoryId) ? new Category : Category::query()->findOrFail($this->categoryId);

        // O quadro regrava tudo: preço gravado por outra pessoa depois de aberto seria desfeito sem aviso.
        if ($category->exists && $this->snapshot($category) !== $this->opened) {
            throw new OperationRefusedException('A categoria mudou enquanto o quadro estava aberto. Nada foi gravado: volte e abra de novo.');
        }

        $category->fill($attributes)->save();

        foreach ($category->rateTiers()->get() as $tier) {
            if (! isset($tiers[$tier->min_days])) {
                $tier->delete();

                continue;
            }

            $tier->update(['daily_cents' => $tiers[$tier->min_days]]);
            unset($tiers[$tier->min_days]);
        }

        foreach ($tiers as $minDays => $dailyCents) {
            $category->rateTiers()->create(['min_days' => $minDays, 'daily_cents' => $dailyCents]);
        }

        return $category;
    }
}
