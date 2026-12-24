<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

it('prende a palavra com hífen que cabe na coluna', function (string $name, string $html): void {
    expect(mb_trim(Blade::render('<x-vehicle-name :value="$name" />', ['name' => $name])))->toBe($html);
})->with([
    'modelo' => ['Volkswagen T-Cross', 'Volkswagen <span class="whitespace-nowrap">T-Cross</span>'],
    'marca' => ['Mercedes-Benz Sprinter', '<span class="whitespace-nowrap">Mercedes-Benz</span> Sprinter'],
    'sem hífen' => ['Fiat Mobi', 'Fiat Mobi'],
    'comprida demais' => ['Marca Utilitário-Refrigerado', 'Marca Utilitário-Refrigerado'],
    'HTML digitado' => ['<b>x-y</b> T-Cross', '&lt;b&gt;x-y&lt;/b&gt; <span class="whitespace-nowrap">T-Cross</span>'],
]);
