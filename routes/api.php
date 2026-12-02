<?php

use App\Http\Controllers\MockVendor\MockVendorController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'mock-vendor'], function () {
    Route::post('transfers', [MockVendorController::class, 'transfer']);
    Route::get('transfers/{transferNo}', [MockVendorController::class, 'show']);
});

Route::post('transfers', [TransferController::class, 'store']);
Route::get('transfers/{transferNo}', [TransferController::class, 'show']);
Route::get('players/{player:username}', [PlayerController::class, 'show']);
