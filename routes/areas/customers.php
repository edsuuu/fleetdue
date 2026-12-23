<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('clientes', 'customers.index')->name('customers.index');
Route::view('clientes/novo', 'customers.create')->name('customers.create');
Route::view('clientes/{customer}', 'customers.show')->where('customer', '[0-9]{1,18}')->name('customers.show');
