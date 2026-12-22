<?php

use App\Http\Controllers\Integration\V1\InvoiceController;
use App\Http\Controllers\Integration\V1\MetaController;
use App\Http\Controllers\Integration\V1\PaymentController;
use App\Http\Controllers\Integration\V1\ReadController;
use Illuminate\Support\Facades\Route;

/*
 * Integration API v1 for enterprise systems (ERP, BI, banks). Mounted at /api/integration/v1
 * by IntegrationServiceProvider; separate from the mobile API in routes/api.php.
 * Auth: Authorization: Bearer <api key>. Every query is limited to the key's company.
 */

Route::get('openapi.yaml', [MetaController::class, 'openapi'])->name('openapi');

Route::middleware(['integration.key', 'integration.idempotency'])->group(function () {
    Route::get('me', [MetaController::class, 'me'])->name('me');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('integration.scope:invoices:read')->name('invoices.index');
    Route::get('invoices/{id}', [InvoiceController::class, 'show'])->whereNumber('id')->middleware('integration.scope:invoices:read')->name('invoices.show');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('integration.scope:invoices:write')->name('invoices.store');

    Route::get('payments', [PaymentController::class, 'index'])->middleware('integration.scope:payments:read')->name('payments.index');
    Route::get('payments/{id}', [PaymentController::class, 'show'])->whereNumber('id')->middleware('integration.scope:payments:read')->name('payments.show');
    Route::post('payments', [PaymentController::class, 'store'])->middleware('integration.scope:payments:write')->name('payments.store');

    Route::get('customers', [ReadController::class, 'customers'])->middleware('integration.scope:customers:read')->name('customers.index');
    Route::get('customers/{id}', [ReadController::class, 'customer'])->whereNumber('id')->middleware('integration.scope:customers:read')->name('customers.show');

    Route::get('suppliers', [ReadController::class, 'suppliers'])->middleware('integration.scope:suppliers:read')->name('suppliers.index');
    Route::get('suppliers/{id}', [ReadController::class, 'supplier'])->whereNumber('id')->middleware('integration.scope:suppliers:read')->name('suppliers.show');

    Route::get('projects', [ReadController::class, 'projects'])->middleware('integration.scope:projects:read')->name('projects.index');
    Route::get('projects/{id}', [ReadController::class, 'project'])->whereNumber('id')->middleware('integration.scope:projects:read')->name('projects.show');

    Route::get('payment-certificates', [ReadController::class, 'certificates'])->middleware('integration.scope:certificates:read')->name('certificates.index');
    Route::get('payment-certificates/{id}', [ReadController::class, 'certificate'])->whereNumber('id')->middleware('integration.scope:certificates:read')->name('certificates.show');

    Route::get('journal-entries', [ReadController::class, 'journals'])->middleware('integration.scope:journals:read')->name('journals.index');
    Route::get('journal-entries/{id}', [ReadController::class, 'journal'])->whereNumber('id')->middleware('integration.scope:journals:read')->name('journals.show');

    Route::get('accounts', [ReadController::class, 'accounts'])->middleware('integration.scope:accounts:read')->name('accounts.index');

    Route::get('employees', [ReadController::class, 'employees'])->middleware('integration.scope:employees:read')->name('employees.index');
    Route::get('employees/{id}', [ReadController::class, 'employee'])->whereNumber('id')->middleware('integration.scope:employees:read')->name('employees.show');

    // Anything else under v1: a JSON 404 in the standard shape
    Route::any('{any}', fn () => \App\Support\Integration\ApiError::make(404, 'not_found', 'Unknown endpoint.'))->where('any', '.*')->name('fallback');
});
