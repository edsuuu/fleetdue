<?php

declare(strict_types=1);

// O `optimize` grava a configuração em cache: `.env` editado depois dele não vale.
test('a seção Produção do README manda editar o .env antes dos comandos que o leem', function (): void {
    $section = str((string) file_get_contents(base_path('README.md')))->after("\n## Produção\n")->before("\n## ")->toString();

    $positions = array_map(
        fn (string $step): int|false => mb_strpos($section, $step),
        ['key:generate', 'APP_ENV=production', 'php artisan migrate', 'php artisan locadora:criar-gerente', 'php artisan optimize'],
    );
    $ordered = $positions;
    sort($ordered);

    expect($positions)->not->toContain(false)->and($positions)->toBe($ordered);
});
