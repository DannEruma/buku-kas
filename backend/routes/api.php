<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['api.json'])->group(function () {
    Route::get('status', StatusController::class);
    Route::get('audits', AuditController::class);
    Route::apiResource('transactions', TransactionController::class);
});
