<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('locacoes/{rental}/devolucao', 'rentals.return')->where('rental', '[0-9]{1,18}')->name('rentals.return');
