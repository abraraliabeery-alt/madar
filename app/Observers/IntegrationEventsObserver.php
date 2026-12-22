<?php

namespace App\Observers;

use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCertificate;
use App\Models\PurchaseOrder;
use App\Support\Integration\Webhooks;
use Illuminate\Database\Eloquent\Model;

/**
 * Maps model events to webhook events. Read-only: it never changes the model,
 * so the existing saving/posting behaviour is untouched.
 */
class IntegrationEventsObserver
{
    public function created(Model $model): void
    {
        match (true) {
            $model instanceof Invoice => $model->invoice_type !== 'purchase' ? Webhooks::dispatch('invoice.created', $model) : null,
            $model instanceof Payment => Webhooks::dispatch('payment.created', $model),
            $model instanceof PurchaseOrder => Webhooks::dispatch('purchase_order.created', $model),
            $model instanceof Employee => Webhooks::dispatch('employee.created', $model),
            $model instanceof PaymentCertificate => $model->status === 'approved' ? Webhooks::dispatch('payment_certificate.approved', $model) : null,
            default => null,
        };
    }

    public function updated(Model $model): void
    {
        if (!$model->wasChanged('status')) {
            return;
        }

        if ($model instanceof Invoice && $model->invoice_type !== 'purchase') {
            if ($model->status === 'paid') {
                Webhooks::dispatch('invoice.paid', $model);
            } elseif ($model->status === 'cancelled') {
                // Draft cancelled through a normal update (issued invoices go through Invoice::cancel → InvoiceCancelled)
                Webhooks::dispatch('invoice.cancelled', $model);
            }
        } elseif ($model instanceof PaymentCertificate && $model->status === 'approved') {
            Webhooks::dispatch('payment_certificate.approved', $model);
        }
    }
}
