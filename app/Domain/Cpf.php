<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;
use SensitiveParameter;

final class Cpf
{
    /**
     * @throws InvalidArgumentException
     */
    public static function normalize(#[SensitiveParameter] string $text): string
    {
        $digits = str_replace(['.', '-', ' '], '', $text);

        if (preg_match('/^(?!(\d)\1{10})\d{11}$/D', $digits) !== 1 || ! self::hasValidCheckDigits($digits)) {
            throw new InvalidArgumentException('CPF inválido.');
        }

        return $digits;
    }

    public static function format(#[SensitiveParameter] string $digits): string
    {
        return sprintf('%s.%s.%s-%s', ...self::blocks($digits));
    }

    public static function mask(#[SensitiveParameter] string $digits): string
    {
        [, $second, $third] = self::blocks($digits);

        return sprintf('***.%s.%s-**', $second, $third);
    }

    private static function hasValidCheckDigits(#[SensitiveParameter] string $digits): bool
    {
        foreach ([9, 10] as $position) {
            $sum = 0;

            for ($index = 0; $index < $position; $index++) {
                $sum += (int) $digits[$index] * ($position + 1 - $index);
            }

            if ((int) $digits[$position] !== $sum * 10 % 11 % 10) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{string, string, string, string}
     */
    private static function blocks(#[SensitiveParameter] string $digits): array
    {
        return [mb_substr($digits, 0, 3), mb_substr($digits, 3, 3), mb_substr($digits, 6, 3), mb_substr($digits, 9, 2)];
    }
}
