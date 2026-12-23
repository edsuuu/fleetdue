<?php

declare(strict_types=1);

namespace App\Domain;

enum InspectionKind: string
{
    case Pickup = 'pickup';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Pickup => 'Retirada',
            self::Return => 'Devolução',
        };
    }
}
