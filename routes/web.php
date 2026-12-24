<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [App\Http\Controllers\AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [App\Http\Controllers\AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.store');
    Route::get('/register', [App\Http\Controllers\AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [App\Http\Controllers\AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');
    Route::get('/forgot-password', [App\Http\Controllers\AuthController::class, 'forgotForm'])->name('password.request');
    Route::post('/forgot-password', [App\Http\Controllers\AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [App\Http\Controllers\AuthController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [App\Http\Controllers\AuthController::class, 'resetPassword'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [App\Http\Controllers\AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', App\Http\Controllers\DashboardController::class)->name('dashboard');
    Route::get('/verify', [App\Http\Controllers\VerificationController::class, 'create'])->name('verifications.create');
    Route::post('/verify', [App\Http\Controllers\VerificationController::class, 'store'])->middleware('throttle:30,1')->name('verifications.store');
    Route::get('/verifications/{verification}', [App\Http\Controllers\VerificationController::class, 'show'])->name('verifications.show');
    Route::get('/verifications/{verification}/progress', [App\Http\Controllers\VerificationController::class, 'progress'])->name('verifications.progress');
    Route::get('/lists/upload', [App\Http\Controllers\EmailListController::class, 'create'])->name('lists.create');
    Route::post('/lists', [App\Http\Controllers\EmailListController::class, 'store'])->middleware('throttle:10,1')->name('lists.store');
    Route::get('/lists', [App\Http\Controllers\EmailListController::class, 'index'])->name('lists.index');
    Route::get('/lists/{emailList}', [App\Http\Controllers\EmailListController::class, 'show'])->name('lists.show');
    Route::post('/lists/{emailList}/process', [App\Http\Controllers\EmailListController::class, 'process'])->name('lists.process');
    Route::post('/lists/{emailList}/stop', [App\Http\Controllers\EmailListController::class, 'stop'])->name('lists.stop');
    Route::post('/lists/{emailList}/resume', [App\Http\Controllers\EmailListController::class, 'resume'])->name('lists.resume');
    Route::post('/lists/{emailList}/reverify', [App\Http\Controllers\EmailListController::class, 'reverify'])->middleware('throttle:3,1')->name('lists.reverify');
    Route::get('/lists/{emailList}/progress', [App\Http\Controllers\EmailListController::class, 'progress'])->name('lists.progress');
    Route::get('/lists/{emailList}/export', [App\Http\Controllers\EmailListController::class, 'export'])->name('lists.export');
    Route::get('/settings/api-keys', [App\Http\Controllers\ApiKeyController::class, 'index'])->name('settings.api-keys');
    Route::post('/settings/api-keys', [App\Http\Controllers\ApiKeyController::class, 'store'])->middleware('throttle:10,1')->name('settings.api-keys.store');
    Route::delete('/settings/api-keys/{apiKey}', [App\Http\Controllers\ApiKeyController::class, 'revoke'])->name('settings.api-keys.revoke');
    Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::get('/settings/suppressions', [App\Http\Controllers\SuppressionController::class, 'index'])->name('settings.suppressions');
    Route::post('/settings/suppressions', [App\Http\Controllers\SuppressionController::class, 'store'])->middleware('throttle:20,1')->name('settings.suppressions.store');
    Route::delete('/settings/suppressions/{suppressionEntry}', [App\Http\Controllers\SuppressionController::class, 'destroy'])->name('settings.suppressions.destroy');
});

Route::get('/api-documentation', fn () => response()->file(base_path('docs/api.md'), ['Content-Type' => 'text/markdown']))->name('api.documentation');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [App\Http\Controllers\AdminController::class, 'index'])->name('index');
    Route::post('/users/{user}/credits', [App\Http\Controllers\AdminController::class, 'adjustCredits'])->name('users.credits');
    Route::post('/plans', [App\Http\Controllers\AdminController::class, 'storePlan'])->name('plans.store');
    Route::patch('/plans/{plan}', [App\Http\Controllers\AdminController::class, 'updatePlan'])->name('plans.update');
});
