<?php

declare(strict_types=1);

use App\Http\Controllers\ContractController;
use App\Http\Controllers\PhotoController;
use Illuminate\Support\Facades\Route;

Route::view('locacoes/{rental}/retirada', 'rentals.pickup')->where('rental', '[0-9]{1,18}')->name('rentals.pickup');
Route::get('locacoes/{rental}/contrato', [ContractController::class, 'show'])->where('rental', '[0-9]{1,18}')->name('rentals.contract');
Route::get('fotos/{photo}', [PhotoController::class, 'show'])->where('photo', '[0-9]{1,18}')->name('photos.show');
