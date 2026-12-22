<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\Facility;
use App\Models\Invoice;
use App\Models\PaymentCertificate;
use App\Models\PaymentCertificateItem;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\Subcontract;
use App\Models\VariationOrder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Commercial side of a contracting project: BOQ value, interim payment
 * certificates with retention, variation orders, subcontracts and the
 * schedule — and how they turn into invoices, accounting and profit.
 */
class ContractingService
{
    /** @deprecated the rate now comes from the company's tax rates (TaxService); kept for callers that still read it */
    public const VAT = 0.15;

    // ------------------------------------------------------------------ BOQ & contract value

    /** The quotation the project was created from, if any. */
    public function sourceQuote(Product $project): ?\App\Models\Quote
    {
        $id = data_get($project->additional_info, 'source_quote_id');

        return $id ? \App\Models\Quote::where('facility_id', $project->facility_id)->with('items')->find($id) : null;
    }

    /** Quotation lines become the bill of quantities (only when the BOQ is still empty). Returns lines added. */
    public function importQuoteItems(Product $project, \App\Models\Quote $quote): int
    {
        if (BoqItem::where('product_id', $project->id)->exists()) {
            return 0;
        }
        $units = [
            'm3' => ['م3', 'م³', 'متر مكعب', 'm3'], 'm2' => ['م2', 'م²', 'متر مربع', 'm2'], 'm' => ['م', 'م.ط', 'متر طولي', 'متر', 'm'],
            'ton' => ['طن', 'ton'], 'kg' => ['كجم', 'كغ', 'كيلو', 'kg'], 'day' => ['يوم', 'day'],
            'ls' => ['مقطوعية', 'مقطوع', 'lump sum', 'ls'], 'no' => ['عدد', 'حبة', 'قطعة', 'وحدة', 'no', 'pcs'],
        ];
        $unitOf = function (?string $u) use ($units) {
            $u = mb_strtolower(trim((string) $u));
            foreach ($units as $code => $names) {
                if (in_array($u, array_map('mb_strtolower', $names), true)) {
                    return $code;
                }
            }

            return 'ls';
        };
        $n = 0;
        foreach ($quote->items->sortBy('sort_order')->values() as $i => $line) {
            $item = BoqItem::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'code' => (string) ($i + 1),
                'unit' => $unitOf($line->unit),
                'quantity' => $line->quantity,
                'unit_rate' => $line->unit_price,
                'sort' => $i + 1,
            ]);
            $item->translations()->create(['locale' => app()->getLocale(), 'description' => $line->name]);
            $n++;
        }

        return $n;
    }

    public function boqSummary(Product $project): array
    {
        $items = BoqItem::where('product_id', $project->id)->with('variationOrder')->get();
        $original = $items->whereNull('variation_order_id')->sum(fn ($i) => $i->total);
        $approvedVo = VariationOrder::where('product_id', $project->id)->where('status', 'approved')->sum('amount');
        $pendingVo = VariationOrder::where('product_id', $project->id)->where('status', 'draft')->sum('amount');

        return [
            'original' => round((float) $original, 2),
            'approved_variations' => round((float) $approvedVo, 2),
            'pending_variations' => round((float) $pendingVo, 2),
            'revised' => round((float) $original + (float) $approvedVo, 2),
        ];
    }

    /** Quantity of a BOQ line already certified to the client (last approved/draft cumulative). */
    public function certifiedQty(BoqItem $item, ?int $exceptCertificateId = null): float
    {
        return (float) PaymentCertificateItem::where('boq_item_id', $item->id)
            ->whereHas('certificate', fn ($q) => $q->where('party', 'client')->where('kind', 'progress')
                ->when($exceptCertificateId, fn ($w) => $w->where('id', '!=', $exceptCertificateId)))
            ->max('cumulative_qty');
    }

    /**
     * Cumulative executed quantity per BOQ line from the approved daily site reports of the main contractor
     * (up to $to): [boq_item_id => qty]. The engineers already measured it on site, so the certificate starts from it.
     */
    public function dailyExecutedQty(Product $project, ?string $to = null): array
    {
        return \App\Models\DailyReportProgress::query()
            ->join('daily_reports as r', 'r.id', '=', 'daily_report_progress.daily_report_id')
            ->where('r.product_id', $project->id)->where('r.status', 'approved')->where('r.submitted_by_facility_id', 0)
            ->when($to, fn ($q) => $q->whereDate('r.report_date', '<=', $to))
            ->groupBy('daily_report_progress.boq_item_id')
            ->selectRaw('daily_report_progress.boq_item_id as item, SUM(daily_report_progress.quantity) as qty')
            ->pluck('qty', 'item')->map(fn ($q) => round((float) $q, 3))->all();
    }

    // ------------------------------------------------------------------ client certificates

    /**
     * Build a draft certificate to the client from cumulative executed quantities:
     * [boq_item_id => cumulative_qty]. This period = cumulative − already certified.
     */
    public function createClientCertificate(Product $project, ?Contract $contract, array $cumulative, float $retentionRate, ?string $from, ?string $to): PaymentCertificate
    {
        if (self::developmentProject($project->id)) {
            $retentionRate = 0; // completion certificate: nothing is held back from the company itself
        }

        return \App\Services\JournalService::batch(function () use ($project, $contract, $cumulative, $retentionRate, $from, $to) {
            $previousGross = (float) PaymentCertificate::where('product_id', $project->id)
                ->where('party', 'client')->where('kind', 'progress')->sum('gross_this');

            $cert = PaymentCertificate::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'party' => 'client',
                'contract_id' => $contract?->id,
                'kind' => 'progress',
                'number' => $this->nextNumber($project->id, 'client'),
                'period_from' => $from,
                'period_to' => $to,
                'previous_gross' => $previousGross,
                'retention_rate' => $retentionRate,
                'created_by' => Auth::id(),
            ]);

            $grossThis = 0;
            $items = BoqItem::where('product_id', $project->id)->effective()->whereIn('id', array_keys($cumulative))->get();
            foreach ($items as $item) {
                $cum = max(0, (float) $cumulative[$item->id]);
                $prev = $this->certifiedQty($item, $cert->id);
                $this_ = round(max(0, $cum - $prev), 3);
                if ($this_ <= 0) {
                    continue;
                }
                $amount = round($this_ * (float) $item->unit_rate, 2);
                $grossThis += $amount;
                PaymentCertificateItem::create([
                    'payment_certificate_id' => $cert->id,
                    'boq_item_id' => $item->id,
                    'previous_qty' => $prev,
                    'cumulative_qty' => max($cum, $prev),
                    'this_qty' => $this_,
                    'unit_rate' => $item->unit_rate,
                    'amount_this' => $amount,
                ]);
            }

            return $this->totals($cert, $grossThis);
        });
    }

    // ------------------------------------------------------------------ subcontractor certificates

    /** Subcontractor's certificate by cumulative % complete of his subcontract value. */
    public function createSubcontractCertificate(Subcontract $sub, float $cumulativePercent, ?string $from, ?string $to): PaymentCertificate
    {
        return \App\Services\JournalService::batch(function () use ($sub, $cumulativePercent, $from, $to) {
            $prev = PaymentCertificate::where('subcontract_id', $sub->id)->where('kind', 'progress');
            $previousGross = (float) (clone $prev)->sum('gross_this');
            $grossToDate = round((float) $sub->value * min(100, max(0, $cumulativePercent)) / 100, 2);

            $cert = PaymentCertificate::create([
                'facility_id' => $sub->facility_id,
                'product_id' => $sub->product_id,
                'party' => 'subcontractor',
                'subcontract_id' => $sub->id,
                'kind' => 'progress',
                'number' => $this->nextNumber($sub->product_id, 'subcontractor', $sub->id),
                'period_from' => $from,
                'period_to' => $to,
                'cumulative_percent' => $cumulativePercent,
                'previous_gross' => $previousGross,
                'retention_rate' => $sub->retention_rate,
                'created_by' => Auth::id(),
            ]);

            return $this->totals($cert, max(0, $grossToDate - $previousGross));
        });
    }

    // ------------------------------------------------------------------ retention release

    /** Held retention not yet released, for the client side or one subcontract. */
    public function retentionHeld(int $projectId, string $party, ?int $subcontractId = null): float
    {
        $q = fn () => PaymentCertificate::where('product_id', $projectId)->where('party', $party)
            ->when($subcontractId, fn ($w) => $w->where('subcontract_id', $subcontractId))
            ->where('status', 'approved');
        $held = (float) $q()->where('kind', 'progress')->sum('retention_amount');
        $released = (float) $q()->where('kind', 'retention_release')->sum('net_amount');

        return round(max(0, $held - $released), 2);
    }

    /** Release held retention: all of it, or a part (one step of the release schedule). */
    public function createRetentionRelease(Product $project, string $party, ?Contract $contract = null, ?Subcontract $sub = null, ?float $part = null): ?PaymentCertificate
    {
        $amount = $this->retentionHeld($project->id, $party, $sub?->id);
        if ($part !== null) {
            $amount = round(min($amount, $part), 2);
        }
        if ($amount <= 0) {
            return null;
        }

        return PaymentCertificate::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'party' => $party,
            'contract_id' => $contract?->id,
            'subcontract_id' => $sub?->id,
            'kind' => 'retention_release',
            'number' => $this->nextNumber($project->id, $party, $sub?->id),
            'gross_this' => $amount,
            'net_amount' => $amount,
            'created_by' => Auth::id(),
        ]);
    }

    // ------------------------------------------------------------------ approval → invoice + accounting

    /**
     * Approving a certificate issues its invoice: to the client (receivable,
     * revenue) or from the subcontractor (payable, project cost), +15% VAT.
     */
    public function approve(PaymentCertificate $cert): PaymentCertificate
    {
        abort_if($cert->status === 'approved', 422, __('المستخلص معتمد من قبل'));
        // On the company's own development project there is no client to bill: the certificate certifies progress
        if ($cert->party === 'client' && ($devProject = self::developmentProject($cert->product_id))) {
            return $this->approveCompletionCertificate($cert, $devProject);
        }
        // Re-read the advance to recover: it may have been invoiced (or another certificate approved) since the draft
        if ($cert->party === 'client' && $cert->kind === 'progress') {
            $this->totals($cert, (float) $cert->gross_this);
        }
        abort_if((float) $cert->net_amount <= 0, 422, __('لا يوجد مبلغ مستحق في هذا المستخلص'));

        return \App\Services\JournalService::batch(function () use ($cert) {
            if ($cert->party === 'subcontractor') {
                // Two reviews may have loaded the same draft before either transaction started.
                $current = PaymentCertificate::whereKey($cert->id)->lockForUpdate()->firstOrFail();
                abort_if($current->status === 'approved', 422, __('المستخلص معتمد من قبل'));
            }
            $amount = (float) $cert->net_amount;
            // VAT category of the contract (standard unless set otherwise); the rate comes from the company's tax rates
            $category = $cert->party === 'client' ? ($cert->contract?->tax_category ?: 'standard') : 'standard';
            $rate = TaxService::rateFor((int) $cert->facility_id, $category) / 100;
            $tax = round($amount * $rate, 2);
            $label = ($cert->kind === 'retention_release' ? 'RET' : 'IPC') . '-' . $cert->product_id . '-' . str_pad((string) $cert->number, 2, '0', STR_PAD_LEFT);
            // A certificate re-approved after its invoice was cancelled gets a revision suffix (IPC-16-01-R1):
            // the cancelled invoice keeps its number for the audit trail and the VAT history
            $taken = fn ($n) => Invoice::withTrashed()->where('facility_id', $cert->facility_id)
                ->whereIn('invoice_number', [$n, 'SUB-' . $n . '-' . $cert->subcontract_id])->exists();
            for ($rev = 1, $base = $label; $taken($label); $rev++) {
                $label = $base . '-R' . $rev;
            }

            if ($cert->party === 'client') {
                $invoice = Invoice::create(Invoice::buyerFromContract($cert->contract) + [
                    'contract_id' => $cert->contract_id,
                    'invoice_number' => $label,
                    'invoice_type' => $cert->kind === 'retention_release' ? 'retention' : 'progress_claim',
                    'amount' => $amount,
                    'tax_rate' => $rate,
                    'tax_category' => $category,
                    'tax_amount' => $tax,
                    'net_amount' => $amount + $tax,
                    'remaining_amount' => $amount + $tax,
                    'paid_amount' => 0,
                    'due_date' => now()->addDays(30),
                    'status' => 'sent',
                    'facility_id' => $cert->facility_id,
                    'created_by' => Auth::id(),
                    'notes' => ($cert->kind === 'retention_release' ? __('إفراج عن الضمان المحتجز') : __('مستخلص رقم')) . ' ' . $cert->number,
                ]);
                $invoice->createAccountingEntries();
                if ($cert->kind === 'progress' && (float) $cert->retention_amount > 0) {
                    ChartOfAccount::ensure($cert->facility_id, '1310', 'ضمان محتجز لدى العملاء', 'Retention receivable', 'asset', 'current_asset', 'debit');
                    AccountingEntry::postToAccount('1310', 'debit', $cert->retention_amount, __('ضمان محتجز') . " — {$label}", $cert->facility_id, 'payment_certificate', $cert->id, $cert->contract_id);
                    AccountingEntry::postToAccount(\App\Support\ContractingLedger::code($cert->facility_id, 'revenue'), 'credit', $cert->retention_amount, __('إيراد الضمان المحتجز') . " — {$label}", $cert->facility_id, 'payment_certificate', $cert->id, $cert->contract_id);
                }
                // The advance recovered by this certificate is now earned: advances from clients → revenue
                if ($cert->kind === 'progress' && (float) $cert->advance_recovery > 0) {
                    AccountingEntry::postToAccount(\App\Support\ContractingLedger::advanceAccount($cert->facility_id), 'debit', $cert->advance_recovery, __('استرداد دفعة مقدمة') . " — {$label}", $cert->facility_id, 'payment_certificate', $cert->id, $cert->contract_id);
                    AccountingEntry::postToAccount(\App\Support\ContractingLedger::code($cert->facility_id, 'revenue'), 'credit', $cert->advance_recovery, __('إيراد مقابل الدفعة المقدمة المستردة') . " — {$label}", $cert->facility_id, 'payment_certificate', $cert->id, $cert->contract_id);
                }
            } else {
                $invoiceId = DB::table('invoices')->insertGetId([
                    'invoice_number' => 'SUB-' . $label . '-' . $cert->subcontract_id,
                    'invoice_type' => 'purchase',
                    'amount' => $amount,
                    'tax_rate' => $rate,
                    'tax_category' => $category,
                    'tax_amount' => $tax,
                    'net_amount' => $amount + $tax,
                    'remaining_amount' => $amount + $tax,
                    'paid_amount' => 0,
                    'due_date' => now()->addDays(30),
                    'status' => 'sent',
                    'facility_id' => $cert->facility_id,
                    'created_by' => Auth::id(),
                    'notes' => __('مستخلص مقاول باطن') . ' ' . $cert->number,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                \App\Support\AuditTrail::event((int) $cert->facility_id, \App\Models\Invoice::class, $invoiceId, 'created', null, ['invoice_number' => 'SUB-' . $label . '-' . $cert->subcontract_id, 'invoice_type' => 'purchase', 'net_amount' => $amount + $tax]);
                // The invoice postings resolve their project via this link. Set it inside the
                // journal transaction before the first line, including when no retention is held.
                $cert->update(['invoice_id' => $invoiceId]);
                $subRetention = '2120';
                ChartOfAccount::ensure($cert->facility_id, $subRetention, 'ضمان محتجز لمقاولي الباطن', 'Retention payable to subcontractors', 'liability', 'current_liability', 'credit');
                // Releasing a subcontractor's retention settles the retention payable; progress bills are project cost
                AccountingEntry::postToAccount($cert->kind === 'retention_release' ? $subRetention : \App\Support\ContractingLedger::code($cert->facility_id, 'subcontract'), 'debit', $amount, ($cert->kind === 'retention_release' ? __('إفراج ضمان مقاول باطن') : __('تكلفة مقاول باطن')) . " — {$label}", $cert->facility_id, 'invoice', $invoiceId);
                if ($cert->kind === 'progress' && (float) $cert->retention_amount > 0) {
                    AccountingEntry::postToAccount(\App\Support\ContractingLedger::code($cert->facility_id, 'subcontract'), 'debit', $cert->retention_amount, __('تكلفة مقاول باطن (ضمان محتجز)') . " — {$label}", $cert->facility_id, 'payment_certificate', $cert->id);
                    AccountingEntry::postToAccount($subRetention, 'credit', $cert->retention_amount, __('ضمان محتجز لمقاول باطن') . " — {$label}", $cert->facility_id, 'payment_certificate', $cert->id);
                }
                if ($tax > 0) {
                    AccountingEntry::postToAccount('1140', 'debit', $tax, __('ضريبة مدخلات') . " — {$label}", $cert->facility_id, 'invoice', $invoiceId);
                }
                AccountingEntry::postToAccount('2100', 'credit', $amount + $tax, __('ذمة مقاول باطن') . " — {$label}", $cert->facility_id, 'invoice', $invoiceId);
                $invoice = Invoice::find($invoiceId);
            }

            $cert->update(['status' => 'approved', 'approved_at' => now(), 'invoice_id' => $invoice?->id]);

            return $cert->fresh();
        });
    }

    /** The development project registered on this project (the company builds it for itself), if any. */
    public static function developmentProject(?int $productId): ?\App\Models\ReProject
    {
        return $productId ? \App\Models\ReProject::where('product_id', $productId)->first() : null;
    }

    /**
     * Completion certificate of an in-house development project: no invoice, no revenue, no retention. The certified
     * cumulative value over the revised BOQ becomes the project's certified completion (escrow withdrawals) and, while
     * the project is being built, drives over-time revenue of the units already sold (IFRS 15.35(c)).
     */
    private function approveCompletionCertificate(PaymentCertificate $cert, \App\Models\ReProject $devProject): PaymentCertificate
    {
        abort_if($cert->kind !== 'progress', 422, __('مشروع تطوير للشركة نفسها: لا يوجد ضمان محتجز لعميل للإفراج عنه'));
        $revised = (float) $this->boqSummary(Product::findOrFail($cert->product_id))['revised'];
        abort_if($revised <= 0, 422, __('جدول الكميات فارغ؛ لا تحسب نسبة الإنجاز بدونه'));
        $percent = round(min(100, (float) $cert->gross_to_date / $revised * 100), 2);

        return DB::transaction(function () use ($cert, $devProject, $percent) {
            $cert->update([
                'status' => 'approved', 'approved_at' => now(), 'cumulative_percent' => $percent,
                'retention_amount' => 0, 'advance_recovery' => 0, 'net_amount' => $cert->gross_this,
            ]);
            if ($percent > (float) $devProject->certified_percent) {
                $devProject->update(['certified_percent' => $percent]);
                // Buyers' stage payments tied to this progress fall due now
                app(\App\Services\RealEstateService::class)->stageReached($devProject->refresh(), now());
            }
            if ($devProject->status !== 'completed' && $percent > (float) $devProject->completion_percent) {
                app(\App\Services\RealEstateService::class)->recognizeProgress($devProject->refresh(), now()->toDateString(), $percent);
            }

            return $cert->fresh();
        });
    }

    // ------------------------------------------------------------------ variation orders

    public function approveVariation(VariationOrder $vo): VariationOrder
    {
        $vo->recalc();
        // An omission can't take the contract below what has already been certified to the client
        if ((float) $vo->amount < 0) {
            $revisedAfter = $this->boqSummary(Product::findOrFail($vo->product_id))['revised'] + (float) $vo->amount;
            $certified = (float) PaymentCertificate::where('product_id', $vo->product_id)->where('party', 'client')
                ->where('kind', 'progress')->where('status', 'approved')->sum('gross_this');
            abort_if($revisedAfter + 0.004 < $certified, 422, __('أمر التغيير ينزل قيمة العقد') . ' (' . number_format($revisedAfter, 2) . ') '
                . __('تحت ما اعتمد في المستخلصات') . ' (' . number_format($certified, 2) . '). ' . __('ألغ فاتورة المستخلص الزائد أولا.'));
        }
        $vo->update(['status' => 'approved', 'approved_at' => now()]);

        return $vo;
    }

    // ------------------------------------------------------------------ schedule

    /** Weighted actual vs planned progress of the project schedule. */
    public function scheduleSummary(Product $project): array
    {
        $phases = ProjectPhase::where('product_id', $project->id)->get();
        $w = max(1, $phases->sum('weight'));

        $actual = $phases->isEmpty() ? null : (int) round($phases->sum(fn ($p) => $p->progress * $p->weight) / $w);
        $planned = $phases->isEmpty() ? null : (int) round($phases->sum(fn ($p) => $p->planned_progress * $p->weight) / $w);

        return [
            'actual' => $actual,
            'planned' => $planned,
            'late' => $actual !== null && $planned - $actual >= 10,
            'late_phases' => $phases->filter->is_late->count(),
            'end_date' => $phases->max('end_date'),
        ];
    }

    // ------------------------------------------------------------------ helpers

    private function totals(PaymentCertificate $cert, float $grossThis): PaymentCertificate
    {
        $retention = round($grossThis * (float) $cert->retention_rate / 100, 2);
        $cert->forceFill([
            'gross_this' => round($grossThis, 2),
            'gross_to_date' => round((float) $cert->previous_gross + $grossThis, 2),
            'retention_amount' => $retention,
        ]);
        $advance = $this->advanceRecoveryFor($cert);
        $cert->update([
            'advance_recovery' => $advance,
            'net_amount' => round($grossThis - $retention - $advance, 2),
        ]);

        return $cert;
    }

    // ------------------------------------------------------------------ advance payment (الدفعة المقدمة)

    /** Agreed advance of an execution contract (0 when the contract has none). */
    public function advanceAgreed(Contract $contract): float
    {
        // Recovered from certificates only; a contract on a fixed instalment plan already bills the rest without it
        return $contract->contract_type === 'execution' && blank($contract->payment_frequency) ? round((float) $contract->deposit_amount, 2) : 0.0;
    }

    /** % of each certificate's gross that recovers the advance: as agreed, else the advance's share of the contract. */
    public function advanceRecoveryRate(Contract $contract): float
    {
        if ((float) $contract->advance_recovery_rate > 0) {
            return (float) $contract->advance_recovery_rate;
        }
        if ((float) $contract->advance_rate > 0) {
            return (float) $contract->advance_rate;
        }
        $total = (float) $contract->total_amount;

        return $total > 0 ? round($this->advanceAgreed($contract) / $total * 100, 4) : 0.0;
    }

    /**
     * Where the advance of a contract stands: agreed, invoiced to the client (issued, before VAT),
     * recovered by approved certificates, held in draft certificates, and still to recover.
     */
    public function advanceStatus(Contract $contract): array
    {
        $dp = Invoice::where('contract_id', $contract->id)->where('invoice_type', 'down_payment');
        $invoiced = (float) (clone $dp)->whereNotIn('status', ['draft', 'cancelled'])->get()->sum(fn ($i) => $i->netOfTax());
        $draft = (clone $dp)->where('status', 'draft')->latest('id')->first();
        $certs = PaymentCertificate::where('contract_id', $contract->id)->where('party', 'client')->where('kind', 'progress');
        $recovered = (float) (clone $certs)->where('status', 'approved')->sum('advance_recovery');
        $pending = (float) (clone $certs)->where('status', 'draft')->sum('advance_recovery');
        $paid = (float) (clone $dp)->whereNotIn('status', ['draft', 'cancelled'])->sum('paid_amount');

        return [
            'agreed' => $this->advanceAgreed($contract),
            'invoiced' => round($invoiced, 2),
            'paid' => round($paid, 2),
            'draft_invoice' => $draft,
            'recovered' => round($recovered, 2),
            'pending' => round($pending, 2),
            'outstanding' => round(max(0, $invoiced - $recovered), 2),
            'rate' => $this->advanceRecoveryRate($contract),
        ];
    }

    /**
     * Advance to deduct from a client progress certificate: its gross × the recovery rate, never more
     * than what is still unrecovered (other drafts included) or than what the certificate leaves after
     * retention; the certificate that completes the contract value recovers whatever is left.
     */
    public function advanceRecoveryFor(PaymentCertificate $cert): float
    {
        if ($cert->party !== 'client' || $cert->kind !== 'progress' || !$cert->contract_id) {
            return 0.0;
        }
        $contract = Contract::find($cert->contract_id);
        if (!$contract || $this->advanceAgreed($contract) <= 0) {
            return 0.0;
        }
        $status = $this->advanceStatus($contract);
        $others = (float) PaymentCertificate::where('contract_id', $contract->id)->where('party', 'client')->where('kind', 'progress')
            ->where('id', '!=', $cert->id)->sum('advance_recovery');
        $left = max(0, $status['invoiced'] - $others);
        if ($left <= 0) {
            return 0.0;
        }

        $gross = (float) $cert->gross_this;
        $amount = round($gross * $status['rate'] / 100, 2);
        $revised = $this->boqSummary(Product::findOrFail($cert->product_id))['revised'] ?: (float) $contract->total_amount;
        if ($revised > 0 && (float) $cert->gross_to_date >= $revised - 0.01) {
            $amount = $left;
        }

        return round(max(0, min($amount, $left, $gross - (float) $cert->retention_amount)), 2);
    }

    /**
     * Issue the advance-payment invoice of a contract (+VAT, due on receipt under ZATCA rules):
     * the existing draft if there is one, else a new one for the part not yet invoiced.
     */
    public function issueAdvanceInvoice(Contract $contract): Invoice
    {
        $status = $this->advanceStatus($contract);
        abort_if($status['agreed'] <= 0, 422, __('لا توجد في العقد دفعة مقدمة متفق عليها'));

        return \App\Services\JournalService::batch(function () use ($contract, $status) {
            $amount = round($status['agreed'] - $status['invoiced'], 2);
            abort_if($amount <= 0.004, 422, __('الدفعة المقدمة صدرت فاتورتها من قبل'));
            $category = $contract->tax_category ?: 'standard';
            $rate = TaxService::rateFor((int) $contract->facility_id, $category) / 100;
            $tax = round($amount * $rate, 2);
            $values = ['amount' => $amount, 'tax_rate' => $rate, 'tax_category' => $category, 'tax_amount' => $tax, 'net_amount' => $amount + $tax,
                'remaining_amount' => $amount + $tax, 'paid_amount' => 0, 'due_date' => now()->addDays(7)];

            $invoice = $status['draft_invoice'];
            if ($invoice) {
                $invoice->update($values);
            } else {
                $invoice = Invoice::create($values + Invoice::buyerFromContract($contract) + [
                    'contract_id' => $contract->id,
                    'invoice_type' => 'down_payment',
                    'status' => 'draft',
                    'facility_id' => $contract->facility_id,
                    'created_by' => Auth::id(),
                    'notes' => __('دفعة مقدمة على العقد') . ' ' . $contract->contract_number,
                ]);
            }
            // draft → sent posts it: receivable / advances from clients / output VAT
            $invoice->update(['status' => 'sent']);

            return $invoice->fresh();
        });
    }

    /** Keep the draft advance invoice in step with the contract terms (after the contract is edited). */
    public function syncAdvanceDraft(Contract $contract): void
    {
        $status = $this->advanceStatus($contract);
        $amount = round($status['agreed'] - $status['invoiced'], 2);
        $draft = $status['draft_invoice'];
        if ($draft && $amount <= 0.004) {
            $draft->update(['status' => 'cancelled']);
        } elseif ($draft) {
            $tax = round($amount * self::VAT, 2);
            $draft->update(['amount' => $amount, 'tax_rate' => self::VAT, 'tax_amount' => $tax, 'net_amount' => $amount + $tax, 'remaining_amount' => $amount + $tax]);
        }
    }

    private function nextNumber(int $projectId, string $party, ?int $subcontractId = null): int
    {
        return (int) PaymentCertificate::where('product_id', $projectId)->where('party', $party)
            ->when($subcontractId, fn ($q) => $q->where('subcontract_id', $subcontractId))
            ->max('number') + 1;
    }
}
