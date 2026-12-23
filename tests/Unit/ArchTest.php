<?php

declare(strict_types=1);

arch('o domínio não conhece o framework')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'Carbon', 'Livewire', 'App\Models', 'App\Services', 'App\Livewire', 'App\Exceptions']);

arch('nada de função de depuração no código')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

test('o domínio não usa ponto flutuante', function (): void {
    $files = glob(dirname(__DIR__, 2).'/app/Domain/*.php') ?: [];

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        foreach (PhpToken::tokenize((string) file_get_contents($file)) as $token) {
            $forbidden = $token->is([T_DNUMBER, T_DOUBLE_CAST, '/'])
                || ($token->is(T_STRING) && in_array(mb_strtolower($token->text), ['float', 'floatval', 'round', 'ceil', 'floor', 'number_format', 'fdiv'], true));

            expect($forbidden)->toBeFalse(sprintf('%s:%d usa "%s"', basename($file), $token->line, $token->text));
        }
    }
});
