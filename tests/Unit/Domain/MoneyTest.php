<?php

declare(strict_types=1);

use App\Domain\Money;

test('texto em reais vira centavos', function (string $text, int $cents): void {
    expect(Money::parse($text))->toBe($cents);
})->with([
    ['1.234,56', 123_456],
    ['R$ 1.234,56', 123_456],
    ["R$\u{A0}1.234,56", 123_456],
    ['1234,56', 123_456],
    ['120', 12_000],
    ['1.200', 120_000],
    ['0,5', 50],
    ['0,07', 7],
    [' 0 ', 0],
    ['1.234.567,89', 123_456_789],
]);

test('texto que não é dinheiro é recusado', function (string $text): void {
    expect(fn (): int => Money::parse($text))->toThrow(InvalidArgumentException::class);
})->with(['', '   ', '-1', '-0,01', '1,234', '1.23', '1234.56', '12.34,00', 'abc', '1e3', '1,', ',50', "10\n", '9999999999999']);

test('centavos voltam como texto', function (int $cents, string $text): void {
    expect(Money::format($cents))->toBe($text);
})->with([
    [123_456, 'R$ 1.234,56'],
    [0, 'R$ 0,00'],
    [7, 'R$ 0,07'],
    [100, 'R$ 1,00'],
    [99_999, 'R$ 999,99'],
    [100_000, 'R$ 1.000,00'],
    [123_456_789, 'R$ 1.234.567,89'],
]);

test('valor negativo não é formatado', function (): void {
    expect(fn (): string => Money::format(-1))->toThrow(InvalidArgumentException::class);
});
