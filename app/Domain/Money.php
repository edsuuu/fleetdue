<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

final class Money
{
    /**
     * @throws InvalidArgumentException
     */
    public static function parse(string $text): int
    {
        $matched = preg_match('/^\s*(?:R\$\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,12})(?:,(\d{1,2}))?[ \x{A0}]*$/uD', $text, $parts);

        if ($matched !== 1 || mb_strlen($parts[1]) > 15) {
            throw new InvalidArgumentException('Informe um valor em reais, como 1.234,56.');
        }

        $reais = (int) str_replace('.', '', $parts[1]);

        return $reais * 100 + (int) mb_str_pad($parts[2] ?? '', 2, '0');
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function format(int $cents): string
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Valor negativo não é aceito.');
        }

        $reais = preg_replace('/\B(?=(\d{3})+$)/', '.', (string) intdiv($cents, 100));

        return sprintf('R$ %s,%02d', $reais, $cents % 100);
    }
}
