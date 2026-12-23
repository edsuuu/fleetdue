<?php

declare(strict_types=1);

namespace App\Rules;

use App\Domain\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

final readonly class MoneyRule implements ValidationRule
{
    /**
     * R$ 1.000.000,00: acima disso é erro de digitação, e a multiplicação por dias fica longe de estourar o inteiro.
     */
    private const int MAXIMUM_CENTS = 100_000_000;

    public function __construct(private int $minimumCents = 0) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $cents = Money::parse(is_string($value) ? $value : '');
        } catch (InvalidArgumentException $exception) {
            $fail($exception->getMessage());

            return;
        }

        if ($cents < $this->minimumCents || $cents > self::MAXIMUM_CENTS) {
            $fail(sprintf('Informe um valor entre %s e %s.', Money::format($this->minimumCents), Money::format(self::MAXIMUM_CENTS)));
        }
    }
}
