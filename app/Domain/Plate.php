<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

final class Plate
{
    /**
     * @throws InvalidArgumentException
     */
    public static function normalize(string $text): string
    {
        $plate = mb_strtoupper(str_replace(['-', ' '], '', $text));

        if (preg_match('/^[A-Z]{3}\d[A-Z\d]\d{2}$/D', $plate) !== 1) {
            throw new InvalidArgumentException('Placa inválida. Use ABC-1234 ou ABC1D23.');
        }

        return $plate;
    }

    public static function format(string $plate): string
    {
        return (string) preg_replace('/^([A-Z]{3})(\d{4})$/D', '$1-$2', $plate);
    }
}
