<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/hoje')->name('home');

Route::middleware('auth')->group(function (): void {
    foreach (glob(__DIR__.'/areas/*.php') ?: [] as $area) {
        require $area;
    }
});

require __DIR__.'/settings.php';
