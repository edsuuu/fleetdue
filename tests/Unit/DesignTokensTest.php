<?php

declare(strict_types=1);

/**
 * @return array<string, array{string, string}> token => [claro, escuro]
 */
function designTokens(): array
{
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/site/tokens.css');

    preg_match_all('/--color-([a-z-]+):\s*(?:light-dark\(\s*)?(#[0-9a-f]{6})(?:\s*,\s*(#[0-9a-f]{6})\s*\))?\s*;/', $css, $matches, PREG_SET_ORDER);

    $tokens = [];

    foreach ($matches as $match) {
        $tokens[$match[1]] = [$match[2], $match[3] ?? $match[2]];
    }

    return $tokens;
}

/**
 * Razão de contraste da WCAG 2.x.
 */
function contrastRatio(string $foreground, string $background): float
{
    $luminance = function (string $hex): float {
        [$red, $green, $blue] = array_map(function (string $pair): float {
            $channel = hexdec($pair) / 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, mb_str_split(mb_substr($hex, 1), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    };

    $values = [$luminance($foreground), $luminance($background)];

    return (max($values) + 0.05) / (min($values) + 0.05);
}

/**
 * @return list<string>
 */
function bladeFiles(): array
{
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views')) as $file) {
        if (str_ends_with((string) $file, '.blade.php')) {
            $files[] = (string) $file;
        }
    }

    return $files;
}

test('o par de cores passa em AA nos dois temas', function (string $foreground, string $background, float $minimum): void {
    $tokens = designTokens();

    expect($tokens)->toHaveKeys([$foreground, $background]);

    foreach (['claro', 'escuro'] as $theme => $name) {
        $ratio = contrastRatio($tokens[$foreground][$theme], $tokens[$background][$theme]);

        expect($ratio)->toBeGreaterThanOrEqual($minimum, sprintf('%s em %s no tema %s dá %.2f', $foreground, $background, $name, $ratio));
    }
})->with(function (): array {
    $pairs = [];

    foreach (['paper', 'surface'] as $background) {
        foreach (['ink', 'ink-soft', 'plate', 'danger'] as $text) {
            $pairs[sprintf('texto %s em %s', $text, $background)] = [$text, $background, 4.5];
        }

        $pairs['borda de campo em '.$background] = ['field-border', $background, 3.0];
        $pairs['foco em '.$background] = ['plate', $background, 3.0];
    }

    foreach (['reserved', 'open', 'maintenance', 'late', 'closed'] as $state) {
        $pairs['selo '.$state] = [$state, $state.'-bg', 4.5];
    }

    foreach (['plate' => 'on-plate', 'signal' => 'on-signal', 'danger' => 'on-danger', 'plate-face' => 'plate-ink', 'plate-band' => 'plate-band-ink'] as $background => $text) {
        $pairs[sprintf('texto %s em %s', $text, $background)] = [$text, $background, 4.5];
    }

    return $pairs;
});

test('os neutros claros são cinza puro, sem tom quente', function (string $token): void {
    $hex = designTokens()[$token][0];

    expect(array_unique(mb_str_split(mb_substr($hex, 1), 2)))->toHaveCount(1, sprintf('%s é %s', $token, $hex));
})->with(['paper', 'surface', 'line', 'closed-bg']);

test('nenhuma Blade usa cor literal nem cor da paleta do Tailwind', function (): void {
    expect(bladeFiles())->not->toBeEmpty();

    $forbidden = [
        '/#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})(?![\w-])/i',
        '/\b(?:rgba?|hsla?|oklch|oklab)\(/i',
        '/(?<![\w-])(?:[a-z]+-)+(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}/',
        '/(?<![\w-])(?:bg|text|border|ring|outline|fill|stroke|divide|shadow|decoration|accent|caret|placeholder)-(?:white|black)(?![\w-])/',
    ];

    foreach (bladeFiles() as $file) {
        foreach ($forbidden as $pattern) {
            preg_match($pattern, (string) file_get_contents($file), $found);

            expect($found)->toBeEmpty(sprintf('%s usa "%s"', basename($file), $found[0] ?? ''));
        }
    }
});

test('só o arquivo de tokens declara cor, e nada no visual vem de fora', function (): void {
    $root = dirname(__DIR__, 2);

    foreach (['site/components.css', 'resources/css/app.css', 'resources/css/print.css'] as $file) {
        preg_match('/#(?:[0-9a-f]{6}|[0-9a-f]{3})(?![\w-])|\b(?:rgba?|hsla?)\(/i', (string) file_get_contents($root.'/'.$file), $found);

        expect($found)->toBeEmpty(sprintf('%s usa "%s"', $file, $found[0] ?? ''));
    }

    foreach (['site/tokens.css', 'site/components.css', 'site/design-system.html', 'resources/css/app.css', 'resources/css/print.css', 'vite.config.js'] as $file) {
        expect((string) file_get_contents($root.'/'.$file))->not->toMatch('~(?:src|href)=["\']https?://|url\(["\']?https?://|@import\s+["\']https?://|fonts/bunny~i', $file);
    }
});
