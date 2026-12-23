<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('disponibilidade', 'availability.index')->name('availability');
