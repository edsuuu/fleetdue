<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

/**
 * @phpstan-type PriceLine array{kind: string, description: string, quantity: int, unit_cents: int, total_cents: int}
 */
final readonly class RentalPricing
{
    private const int MINUTES_PER_DAY = 1440;

    public function __construct(
        private int $toleranceMinutes,
        private int $extraHourDivisor,
    ) {}

    /**
     * Estimativa e fechamento usam esta mesma conta: estimar é fechar sem km, combustível e avarias.
     *
     * @param  int  $missingEighths  oitavos na retirada menos oitavos na devolução; negativo não gera crédito
     * @param  array<int, array{description: string, cents: int}>  $damages
     * @return array{lines: list<PriceLine>, total_cents: int}
     *
     * @throws InvalidArgumentException
     */
    public function price(RateSnapshot $rates, int $minutes, int $kilometers = 0, int $missingEighths = 0, array $damages = []): array
    {
        if ($minutes < 0 || $kilometers < 0) {
            throw new InvalidArgumentException('Duração e quilometragem não podem ser negativas.');
        }

        [$days, $extraHours] = $this->daysAndExtraHours($minutes);
        $dailyCents = $rates->dailyCents($days);
        $extraKilometers = is_null($rates->kmPerDay) ? 0 : max(0, $kilometers - $days * $rates->kmPerDay);

        $lines = [
            $this->line('daily', 'Diárias', $days, $dailyCents),
            $this->line('extra_hours', 'Horas extras', $extraHours, intdiv($dailyCents, $this->extraHourDivisor)),
            $this->line('extra_km', 'Quilômetros excedentes', $extraKilometers, $rates->extraKmCents),
            $this->line('fuel', 'Combustível faltante (oitavos)', max(0, $missingEighths), $rates->fuelEighthCents),
        ];

        foreach ($damages as $damage) {
            if ($damage['cents'] < 0) {
                throw new InvalidArgumentException('O valor da avaria não pode ser negativo.');
            }

            $lines[] = $this->line('damage', $damage['description'], 1, $damage['cents']);
        }

        $lines = array_values(array_filter($lines, fn (array $line): bool => $line['quantity'] > 0));

        return ['lines' => $lines, 'total_cents' => array_sum(array_column($lines, 'total_cents'))];
    }

    /**
     * @return array{int, int}
     */
    private function daysAndExtraHours(int $minutes): array
    {
        $fullDays = intdiv($minutes, self::MINUTES_PER_DAY);
        $remainder = $minutes % self::MINUTES_PER_DAY;

        if ($fullDays === 0) {
            return [1, 0];
        }

        if ($remainder <= $this->toleranceMinutes) {
            return [$fullDays, 0];
        }

        $hours = intdiv($remainder + 59, 60);

        return $hours >= $this->extraHourDivisor ? [$fullDays + 1, 0] : [$fullDays, $hours];
    }

    /**
     * @return PriceLine
     */
    private function line(string $kind, string $description, int $quantity, int $unitCents): array
    {
        return [
            'kind' => $kind,
            'description' => $description,
            'quantity' => $quantity,
            'unit_cents' => $unitCents,
            'total_cents' => $quantity * $unitCents,
        ];
    }
}
