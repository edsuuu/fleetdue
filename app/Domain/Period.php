<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final readonly class Period
{
    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    /**
     * Guarda o período no fuso da aplicação e em segundos inteiros, que é como o banco compara.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(DateTimeInterface $start, DateTimeInterface $end)
    {
        $this->start = $this->normalize($start);
        $this->end = $this->normalize($end);

        if ($this->start >= $this->end) {
            throw new InvalidArgumentException('O fim precisa ser depois do início.');
        }
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $this->end > $other->start;
    }

    public function minutes(): int
    {
        return intdiv($this->end->getTimestamp() - $this->start->getTimestamp(), 60);
    }

    private function normalize(DateTimeInterface $moment): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$moment->getTimestamp())
            ->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }
}
