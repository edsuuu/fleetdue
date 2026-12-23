<?php

declare(strict_types=1);

use App\Domain\Plate;

test('normaliza placa antiga e Mercosul', function (string $text, string $plate): void {
    expect(Plate::normalize($text))->toBe($plate);
})->with([
    ['abc-1234', 'ABC1234'],
    ['ABC1234', 'ABC1234'],
    [' abc 1d23 ', 'ABC1D23'],
    ['ABC-1D23', 'ABC1D23'],
]);

test('placa fora do padrão é recusada', function (string $text): void {
    expect(fn (): string => Plate::normalize($text))->toThrow(InvalidArgumentException::class);
})->with(['', 'AB1234', 'ABC12345', 'ABCD123', 'ABC12D3', '1BC1234', 'ÁBC1234', 'ABC1234;']);

test('só a placa antiga leva hífen na tela', function (): void {
    expect(Plate::format('ABC1234'))->toBe('ABC-1234')
        ->and(Plate::format('ABC1D23'))->toBe('ABC1D23');
});
