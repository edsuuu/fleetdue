<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('usuarios', 'users.index')->middleware('can:manage-users')->name('users.index');
