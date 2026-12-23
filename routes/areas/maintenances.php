<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('manutencoes', 'maintenances.index')->name('maintenances.index');
