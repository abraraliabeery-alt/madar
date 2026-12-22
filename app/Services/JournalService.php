<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Central posting helper (محرك الترحيل).
 *
 * record() opens a journal header, runs the posting code (every AccountingEntry created inside
 * joins that header), then refuses to commit unless total debit = total credit.
 * Lines created outside record() still get a header (grouped by source document and date) so the
 * ledger never has orphan lines; the integrity report lists any of those that don't balance.
 */
class JournalService
{
    /** Open postings, innermost last: an explicit journal (record) or a batch whose headers open on the first line. */
    private static array $stack = [];

    public const TOLERANCE = 0.01;

    public static function current(?int $facilityId = null): ?JournalEntry
    {
        for ($i = count(self::$stack) - 1; $i >= 0; $i--) {
            $ctx = self::$stack[$i];
            if ($ctx->journal) {
                if ($facilityId === null || (int) $ctx->journal->facility_id === (int) $facilityId) {
                    return $ctx->journal;
                }
                continue;
            }
            // The innermost batch owns new lines: its journal for the company, or none yet
            return $facilityId !== null ? ($ctx->headers[$facilityId] ?? null) : null;
        }

        return null;
    }

    private static function push(?JournalEntry $journal, array $options = []): object
    {
        $ctx = (object) ['journal' => $journal, 'headers' => [], 'options' => $options];
        self::$stack[] = $ctx;

        return $ctx;
    }

    private static function pop(object $ctx): void
    {
        $i = array_search($ctx, self::$stack, true);
        if ($i !== false) {
            array_splice(self::$stack, $i, 1);
        }
    }

    /**
     * Run posting code as one business transaction: every line it creates joins one journal per
     * company (opened by the first line, with that line's document as reference), and each journal
     * must balance before anything commits. Drop-in for DB::transaction around postings.
     */
    public static function batch(callable $post, array $options = [])
    {
        // join: part of a larger operation (e.g. one side of a reversal) — its lines go to the caller's journal
        if (!empty($options['join']) && self::$stack) {
            return DB::transaction(fn () => $post());
        }

        return DB::transaction(function () use ($post, $options) {
            $ctx = self::push(null, $options);
            try {
                $result = $post();
            } finally {
                self::pop($ctx);
            }
            foreach ($ctx->headers as $header) {
                self::finalize($header);
            }

            return $result;
        });
    }

    /**
     * Run $post inside one balanced journal. Options: date, source, cost_center_id, created_by.
     *
     * @template T
     * @param callable(JournalEntry): T $post
     * @return T
     */
    public static function record(int $facilityId, ?string $description, ?string $referenceType, $referenceId, callable $post, array $options = [])
    {
        return DB::transaction(function () use ($facilityId, $description, $referenceType, $referenceId, $post, $options) {
            $journal = JournalEntry::create([
                'facility_id' => $facilityId,
                'entry_date' => Carbon::parse($options['date'] ?? today())->toDateString(),
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'source' => $options['source'] ?? 'system',
                'status' => 'posted',
                'cost_center_id' => $options['cost_center_id'] ?? null,
                'created_by' => $options['created_by'] ?? Auth::id(),
            ]);
            $ctx = self::push($journal);
            try {
                $result = $post($journal);
            } finally {
                self::pop($ctx);
            }
            self::finalize($journal);

            return $result;
        });
    }

    /**
     * Post explicit lines as one balanced journal. Each line: account_id|account_code, debit, credit,
     * cost_center_id?, description?, contract_id?. Returns the journal.
     */
    public static function postLines(int $facilityId, $date, ?string $description, array $lines, array $options = []): JournalEntry
    {
        $lines = self::normalizeLines($facilityId, $lines);
        self::assertBalanced($lines);
        $date = Carbon::parse($date)->toDateString();

        return self::record($facilityId, $description, $options['reference_type'] ?? null, $options['reference_id'] ?? null, function (JournalEntry $journal) use ($lines, $facilityId, $date, $description, $options) {
            foreach ($lines as $l) {
                $side = $l['debit'] > 0 ? 'debit' : 'credit';
                $amount = $l['debit'] > 0 ? $l['debit'] : $l['credit'];
                AccountingEntry::create([
                    'journal_entry_id' => $journal->id,
                    'entry_type' => $side,
                    'account_id' => $l['account']->id,
                    'account_type' => $l['account']->account_type,
                    'amount' => $amount,
                    'description' => ($l['description'] ?? null) ?: $description,
                    'reference_type' => $options['reference_type'] ?? null,
                    'reference_id' => $options['reference_id'] ?? null,
                    'contract_id' => $l['contract_id'] ?? null,
                    'facility_id' => $facilityId,
                    'cost_center_id' => $l['cost_center_id'] ?? ($options['cost_center_id'] ?? null),
                    'period_id' => $options['period_id'] ?? null,
                    'created_by' => $options['created_by'] ?? Auth::id(),
                    'entry_date' => $date,
                ]);
                $l['account']->updateBalance($amount, $side);
            }

            return $journal;
        }, $options + ['date' => $date]);
    }

    /** Resolve accounts (must belong to the company) and amounts; drops empty lines. */
    public static function normalizeLines(int $facilityId, array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $debit = round((float) ($l['debit'] ?? 0), 2);
            $credit = round((float) ($l['credit'] ?? 0), 2);
            if ($debit < 0 || $credit < 0) {
                throw new \DomainException(__('المبالغ في سطور القيد لا تكون سالبة'));
            }
            if ($debit == 0 && $credit == 0) {
                continue;
            }
            if ($debit > 0 && $credit > 0) {
                throw new \DomainException(__('السطر الواحد يكون مدينا أو دائنا، ليس الاثنين'));
            }
            $account = !empty($l['account']) && $l['account'] instanceof ChartOfAccount ? $l['account']
                : (!empty($l['account_id'])
                    ? ChartOfAccount::where('facility_id', $facilityId)->whereKey($l['account_id'])->first()
                    : ChartOfAccount::forCode((int) ($facilityId), $l['account_code'] ?? ''));
            if (!$account || (int) $account->facility_id !== $facilityId) {
                throw new \DomainException(__('حساب غير موجود في دليل حسابات المنشأة') . (isset($l['account_code']) ? ' (' . $l['account_code'] . ')' : ''));
            }
            $out[] = ['account' => $account, 'debit' => $debit, 'credit' => $credit] + array_intersect_key($l, array_flip(['cost_center_id', 'description', 'contract_id']));
        }
        if (count($out) < 2) {
            throw new \DomainException(__('القيد يحتاج سطرين على الأقل'));
        }

        return $out;
    }

    public static function assertBalanced(array $lines): void
    {
        $d = round(array_sum(array_column($lines, 'debit')), 2);
        $c = round(array_sum(array_column($lines, 'credit')), 2);
        if (abs($d - $c) >= self::TOLERANCE) {
            throw new \DomainException(__('القيد غير متوازن') . ': ' . __('مدين') . ' ' . number_format($d, 2) . ' ≠ ' . __('دائن') . ' ' . number_format($c, 2));
        }
    }

    /** Totals, balance guard and the gap-free number. An empty journal is dropped (it uses no number). */
    private static function finalize(JournalEntry $journal): void
    {
        $sums = AccountingEntry::where('journal_entry_id', $journal->id)
            ->selectRaw("COUNT(*) AS n, MIN(entry_date) AS first_date,
                COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END), 0) AS d,
                COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS c")
            ->first();
        if ((int) $sums->n === 0) {
            $journal->deleteQuietly();

            return;
        }
        $d = round((float) $sums->d, 2);
        $c = round((float) $sums->c, 2);
        if (abs($d - $c) >= self::TOLERANCE) {
            throw new \DomainException(__('القيد غير متوازن') . ' — ' . ($journal->description ?: $journal->reference_type) . ': ' . __('مدين') . ' ' . number_format($d, 2) . ' ≠ ' . __('دائن') . ' ' . number_format($c, 2));
        }
        $date = Carbon::parse($sums->first_date ?? $journal->entry_date);
        $journal->forceFill(['entry_date' => $date->toDateString(), 'total_debit' => $d, 'total_credit' => $c]);
        self::assignNumber($journal);
        $journal->posted_at = now();
        $journal->save();
    }

    /** Next number from the company/year sequence, taken under a row lock (rolled back with the posting). */
    public static function assignNumber(JournalEntry $journal): void
    {
        if ($journal->number) {
            return;
        }
        $year = (int) Carbon::parse($journal->entry_date)->year;
        DB::table('journal_sequences')->insertOrIgnore([
            'facility_id' => $journal->facility_id, 'year' => $year, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = DB::table('journal_sequences')->where('facility_id', $journal->facility_id)->where('year', $year)->lockForUpdate()->first();
        $next = (int) $row->last_number + 1;
        DB::table('journal_sequences')->where('id', $row->id)->update(['last_number' => $next, 'updated_at' => now()]);
        $journal->forceFill([
            'year' => $year,
            'seq' => $next,
            'number' => 'JV-' . $year . '-' . str_pad((string) $next, 6, '0', STR_PAD_LEFT),
        ]);
    }

    /**
     * Header for a line created outside record(): lines of the same document and date share one.
     * Used from AccountingEntry::creating.
     */
    public static function headerFor(AccountingEntry $entry): JournalEntry
    {
        $fid = (int) $entry->facility_id;
        if ($open = self::current($fid)) {
            return $open;
        }
        // Innermost open batch: its journal for this company opens with this line
        for ($i = count(self::$stack) - 1; $i >= 0; $i--) {
            $ctx = self::$stack[$i];
            if ($ctx->journal === null) {
                return $ctx->headers[$fid] = JournalEntry::create([
                    'facility_id' => $fid,
                    'entry_date' => Carbon::parse($entry->entry_date ?? today())->toDateString(),
                    'description' => $ctx->options['description'] ?? $entry->description,
                    'reference_type' => $ctx->options['reference_type'] ?? $entry->reference_type,
                    'reference_id' => $ctx->options['reference_id'] ?? $entry->reference_id,
                    'source' => $ctx->options['source'] ?? 'system',
                    'status' => 'posted',
                    'created_by' => $entry->created_by ?? Auth::id(),
                ]);
            }
        }
        $date = Carbon::parse($entry->entry_date ?? today())->toDateString();
        $q = JournalEntry::where('facility_id', $entry->facility_id)->where('source', 'auto')
            ->where('status', 'posted')->whereDate('entry_date', $date);
        $entry->reference_type === null ? $q->whereNull('reference_type') : $q->where('reference_type', $entry->reference_type);
        $entry->reference_id === null ? $q->whereNull('reference_id') : $q->where('reference_id', $entry->reference_id);
        if ($entry->reference_type === null && $entry->reference_id === null) {
            $q->where('description', $entry->description);
        }
        if ($header = $q->first()) {
            return $header;
        }
        $header = new JournalEntry([
            'facility_id' => $entry->facility_id,
            'entry_date' => $date,
            'description' => $entry->description,
            'reference_type' => $entry->reference_type,
            'reference_id' => $entry->reference_id,
            'source' => 'auto',
            'status' => 'posted',
            'created_by' => $entry->created_by ?? Auth::id(),
            'posted_at' => now(),
        ]);
        self::assignNumber($header);
        $header->save();

        return $header;
    }

    /** Keep an auto header's totals in step with its lines (AccountingEntry::created). */
    public static function touchTotals(int $journalId): void
    {
        $journal = JournalEntry::find($journalId);
        if (!$journal || $journal->source !== 'auto') {
            return;
        }
        $sums = AccountingEntry::where('journal_entry_id', $journalId)
            ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END), 0) AS d,
                COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS c")->first();
        $journal->forceFill(['total_debit' => round((float) $sums->d, 2), 'total_credit' => round((float) $sums->c, 2)])->saveQuietly();
    }

    // ================================================================= manual journals

    /** Save a manual journal as a draft (lines not in the ledger yet). */
    public static function saveDraft(int $facilityId, array $data, ?JournalEntry $draft = null): JournalEntry
    {
        $lines = self::normalizeLines($facilityId, $data['lines'] ?? []);
        $payload = [
            'facility_id' => $facilityId,
            'entry_date' => Carbon::parse($data['entry_date'])->toDateString(),
            'description' => $data['description'] ?? null,
            'source' => 'manual',
            'status' => 'draft',
            'cost_center_id' => $data['cost_center_id'] ?? null,
            'reference_type' => 'manual',
            'total_debit' => round(array_sum(array_column($lines, 'debit')), 2),
            'total_credit' => round(array_sum(array_column($lines, 'credit')), 2),
            'draft_lines' => array_map(fn ($l) => [
                'account_id' => $l['account']->id, 'debit' => $l['debit'], 'credit' => $l['credit'],
                'cost_center_id' => $l['cost_center_id'] ?? null, 'description' => $l['description'] ?? null,
            ], $lines),
            'created_by' => Auth::id(),
        ];
        if ($draft) {
            abort_if($draft->status !== 'draft', 422, __('القيد مرحل ولا يعدل'));
            $draft->update($payload);

            return $draft;
        }

        return JournalEntry::create($payload);
    }

    /** Post a draft: balance check, then the lines enter the ledger under the draft's own header. */
    public static function postDraft(JournalEntry $draft): JournalEntry
    {
        return DB::transaction(function () use ($draft) {
            $draft = JournalEntry::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if ($draft->status !== 'draft') {
                throw new \DomainException(__('القيد مرحل من قبل'));
            }
            $lines = self::normalizeLines((int) $draft->facility_id, $draft->draft_lines ?? []);
            self::assertBalanced($lines);
            $ctx = self::push($draft);
            try {
                foreach ($lines as $l) {
                    $side = $l['debit'] > 0 ? 'debit' : 'credit';
                    $amount = $l['debit'] > 0 ? $l['debit'] : $l['credit'];
                    AccountingEntry::create([
                        'journal_entry_id' => $draft->id,
                        'entry_type' => $side,
                        'account_id' => $l['account']->id,
                        'account_type' => $l['account']->account_type,
                        'amount' => $amount,
                        'description' => ($l['description'] ?? null) ?: $draft->description,
                        'reference_type' => 'manual',
                        'reference_id' => $draft->id,
                        'facility_id' => $draft->facility_id,
                        'cost_center_id' => ($l['cost_center_id'] ?? null) ?: $draft->cost_center_id,
                        'created_by' => Auth::id() ?? $draft->created_by,
                        'entry_date' => $draft->entry_date->toDateString(),
                    ]);
                    $l['account']->updateBalance($amount, $side);
                }
            } finally {
                self::pop($ctx);
            }
            $draft->forceFill(['status' => 'posted', 'reference_id' => $draft->id, 'draft_lines' => null]);
            self::finalize($draft);

            return $draft->fresh();
        });
    }

    /** Reverse a whole journal with a mirror journal dated $date (default today). */
    public static function reverse(JournalEntry $journal, ?string $reason = null, $date = null): JournalEntry
    {
        return DB::transaction(function () use ($journal, $reason, $date) {
            $journal = JournalEntry::whereKey($journal->id)->lockForUpdate()->firstOrFail();
            if ($journal->status !== 'posted') {
                throw new \DomainException(__('يمكن عكس القيود المرحلة فقط'));
            }
            $label = __('عكس القيد') . ' ' . $journal->number . ($reason ? ' — ' . $reason : '');
            $lines = $journal->lines()->with('account')->get();
            $reversal = self::record((int) $journal->facility_id, $label, 'journal_reversal', $journal->id, function (JournalEntry $rev) use ($lines, $label, $reason) {
                foreach ($lines as $e) {
                    $side = $e->entry_type === 'debit' ? 'credit' : 'debit';
                    AccountingEntry::create([
                        'journal_entry_id' => $rev->id,
                        'entry_type' => $side,
                        'account_id' => $e->account_id,
                        'account_type' => $e->account_type,
                        'amount' => $e->amount,
                        'description' => $label . ' — ' . $e->description,
                        'reference_type' => 'journal_reversal',
                        'reference_id' => $e->journal_entry_id,
                        'contract_id' => $e->contract_id,
                        'facility_id' => $e->facility_id,
                        'cost_center_id' => $e->cost_center_id,
                        'entry_date' => $rev->entry_date->toDateString(),
                    ]);
                    $e->account?->updateBalance($e->amount, $side);
                    $e->forceFill(['is_reversed' => true, 'reversed_by' => Auth::id(), 'reversed_at' => now(), 'reversal_reason' => $reason])->saveQuietly();
                }

                return $rev;
            }, ['date' => $date ?? today(), 'source' => $journal->source === 'manual' ? 'manual' : 'system']);
            $reversal->update(['reversal_of_id' => $journal->id]);
            $journal->update(['status' => 'reversed', 'reversed_by_id' => $reversal->id]);

            return $reversal;
        });
    }

    // ================================================================= integrity

    /**
     * Ledger integrity: journals whose lines don't balance, lines without an account,
     * and the total debit/credit of the whole ledger.
     */
    public static function integrity(int $facilityId): array
    {
        $unbalanced = DB::table('accounting_entries')->where('facility_id', $facilityId)
            ->selectRaw("journal_entry_id,
                SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END) AS d,
                SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END) AS c,
                COUNT(*) AS n, MIN(entry_date) AS entry_date")
            ->groupBy('journal_entry_id')
            ->havingRaw("ABS(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END) - SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END)) >= 0.01")
            ->get();
        $headers = JournalEntry::whereIn('id', $unbalanced->pluck('journal_entry_id')->filter())->get()->keyBy('id');
        $rows = $unbalanced->map(fn ($r) => (object) [
            'journal' => $headers->get($r->journal_entry_id),
            'journal_entry_id' => $r->journal_entry_id,
            'debit' => round((float) $r->d, 2),
            'credit' => round((float) $r->c, 2),
            'difference' => round((float) $r->d - (float) $r->c, 2),
            'lines' => (int) $r->n,
            'entry_date' => $r->entry_date,
        ])->sortBy('entry_date')->values();

        $totals = DB::table('accounting_entries')->where('facility_id', $facilityId)
            ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END), 0) AS d,
                COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS c")->first();

        return [
            'unbalanced' => $rows,
            'without_account' => DB::table('accounting_entries')->where('facility_id', $facilityId)->whereNull('account_id')->count(),
            'without_journal' => DB::table('accounting_entries')->where('facility_id', $facilityId)->whereNull('journal_entry_id')->count(),
            'total_debit' => round((float) $totals->d, 2),
            'total_credit' => round((float) $totals->c, 2),
            'difference' => round((float) $totals->d - (float) $totals->c, 2),
            'journals' => JournalEntry::where('facility_id', $facilityId)->where('status', '!=', 'draft')->count(),
        ];
    }
}
