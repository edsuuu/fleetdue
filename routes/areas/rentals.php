<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('locacoes', 'rentals.index')->name('rentals.index');
Route::view('locacoes/nova', 'rentals.create')->name('rentals.create');
Route::view('locacoes/{rental}', 'rentals.show')->where('rental', '[0-9]{1,18}')->name('rentals.show');
