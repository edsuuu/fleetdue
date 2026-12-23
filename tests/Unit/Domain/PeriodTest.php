<?php

declare(strict_types=1);

use App\Domain\Period;

function period(string $start, string $end): Period
{
    return new Period(new DateTimeImmutable($start), new DateTimeImmutable($end));
}

test('o fim precisa vir depois do início', function (string $start, string $end): void {
    expect(fn (): Period => period($start, $end))->toThrow(InvalidArgumentException::class);
})->with([
    ['2027-01-10 10:00:00', '2027-01-10 10:00:00'],
    ['2027-01-10 10:00:00', '2027-01-10 09:59:59'],
    ['2027-01-10 10:00:00.1', '2027-01-10 10:00:00.9'],
]);

test('o período é semiaberto', function (string $start, string $end, bool $overlaps): void {
    $base = period('2027-01-10 10:00', '2027-01-12 10:00');
    $other = period($start, $end);

    expect($base->overlaps($other))->toBe($overlaps)
        ->and($other->overlaps($base))->toBe($overlaps);
})->with([
    'encosta antes' => ['2027-01-09 10:00', '2027-01-10 10:00', false],
    'encosta depois' => ['2027-01-12 10:00', '2027-01-13 10:00', false],
    'um segundo dentro' => ['2027-01-12 09:59:59', '2027-01-13 10:00', true],
    'contido' => ['2027-01-11 10:00', '2027-01-11 11:00', true],
    'contém' => ['2027-01-01 10:00', '2027-01-31 10:00', true],
    'igual' => ['2027-01-10 10:00', '2027-01-12 10:00', true],
    'longe' => ['2027-02-10 10:00', '2027-02-12 10:00', false],
]);

test('conta os minutos cheios', function (): void {
    expect(period('2027-01-10 10:00', '2027-01-12 11:01')->minutes())->toBe(2 * 1440 + 61)
        ->and(period('2027-01-10 10:00:00', '2027-01-10 10:01:59')->minutes())->toBe(1);
});

test('converte o fuso de entrada para o da aplicação', function (): void {
    $previous = date_default_timezone_get();
    date_default_timezone_set('America/Sao_Paulo');

    try {
        $period = period('2027-01-10T13:00:00+00:00', '2027-01-10T15:00:00+00:00');

        expect($period->start->format('Y-m-d H:i:s'))->toBe('2027-01-10 10:00:00');
    } finally {
        date_default_timezone_set($previous);
    }
});
