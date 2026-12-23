<?php

declare(strict_types=1);

namespace App\Domain;

enum RentalStatus: string
{
    case Reserved = 'reserved';
    case Open = 'open';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Reserved => 'Reservada',
            self::Open => 'Na rua',
            self::Closed => 'Encerrada',
            self::Cancelled => 'Cancelada',
        };
    }
}
