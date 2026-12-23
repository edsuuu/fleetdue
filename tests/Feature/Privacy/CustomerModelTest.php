<?php

declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('CPF e CNH ficam cifrados, com índice para busca exata e unicidade', function (): void {
    $customer = Customer::factory()->create(['cpf' => '12345678909', 'cnh_number' => '98765432100']);
    $row = (string) json_encode(DB::table('customers')->sole());

    expect($row)->not->toContain('12345678909')->not->toContain('98765432100')
        ->and($customer->refresh()->cpf)->toBe('12345678909')
        ->and($customer->toArray())->not->toHaveKeys(['cpf', 'cpf_hash', 'cnh_number'])
        ->and(Customer::query()->where('cpf_hash', Customer::hashCpf('12345678909'))->sole()->is($customer))->toBeTrue()
        ->and(fn () => Customer::factory()->create(['cpf' => '12345678909']))->toThrow(UniqueConstraintViolationException::class);
});

test('salvar sem carregar o CPF não apaga o índice; apagar o CPF apaga', function (): void {
    $customer = Customer::factory()->create();
    $hash = $customer->cpf_hash;

    Customer::query()->select(['id', 'phone'])->findOrFail($customer->id)->update(['phone' => '(11) 90000-0000']);
    expect($customer->refresh()->cpf_hash)->toBe($hash);

    $customer->update(['cpf' => null]);
    expect($customer->refresh()->cpf_hash)->toBeNull();
});

test('a auditoria registra a mudança do cliente sem nenhum dado pessoal', function (): void {
    config(['audit.console' => true]);
    $customer = Customer::factory()->create(['name' => 'Nome Inventado', 'cpf' => '12345678909', 'phone' => '(11) 91111-1111']);
    $customer->update(['phone' => '(11) 92222-2222', 'email' => 'novo@example.com']);

    $audits = DB::table('audits')->where('auditable_type', Customer::class)->get();

    expect($audits)->toHaveCount(2);

    foreach ($audits as $audit) {
        $values = [...json_decode((string) $audit->old_values, true), ...json_decode((string) $audit->new_values, true)];

        expect(array_diff(array_keys($values), ['id']))->toBeEmpty();
    }
});
