<?php

namespace App\Events;

use App\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired after an issued invoice is cancelled with a credit note (Invoice::cancel()). */
class InvoiceCancelled
{
    use Dispatchable;

    public function __construct(public Invoice $invoice, public ?string $reason = null)
    {
    }
}
