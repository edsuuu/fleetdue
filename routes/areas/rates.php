<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('tarifas', 'rates.index')->name('rates.index')->middleware('can:manage-rates');
