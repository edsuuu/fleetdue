<?php

declare(strict_types=1);

namespace App\Livewire\Customers;

use App\Domain\Cpf;
use App\Exceptions\OperationRefusedException;
use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerPrivacy;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cadastro novo e ficha do cliente. A ficha mostra o dado completo, por isso abrir fica registrado.
 */
final class Form extends Component
{
    private const array CNH_CATEGORIES = ['A', 'B', 'AB', 'C', 'D', 'E', 'AC', 'AD', 'AE', 'ACC'];

    #[Locked]
    public ?int $customerId = null;

    #[Locked]
    public bool $anonymized = false;

    public string $name = '';

    public string $cpf = '';

    public string $cnh_number = '';

    public string $cnh_category = '';

    public string $cnh_expires_on = '';

    public string $birth_date = '';

    public string $phone = '';

    public string $email = '';

    public function mount(CustomerPrivacy $privacy, ?int $customer = null): void
    {
        if (is_null($customer)) {
            return;
        }

        $record = Customer::query()->findOrFail($customer);
        $this->customerId = $record->id;
        $this->name = $record->name;
        $this->anonymized = ! is_null($record->anonymized_at);

        if ($this->anonymized) {
            return;
        }

        $sensitive = $privacy->reveal($record, $this->user());
        $this->cpf = (string) $sensitive['cpf'];
        $this->cnh_number = (string) $sensitive['cnh_number'];
        $this->cnh_category = (string) $record->cnh_category;
        $this->cnh_expires_on = (string) $record->cnh_expires_on?->format('Y-m-d');
        $this->birth_date = (string) $record->birth_date?->format('Y-m-d');
        $this->phone = (string) $record->phone;
        $this->email = (string) $record->email;
    }

    public function save(): void
    {
        $this->name = mb_trim($this->name);
        $this->email = mb_trim($this->email);
        $this->cnh_number = (string) preg_replace('/[\s.\-]/', '', $this->cnh_number);

        $data = $this->validatedData();

        try {
            $customer = DB::transaction(fn (): Customer => $this->persist($data));
        } catch (OperationRefusedException $exception) {
            Log::channel('operacao')->info('[INFO] cadastro de cliente recusado', ['customer_id' => $this->customerId, 'message' => $exception->getMessage()]);
            $this->addError('form', $exception->getMessage());

            return;
        } catch (UniqueConstraintViolationException) {
            Log::channel('operacao')->info('[INFO] CPF repetido gravado ao mesmo tempo', ['customer_id' => $this->customerId]);
            $this->addError('cpf', 'Já existe cliente com este CPF.');

            return;
        } catch (PDOException $exception) {
            // A exceção do Laravel traz os valores gravados. Só a causa do banco vai para o log.
            Log::channel('operacao')->error('[ERRO] falha ao gravar o cliente', [
                'customer_id' => $this->customerId,
                'message' => ($exception->getPrevious() ?? $exception)->getMessage(),
            ]);
            $this->addError('form', 'Não foi possível gravar agora. Nada foi salvo; tente de novo.');

            return;
        }

        if (is_null($this->customerId)) {
            session()->flash('status', 'Cliente cadastrado.');
            $this->redirectRoute('customers.show', ['customer' => $customer->id], navigate: true);

            return;
        }

        $this->dispatch('toast', variant: 'success', text: 'Cadastro atualizado.');
    }

    public function export(CustomerPrivacy $privacy): StreamedResponse
    {
        Gate::authorize('manage-personal-data');

        $data = $privacy->export($this->customer(), $this->user());

        return response()->streamDownload(
            function () use ($data): void {
                echo json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            },
            sprintf('cliente-%d.json', $this->customerId),
            ['Content-Type' => 'application/json'],
        );
    }

    public function anonymize(CustomerPrivacy $privacy): void
    {
        Gate::authorize('manage-personal-data');

        try {
            $privacy->anonymize($this->customer(), $this->user());
        } catch (OperationRefusedException $exception) {
            Log::channel('operacao')->info('[INFO] anonimização recusada', ['customer_id' => $this->customerId, 'message' => $exception->getMessage()]);
            $this->addError('anonymize', $exception->getMessage());

            return;
        } catch (PDOException $exception) {
            Log::channel('operacao')->error('[ERRO] falha ao anonimizar cliente', ['customer_id' => $this->customerId, 'exception' => $exception]);
            $this->addError('anonymize', 'Não foi possível gravar agora. Nada foi apagado; tente de novo.');

            return;
        }

        session()->flash('status', sprintf('Cliente nº %d anonimizado.', $this->customerId));
        $this->redirectRoute('customers.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.customers.form', ['categories' => self::CNH_CATEGORIES]);
    }

    private function customer(): Customer
    {
        return Customer::query()->findOrFail($this->customerId);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return array<string, string|null>
     */
    private function validatedData(): array
    {
        /** @var array<string, string> $input */
        $input = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'cpf' => ['bail', 'required', 'string', $this->uniqueCpf(...)],
            'cnh_number' => ['nullable', 'regex:/^\d{11}$/D'],
            'cnh_category' => ['nullable', 'in:'.implode(',', self::CNH_CATEGORIES)],
            'cnh_expires_on' => ['nullable', 'date_format:Y-m-d'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ], [
            'cnh_number.regex' => 'A CNH tem 11 dígitos.',
            'birth_date.before' => 'O nascimento precisa ser antes de hoje.',
        ], [
            'name' => 'nome',
            'cpf' => 'CPF',
            'cnh_number' => 'número da CNH',
            'cnh_category' => 'categoria da CNH',
            'cnh_expires_on' => 'validade da CNH',
            'birth_date' => 'nascimento',
            'phone' => 'telefone',
            'email' => 'e-mail',
        ]);

        $data = array_map(fn (string $value): ?string => $value === '' ? null : $value, $input);
        $data['cpf'] = Cpf::normalize($input['cpf']);

        return $data;
    }

    private function uniqueCpf(string $attribute, string $value, Closure $fail): void
    {
        try {
            $digits = Cpf::normalize($value);
        } catch (InvalidArgumentException $exception) {
            $fail($exception->getMessage());

            return;
        }

        $taken = Customer::query()->where('cpf_hash', Customer::hashCpf($digits))->where('id', '!=', $this->customerId ?? 0)->exists();

        if ($taken) {
            $fail('Já existe cliente com este CPF.');
        }
    }

    /**
     * @param  array<string, string|null>  $data
     *
     * @throws OperationRefusedException
     */
    private function persist(array $data): Customer
    {
        $customer = is_null($this->customerId) ? new Customer : $this->customer();

        // Outra pessoa pode ter anonimizado com esta ficha aberta: gravar traria os dados de volta.
        if (! is_null($customer->anonymized_at)) {
            throw new OperationRefusedException('Cadastro anonimizado não pode ser alterado.');
        }

        $customer->fill($data)->save();

        return $customer;
    }
}
