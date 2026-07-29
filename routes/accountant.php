<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountantController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/
Route::fallback(function () {
    return response()->view('accountant.errors.404', [], 404);
});

Route::view('/accountant/login', 'accountant.login')->name('accountant.login');


Route::prefix('accountant')->middleware('accountant.guest')->group(function () {

    Route::view('/register', 'accountant.register')->name('accountant.register');

    Route::view('/forgot-password', 'accountant.forgot-password')
        ->name('accountant.forgot-password');

    Route::post('/login', [AccountantController::class, 'authenticate'])->name('accountant.auth');

    
});

/*
|--------------------------------------------------------------------------
| AUTH OWNER ROUTES (NO SUBSCRIPTION REQUIRED)
|--------------------------------------------------------------------------
*/

Route::prefix('accountant')->middleware('auth:accountant')->group(function () {

    // Subscription Page
    Route::get('/subscription', [AccountantController::class, 'subscription'])->name('accountant.subscription');
    Route::get('/subscribe', [AccountantController::class, 'subscribe'])->name('accountant.subscribe');

    // Logout
    Route::get('/logout', [AccountantController::class, 'signOut'])->name('accountant.signOut');
});

/*
|--------------------------------------------------------------------------
| AUTH OWNER + SUBSCRIPTION REQUIRED
|--------------------------------------------------------------------------
*/

Route::prefix('accountant')->middleware(['auth:accountant', 'accountant.subscription'])->group(function () {

        Route::get('/tally/dashboard', [AccountantController::class, 'dashboard'])->name('accountant.tally.dashboard');
        Route::post('/tally/sync-all', [AccountantController::class, 'syncAll'])->name('accountant.tally.sync-all');
        
        Route::get(
            '/tally/company/{company}/ledgers',
            [AccountantController::class, 'companyLedgers']
        )->name('accountant.tally.company.ledgers');


        Route::get(
            '/tally/company/{company}/ledgers-assign',
            [AccountantController::class, 'asignLedgers']
        )->name('accountant.tally.company.ledgers-assign');


         Route::get(
            '/tally/company/{company}/ledger/{ledger}/vouchers/{under?}',
            [AccountantController::class, 'ledgerVouchers']
        )->name('accountant.tally.ledger.vouchers');



        Route::post('/accountant/assign-collectors', [AccountantController::class, 'assignLedgers'])->name('accountant.assign.collectors');


    });








