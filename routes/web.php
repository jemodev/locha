<?php

declare(strict_types=1);

use App\Http\Controllers\Expense\ExpenseController;
use App\Http\Controllers\Expense\ExportExpensesController;
use App\Http\Controllers\Expense\RecordExpenseController;
use App\Http\Controllers\Expense\StoreExpenseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', RecordExpenseController::class)->name('expenses.record');
    Route::post('/expenses', StoreExpenseController::class)->name('expenses.store');
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/csv', ExportExpensesController::class)->name('expenses.export');
});

require __DIR__.'/settings.php';
