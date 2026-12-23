<?php

declare(strict_types=1);

use App\Domain\RateSnapshot;
use App\Domain\RentalPricing;

const HOUR = 60;
const DAY = 1440;

function rates(): RateSnapshot
{
    return new RateSnapshot([1 => 12_000, 7 => 10_000], kmPerDay: 100, extraKmCents: 150, fuelEighthCents: 4_000);
}

test('tabela de preço da arquitetura', function (int $minutes, int $kilometers, int $missingEighths, array $damages, array $lines): void {
    $pricing = new RentalPricing(toleranceMinutes: 60, extraHourDivisor: 6);

    $price = $pricing->price(rates(), $minutes, $kilometers, $missingEighths, $damages);

    $summary = array_map(fn (array $line): array => [$line['kind'], $line['quantity'], $line['unit_cents'], $line['total_cents']], $price['lines']);

    expect($summary)->toBe($lines)
        ->and($price['total_cents'])->toBe(array_sum(array_column($price['lines'], 'total_cents')));
})->with([
    '2 h' => [2 * HOUR, 0, 0, [], [['daily', 1, 12_000, 12_000]]],
    '2 d 0 h 40' => [2 * DAY + 40, 0, 0, [], [['daily', 2, 12_000, 24_000]]],
    'tolerância exata' => [2 * DAY + 60, 0, 0, [], [['daily', 2, 12_000, 24_000]]],
    '2 d 1 h 01' => [2 * DAY + 61, 0, 0, [], [['daily', 2, 12_000, 24_000], ['extra_hours', 2, 2_000, 4_000]]],
    '2 d 3 h' => [2 * DAY + 3 * HOUR, 0, 0, [], [['daily', 2, 12_000, 24_000], ['extra_hours', 3, 2_000, 6_000]]],
    '2 d 5 h' => [2 * DAY + 5 * HOUR, 0, 0, [], [['daily', 2, 12_000, 24_000], ['extra_hours', 5, 2_000, 10_000]]],
    '2 d 5 h 01' => [2 * DAY + 5 * HOUR + 1, 0, 0, [], [['daily', 3, 12_000, 36_000]]],
    '6 d 5 h 01 chega à faixa de 7' => [6 * DAY + 5 * HOUR + 1, 0, 0, [], [['daily', 7, 10_000, 70_000]]],
    '7 d' => [7 * DAY, 0, 0, [], [['daily', 7, 10_000, 70_000]]],
    '2 d, 350 km' => [2 * DAY, 350, 0, [], [['daily', 2, 12_000, 24_000], ['extra_km', 150, 150, 22_500]]],
    '2 d, 200 km na franquia' => [2 * DAY, 200, 0, [], [['daily', 2, 12_000, 24_000]]],
    '2 d, combustível 8 para 5' => [2 * DAY, 0, 8 - 5, [], [['daily', 2, 12_000, 24_000], ['fuel', 3, 4_000, 12_000]]],
    '2 d, combustível 5 para 8' => [2 * DAY, 0, 5 - 8, [], [['daily', 2, 12_000, 24_000]]],
    'tudo junto' => [2 * DAY + 3 * HOUR, 350, 3, [['description' => 'Para-choque', 'cents' => 15_000]], [
        ['daily', 2, 12_000, 24_000],
        ['extra_hours', 3, 2_000, 6_000],
        ['extra_km', 150, 150, 22_500],
        ['fuel', 3, 4_000, 12_000],
        ['damage', 1, 15_000, 15_000],
    ]],
]);

test('hora extra de diária que não divide por seis', function (): void {
    $price = new RentalPricing(60, 6)->price(new RateSnapshot([1 => 10_000], null, 0, 0), DAY + 5 * HOUR);

    expect($price['total_cents'])->toBe(18_330);
});

test('km livre não cobra excedente', function (): void {
    $price = new RentalPricing(60, 6)->price(new RateSnapshot([1 => 12_000], null, 150, 0), DAY, 9_999);

    expect($price['total_cents'])->toBe(12_000);
});

test('entrada impossível é recusada', function (int $minutes, int $kilometers, array $damages): void {
    expect(fn (): array => new RentalPricing(60, 6)->price(rates(), $minutes, $kilometers, 0, $damages))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'duração negativa' => [-1, 0, []],
    'km negativo' => [60, -1, []],
    'avaria negativa' => [60, 0, [['description' => 'Risco', 'cents' => -1]]],
]);

test('tarifa sem faixa de um dia ou com valor zerado é recusada', function (array $tiers): void {
    expect(fn (): RateSnapshot => new RateSnapshot($tiers, null, 0, 0))->toThrow(InvalidArgumentException::class);
})->with([[[]], [[7 => 10_000]], [[1 => 0]], [[1 => 12_000, 7 => -1]]]);

test('a cópia da tarifa vai e volta pelo JSON do banco', function (): void {
    $stored = json_decode(json_encode(rates()->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

    expect(RateSnapshot::fromArray($stored))->toEqual(rates());
});
