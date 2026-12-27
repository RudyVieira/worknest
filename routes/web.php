<?php

use App\Http\Controllers\DemoController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SpaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/spaces');

// Public routes
Route::get('/spaces', [SpaceController::class, 'index'])->name('spaces.index');
Route::get('/spaces/{space}', [SpaceController::class, 'show'])->name('spaces.show');

Route::middleware('auth')->group(function () {
    Route::redirect('/dashboard', '/my-reservations')->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Booking routes
    Route::post('/spaces/{space}/book', [SpaceController::class, 'book'])
        ->middleware(['verified', 'throttle:booking'])
        ->name('spaces.book');

    // Payment routes
    Route::get('/payment/{reservation}', [PaymentController::class, 'show'])->name('payment.show');
    Route::get('/payment/{reservation}/success', [PaymentController::class, 'success'])->name('payment.success');
    Route::get('/payment/{reservation}/cancel', [PaymentController::class, 'cancel'])->name('payment.cancel');

    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])
        ->middleware('throttle:invoices')
        ->name('invoices.pdf');

    // Reservations routes
    Route::get('/my-reservations', [SpaceController::class, 'myReservations'])->name('reservations.index');
    Route::get('/reservations/{reservation}', [SpaceController::class, 'showReservation'])->name('reservations.show');
    Route::post('/reservations/{reservation}/cancel', [SpaceController::class, 'cancelReservation'])->name('reservations.cancel');
});

// Demo mode only (404 otherwise)
Route::post('/demo/login/{account}', [DemoController::class, 'login'])->name('demo.login');
Route::post('/demo/reset', [DemoController::class, 'reset'])->name('demo.reset');

// Stripe webhook (authenticated by its signature)
Route::post('/webhook/stripe', [PaymentController::class, 'webhook'])->name('webhook.stripe');

require __DIR__.'/auth.php';
