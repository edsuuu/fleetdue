<?php

declare(strict_types=1);

namespace App\Domain;

enum FineStatus: string
{
    case Pending = 'pending';
    case Charged = 'charged';
    case Paid = 'paid';

    /**
     * Sem locação não há a quem repassar: a locadora quita direto. Nenhum estado volta.
     */
    public function canMoveTo(self $target, bool $hasRental): bool
    {
        return match ($this) {
            self::Pending => $target === ($hasRental ? self::Charged : self::Paid),
            self::Charged => $target === self::Paid,
            self::Paid => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Charged => 'Repassada',
            self::Paid => 'Quitada',
        };
    }
}
