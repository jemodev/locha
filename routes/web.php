<?php

declare(strict_types=1);

use App\Http\Controllers\Expense\ExpenseController;
use App\Http\Controllers\Expense\ExportExpensesController;
use App\Http\Controllers\Expense\MonthSummaryController;
use App\Http\Controllers\Expense\RecordExpenseController;
use App\Http\Controllers\Expense\StoreExpenseController;
use App\Http\Controllers\Expense\SyncExpenseController;
use App\Http\Controllers\Receipts\ScanReceiptController;
use App\Http\Controllers\Receipts\ShowReceiptImageController;
use App\Http\Controllers\Receipts\UpdateReceiptItemsController;
use App\Models\Expense;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

Route::post('/register', [RegisteredUserController::class, 'store'])
    ->middleware(['guest:'.config('fortify.guard'), 'throttle:register'])
    ->name('register.store');

// The generated SW precaches the manifest at the root (see vite.config.ts).
Route::get('/manifest.webmanifest', fn (): BinaryFileResponse => response()->file(
    public_path('build/manifest.webmanifest'),
    ['Content-Type' => 'application/manifest+json'],
))->name('pwa.manifest');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', RecordExpenseController::class)->name('expenses.record');
    Route::post('/expenses', StoreExpenseController::class)->name('expenses.store');
    Route::post('/expenses/sync', SyncExpenseController::class)->name('expenses.sync');
    Route::post('/expenses/receipts/scan', ScanReceiptController::class)
        ->can('scanReceipt', Expense::class)
        ->middleware('throttle:receipt-scans')
        ->name('expenses.receipts.scan');
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/csv', ExportExpensesController::class)->name('expenses.export');
    Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->can('update', 'expense')->name('expenses.edit');
    Route::get('/expenses/{expense}/receipt/image', ShowReceiptImageController::class)->can('update', 'expense')->name('expenses.receipt.image');
    Route::put('/expenses/{expense}/receipt/items', UpdateReceiptItemsController::class)->name('expenses.receipt.items.update');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->can('delete', 'expense')->name('expenses.destroy');
    Route::get('/month', MonthSummaryController::class)->name('expenses.month');
});

require __DIR__.'/settings.php';
