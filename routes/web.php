<?php

use App\Http\Controllers\LoginLinkController;
use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

// The first-run page. It creates the owner, the organization and the first
// project, and closes when a user exists.
Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('setup', [SetupController::class, 'show'])->name('setup.show');
    Route::post('setup', [SetupController::class, 'store'])->name('setup.store');
});

// The one-time login link that `rustybar:install` returns.
Route::get('login/link/{user}/{nonce}', LoginLinkController::class)
    ->whereNumber('user')
    ->middleware('throttle:10,1')
    ->name('login.link');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
