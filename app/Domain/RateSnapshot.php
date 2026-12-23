<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

final readonly class RateSnapshot
{
    /**
     * @param  array<int, int>  $dailyCentsByMinDays
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        private array $dailyCentsByMinDays,
        public ?int $kmPerDay,
        public int $extraKmCents,
        public int $fuelEighthCents,
    ) {
        if (! isset($dailyCentsByMinDays[1])) {
            throw new InvalidArgumentException('A categoria não tem tarifa a partir de 1 dia.');
        }

        if (min($dailyCentsByMinDays) < 1 || min($extraKmCents, $fuelEighthCents, $kmPerDay ?? 0) < 0) {
            throw new InvalidArgumentException('A categoria tem tarifa com valor inválido.');
        }
    }

    /**
     * @param  array{tiers: array<int, int>, km_per_day: int|null, extra_km_cents: int, fuel_eighth_cents: int}  $data
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        return new self($data['tiers'], $data['km_per_day'], $data['extra_km_cents'], $data['fuel_eighth_cents']);
    }

    /**
     * @return array{tiers: array<int, int>, km_per_day: int|null, extra_km_cents: int, fuel_eighth_cents: int}
     */
    public function toArray(): array
    {
        return [
            'tiers' => $this->dailyCentsByMinDays,
            'km_per_day' => $this->kmPerDay,
            'extra_km_cents' => $this->extraKmCents,
            'fuel_eighth_cents' => $this->fuelEighthCents,
        ];
    }

    public function dailyCents(int $days): int
    {
        $reached = array_filter(array_keys($this->dailyCentsByMinDays), fn (int $minDays): bool => $minDays <= max($days, 1));

        return $this->dailyCentsByMinDays[max([1, ...$reached])];
    }
}
