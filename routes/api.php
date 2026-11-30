<?php

use App\Http\Controllers\MockVendor\MockVendorController;

Route::group(['prefix' => 'mock-vendor'], function () {
    Route::post('transfers', [MockVendorController::class, 'transfer']);
    Route::get('transfers/{transferNo}', [MockVendorController::class, 'show']);
});
