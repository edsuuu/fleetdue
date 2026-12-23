<?php

declare(strict_types=1);

namespace App\Livewire\Customers;

use App\Domain\Cpf;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use WithPagination;

    // Sem #[Url]: a busca pode ser um CPF, e CPF não vai para o endereço.
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $term = mb_trim($this->search);

        $customers = Customer::query()
            ->when($term !== '', fn (Builder $query): Builder => $this->matching($query, $term))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->through(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
                'cpf' => is_null($customer->cpf) ? 'não informado' : Cpf::mask($customer->cpf),
                'phone' => $customer->phone ?? 'não informado',
                'anonymized' => ! is_null($customer->anonymized_at),
            ]);

        return view('livewire.customers.index', ['customers' => $customers, 'searching' => $term !== '']);
    }

    /**
     * O que só tem número e pontuação é CPF: compara o índice, e o número nunca entra na consulta.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    private function matching(Builder $query, string $term): Builder
    {
        if (preg_match('/^[\d.\-\s]+$/D', $term) === 1) {
            return $query->where('cpf_hash', Customer::hashCpf((string) preg_replace('/\D/', '', $term)));
        }

        return $query->where('name', 'like', '%'.$term.'%');
    }
}
