<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DelegationController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\RequestTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:8,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/inbox', InboxController::class)->name('inbox');

    Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/new', [RequestController::class, 'create'])->name('requests.create');
    Route::post('/requests/new/{requestType}', [RequestController::class, 'store'])->name('requests.store');
    Route::get('/requests/{approvalRequest}', [RequestController::class, 'show'])->name('requests.show');
    Route::get('/requests/{approvalRequest}/compare', [RequestController::class, 'compare'])->name('requests.compare');
    Route::get('/requests/{approvalRequest}/revise', [RequestController::class, 'edit'])->name('requests.edit');
    Route::put('/requests/{approvalRequest}/revise', [RequestController::class, 'update'])->name('requests.update');
    Route::post('/requests/{approvalRequest}/withdraw', [RequestController::class, 'withdraw'])->name('requests.withdraw');
    Route::post('/requests/{approvalRequest}/steps/{position}/decision', [DecisionController::class, 'store'])
        ->whereNumber('position')->name('requests.decide');

    Route::get('/delegations', [DelegationController::class, 'index'])->name('delegations.index');
    Route::post('/delegations', [DelegationController::class, 'store'])->name('delegations.store');
    Route::delete('/delegations/{delegation}', [DelegationController::class, 'destroy'])->name('delegations.destroy');

    Route::get('/notices', [NoticeController::class, 'index'])->name('notices.index');
    Route::post('/notices/read', [NoticeController::class, 'readAll'])->name('notices.read');

    Route::get('/admin/types', [RequestTypeController::class, 'index'])->name('types.index');
    Route::get('/admin/types/{requestType}', [RequestTypeController::class, 'edit'])->name('types.edit');
    Route::put('/admin/types/{requestType}', [RequestTypeController::class, 'update'])->name('types.update');
});
