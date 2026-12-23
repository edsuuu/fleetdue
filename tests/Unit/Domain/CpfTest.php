<?php

declare(strict_types=1);

use App\Domain\Cpf;

test('normaliza, formata e mascara', function (): void {
    expect(Cpf::normalize('123.456.789-09'))->toBe('12345678909')
        ->and(Cpf::normalize(' 12345678909 '))->toBe('12345678909')
        ->and(Cpf::normalize('000.000.001-91'))->toBe('00000000191')
        ->and(Cpf::format('12345678909'))->toBe('123.456.789-09')
        ->and(Cpf::mask('12345678909'))->toBe('***.456.789-**');
});

test('CPF inválido é recusado', function (string $text): void {
    expect(fn (): string => Cpf::normalize($text))->toThrow(InvalidArgumentException::class);
})->with(['', '123', '12345678900', '12345678919', '11111111111', '123456789090', 'abc.def.ghi-jk', '12345678909x']);
