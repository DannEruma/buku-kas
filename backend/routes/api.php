<?php

use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['api.json'])->group(function () {
    Route::apiResource('transactions', TransactionController::class);
});
