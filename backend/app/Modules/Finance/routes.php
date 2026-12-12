<?php

use App\Modules\Finance\Http\Controllers\FeeConfigController;
use App\Modules\Finance\Http\Controllers\FeeScheduleController;
use App\Modules\Finance\Http\Controllers\InvoiceController;
use App\Modules\Finance\Http\Controllers\MyFinanceController;
use App\Modules\Finance\Http\Controllers\PaymentController;
use App\Modules\Finance\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Gateway notifications: public, authenticated by the gateway's signature or a status requery.
Route::post('payments/webhooks/{gateway}', WebhookController::class)->whereIn('gateway', ['paystack', 'remita'])->middleware('throttle:120,1');

Route::middleware('auth:sanctum')->group(function () {
    // Payer portal (students and applicants).
    Route::get('my/finance', [MyFinanceController::class, 'overview']);
    Route::post('my/invoices', [MyFinanceController::class, 'requestInvoice']);
    Route::get('my/invoices/{invoice}', [MyFinanceController::class, 'show']);
    Route::post('my/invoices/{invoice}/pay', [MyFinanceController::class, 'pay']);
    Route::post('my/invoices/{invoice}/bank-payments', [MyFinanceController::class, 'bankPayment']);
    Route::post('my/payments/{reference}/confirm', [MyFinanceController::class, 'confirm']);
    Route::get('receipts/{receipt}', [MyFinanceController::class, 'receipt']);

    // Configuration.
    Route::get('fee-categories', [FeeConfigController::class, 'categories']);
    Route::post('fee-categories', [FeeConfigController::class, 'saveCategory']);
    Route::patch('fee-categories/{category}', [FeeConfigController::class, 'saveCategory'])->whereNumber('category');
    Route::get('fee-items', [FeeConfigController::class, 'items']);
    Route::post('fee-items', [FeeConfigController::class, 'saveItem']);
    Route::patch('fee-items/{item}', [FeeConfigController::class, 'saveItem'])->whereNumber('item');
    Route::get('payment-gateways', [FeeConfigController::class, 'gateways']);
    Route::patch('payment-gateways/{code}', [FeeConfigController::class, 'updateGateway']);

    Route::get('fee-schedules', [FeeScheduleController::class, 'index']);
    Route::post('fee-schedules', [FeeScheduleController::class, 'store']);
    Route::get('fee-schedules/{schedule}', [FeeScheduleController::class, 'show']);
    Route::patch('fee-schedules/{schedule}', [FeeScheduleController::class, 'update']);
    Route::post('fee-schedules/{schedule}/lines', [FeeScheduleController::class, 'addLine']);
    Route::patch('fee-schedules/{schedule}/lines/{line}', [FeeScheduleController::class, 'updateLine'])->whereNumber('line');
    Route::delete('fee-schedules/{schedule}/lines/{line}', [FeeScheduleController::class, 'removeLine'])->whereNumber('line');
    Route::post('fee-schedules/{schedule}/submit', [FeeScheduleController::class, 'submit']);
    Route::post('fee-schedules/{schedule}/new-version', [FeeScheduleController::class, 'newVersion']);
    Route::post('fee-schedules/{schedule}/retire', [FeeScheduleController::class, 'retire']);
    Route::get('fee-schedules/{schedule}/preview', [FeeScheduleController::class, 'preview']);

    // Invoices and accounts.
    Route::get('invoices', [InvoiceController::class, 'index']);
    Route::post('invoices/generate', [InvoiceController::class, 'generate']);
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show']);
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
    Route::post('invoices/{invoice}/adjustments', [InvoiceController::class, 'requestAdjustment']);
    Route::get('students/{student}/statement', [InvoiceController::class, 'statement']);

    // Payments.
    Route::get('payments', [PaymentController::class, 'index']);
    Route::get('payments/{payment}', [PaymentController::class, 'show']);
    Route::post('payments/{payment}/verify', [PaymentController::class, 'verify']);
    Route::post('payments/{payment}/review', [PaymentController::class, 'review']);
    Route::get('payments/{payment}/evidence', [PaymentController::class, 'evidence']);
    Route::post('payments/{payment}/refunds', [PaymentController::class, 'requestRefund']);
    Route::get('refunds', [PaymentController::class, 'refunds']);
    Route::post('refunds/{refund}/process', [PaymentController::class, 'processRefund']);
    Route::get('reconciliation', [PaymentController::class, 'reconciliationRuns']);
    Route::post('reconciliation', [PaymentController::class, 'reconcile']);
    Route::get('reconciliation/{run}', [PaymentController::class, 'reconciliationRun']);
    Route::get('finance/dashboard', [PaymentController::class, 'dashboard']);
});
