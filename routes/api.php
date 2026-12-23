<?php

use App\Http\Controllers\ApiVerificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.key', 'throttle:60,1'])->group(function () {
    Route::post('/verifications', [ApiVerificationController::class, 'single']);
    Route::post('/verifications/bulk', [ApiVerificationController::class, 'bulk']);
    Route::get('/lists/{emailList}', [ApiVerificationController::class, 'bulkStatus']);
    Route::get('/lists/{emailList}/results', [ApiVerificationController::class, 'bulkResults']);
});