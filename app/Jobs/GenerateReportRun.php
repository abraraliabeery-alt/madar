<?php

namespace App\Jobs;

use App\Models\ChartOfAccount;
use App\Models\ReportRun;
use App\Support\Performance\LedgerVersion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Writes a heavy report to a CSV file (UTF-8 with BOM, opens in Excel) streaming rows in
 * chunks, so memory stays flat whatever the size of the ledger.
 */
class GenerateReportRun implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 3600;

    public int $tries = 2;

    public function __construct(public int $runId)
    {
        $this->onQueue(config('integration.reports_queue', 'default'));
    }

    public function handle(): void
    {
        $run = ReportRun::find($this->runId);
        if (!$run || $run->status === 'done') {
            return;
        }
        $run->forceFill(['status' => 'running', 'started_at' => now(), 'error' => null])->save();

        $disk = Storage::disk('local');
        $path = 'reports/' . $run->facility_id . '/' . $run->id . '-' . $run->report . '-' . now()->format('Ymd-His') . '.csv';
        $disk->makeDirectory(dirname($path));
        $full = $disk->path($path);
        $fh = fopen($full, 'w');
        fwrite($fh, "\xEF\xBB\xBF");

        try {
            $rows = match ($run->report) {
                'general_ledger' => $this->generalLedger($run, $fh),
                'trial_balance' => $this->trialBalance($run, $fh),
                'invoices' => $this->invoices($run, $fh),
                default => throw new \InvalidArgumentException('Unknown report ' . $run->report),
            };
            fclose($fh);
            $run->forceFill(['status' => 'done', 'file_path' => $path, 'file_size' => filesize($full), 'row_count' => $rows, 'finished_at' => now()])->save();
        } catch (\Throwable $e) {
            if (is_resource($fh)) {
                fclose($fh);
            }
            @unlink($full);
            $run->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()])->save();
            throw $e;
        }
    }

    /** Every line in the period, grouped by account, with opening balance and running balance. */
    private function generalLedger(ReportRun $run, $fh): int
    {
        $fid = $run->facility_id;
        $from = $run->params['from'];
        $to = $run->params['to'];
        $accountId = $run->params['account_id'] ?? null;
        $accounts = ChartOfAccount::where('facility_id', $fid)->when($accountId, fn ($q) => $q->whereKey($accountId))
            ->orderBy('account_code')->get()->keyBy('id');

        // balance brought forward per account (lines before the period), one grouped query
        $opening = DB::table(DB::raw(LedgerVersion::ledgerTable('ae_facility_date_cover')))
            ->where('facility_id', $fid)->where('entry_date', '<', $from)
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))
            ->groupBy('account_id')
            ->selectRaw("account_id, SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) bal")
            ->pluck('bal', 'account_id');

        fputcsv($fh, ['account_code', 'account_name', 'date', 'journal', 'description', 'reference', 'debit', 'credit', 'balance']);
        $count = 0;
        foreach ($accounts as $account) {
            $sign = $account->normal_balance === 'credit' ? -1 : 1;
            $balance = (float) ($account->opening_balance ?? 0) * $sign + (float) ($opening[$account->id] ?? 0);
            $name = $account->account_name ?? $account->account_name_ar;
            fputcsv($fh, [$account->account_code, $name, $from, '', 'رصيد افتتاحي / Opening balance', '', '', '', number_format($balance * $sign, 2, '.', '')]);

            DB::table('accounting_entries as a')
                ->leftJoin('journal_entries as j', 'j.id', '=', 'a.journal_entry_id')
                ->where('a.account_id', $account->id)
                ->whereBetween('a.entry_date', [$from, $to])
                ->select('a.id', 'a.entry_date', 'a.entry_type', 'a.amount', 'a.description', 'a.reference_type', 'a.reference_id', 'j.number')
                ->orderBy('a.entry_date')->orderBy('a.id')
                ->chunk(5000, function ($lines) use ($fh, $account, $name, $sign, &$balance, &$count) {
                    foreach ($lines as $l) {
                        $dr = $l->entry_type === 'debit' ? (float) $l->amount : 0.0;
                        $cr = $l->entry_type === 'credit' ? (float) $l->amount : 0.0;
                        $balance += $dr - $cr;
                        fputcsv($fh, [$account->account_code, $name, $l->entry_date, $l->number, $l->description,
                            $l->reference_type ? $l->reference_type . '#' . $l->reference_id : '',
                            $dr ? number_format($dr, 2, '.', '') : '', $cr ? number_format($cr, 2, '.', '') : '',
                            number_format($balance * $sign, 2, '.', '')]);
                        $count++;
                    }
                });
        }

        return $count;
    }

    private function trialBalance(ReportRun $run, $fh): int
    {
        $fid = $run->facility_id;
        $end = $run->params['to'];
        $sums = DB::table(DB::raw(LedgerVersion::ledgerTable('ae_facility_date_cover')))
            ->where('facility_id', $fid)->where('entry_date', '<=', $end)
            ->groupBy('account_id')
            ->selectRaw("account_id, SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END) dr, SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END) cr")
            ->get()->keyBy('account_id');

        fputcsv($fh, ['account_code', 'account_name', 'account_type', 'debit_balance', 'credit_balance']);
        $count = 0;
        foreach (ChartOfAccount::where('facility_id', $fid)->orderBy('account_code')->get() as $a) {
            $opening = (float) ($a->opening_balance ?? 0);
            $opening = $a->normal_balance === 'credit' ? -$opening : $opening;
            $row = $sums->get($a->id);
            $bal = round($opening + (float) ($row->dr ?? 0) - (float) ($row->cr ?? 0), 2);
            if ($bal == 0 && !$row) {
                continue;
            }
            fputcsv($fh, [$a->account_code, $a->account_name ?? $a->account_name_ar, $a->account_type,
                $bal > 0 ? number_format($bal, 2, '.', '') : '0.00', $bal < 0 ? number_format(-$bal, 2, '.', '') : '0.00']);
            $count++;
        }

        return $count;
    }

    private function invoices(ReportRun $run, $fh): int
    {
        $p = $run->params;
        fputcsv($fh, ['id', 'invoice_number', 'type', 'status', 'issue_date', 'due_date', 'amount', 'tax', 'total', 'paid', 'remaining', 'buyer', 'contract_id']);
        $count = 0;
        DB::table('invoices')->where('facility_id', $run->facility_id)->whereNull('deleted_at')
            ->where('invoice_type', '!=', 'purchase')
            ->when(!empty($p['from']), fn ($q) => $q->where('created_at', '>=', $p['from']))
            ->when(!empty($p['to']), fn ($q) => $q->where('created_at', '<=', $p['to'] . ' 23:59:59'))
            ->when(!empty($p['status']), fn ($q) => $q->where('status', $p['status']))
            ->select('id', 'invoice_number', 'invoice_type', 'status', 'created_at', 'due_date', 'amount', 'tax_amount', 'net_amount', 'paid_amount', 'remaining_amount', 'buyer_name', 'contract_id')
            ->orderBy('id')
            ->chunkById(5000, function ($rows) use ($fh, &$count) {
                foreach ($rows as $r) {
                    fputcsv($fh, [$r->id, $r->invoice_number, $r->invoice_type, $r->status, substr((string) $r->created_at, 0, 10), $r->due_date,
                        $r->amount, $r->tax_amount, $r->net_amount ?? $r->amount, $r->paid_amount, $r->remaining_amount, $r->buyer_name, $r->contract_id]);
                    $count++;
                }
            });

        return $count;
    }
}
