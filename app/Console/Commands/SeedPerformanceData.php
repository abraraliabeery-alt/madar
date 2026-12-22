<?php

namespace App\Console\Commands;

use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fills a throw-away database with years of data for one large company (plus a smaller
 * "neighbour" so company scoping is exercised) to profile reports. Refuses to run unless
 * the database name contains "perf". Bulk raw inserts: model events, numbering and
 * postings are skipped on purpose; every journal still balances.
 *
 *   DB_DATABASE=aqar_perf_x php artisan perf:seed --years=5 --invoices=200000
 */
class SeedPerformanceData extends Command
{
    protected $signature = 'perf:seed {--years=5} {--invoices=200000} {--projects=200} {--employees=150} {--neighbour=40000}';

    protected $description = 'Seed a large dataset into a performance-test database (name must contain "perf")';

    private int $chunk = 1000;   // keeps every multi-row insert under MySQL's 65,535 placeholders

    public function handle(): int
    {
        $db = (string) DB::connection()->getDatabaseName();
        if (!str_contains($db, 'perf')) {
            $this->error("Refusing: database \"$db\" is not a performance database (name must contain \"perf\").");

            return self::FAILURE;
        }
        mt_srand(42);
        DB::connection()->disableQueryLog();
        $started = microtime(true);

        $big = $this->company('Large Contractor Co', 'perf-big');
        $this->fill($big, (int) $this->option('years'), (int) $this->option('invoices'), (int) $this->option('projects'), (int) $this->option('employees'));
        $small = $this->company('Neighbour Co', 'perf-small');
        $this->fill($small, 2, (int) $this->option('neighbour'), 20, 10);

        $this->info(sprintf('Done in %.1fs. Log in as %s / password (company #%d).', microtime(true) - $started, $big['email'], $big['facility_id']));

        return self::SUCCESS;
    }

    private function company(string $name, string $slug): array
    {
        $categoryId = DB::table('facility_categories')->where('platform_mode', 'contracting')->value('id')
            ?? DB::table('facility_categories')->insertGetId(['name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $email = $slug . '@perf.local';
        $user = User::firstOrCreate(['email' => $email], [
            'name' => $name . ' Owner', 'phone_number' => '+9665' . mt_rand(10000000, 99999999),
            'password' => Hash::make('password'), 'primary_role' => 'facility', 'is_active' => true,
        ]);
        $role = Role::firstOrCreate(['name' => 'facility']);
        $user->roles()->syncWithoutDetaching([$role->id => ['facility_id' => null]]);
        $facility = Facility::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
        $facility->forceFill(['owner_user_id' => $user->id, 'facility_category_id' => $categoryId])->save();
        $user->facilities()->syncWithoutDetaching([$facility->id]);
        if (!ChartOfAccount::where('facility_id', $facility->id)->exists()) {
            ChartOfAccount::createDefaultAccounts($facility->id, $user->id);
        }
        \App\Support\ContractingLedger::ensureAll($facility->id);

        return ['facility_id' => $facility->id, 'user_id' => $user->id, 'email' => $email];
    }

    private function fill(array $c, int $years, int $invoiceCount, int $projectCount, int $employeeCount): void
    {
        $fid = $c['facility_id'];
        $uid = $c['user_id'];
        $from = now()->subYears($years)->startOfMonth();
        $days = max(1, $from->diffInDays(now()));
        $date = fn () => $from->copy()->addDays(mt_rand(0, (int) $days));
        $this->line("Company #$fid: $invoiceCount invoices over $years years");

        $cityId = DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-perf', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        // Resumable: a company that already has projects keeps them, invoices continue from the last one
        $projects = DB::table('products')->where('facility_id', $fid)->where(fn ($q) => \App\Models\Product::constrainToProjects($q))->pluck('id')->all();
        $resuming = $projects !== [];
        foreach ($resuming ? [] : range(1, $projectCount) as $i) {
            $id = DB::table('products')->insertGetId(['facility_id' => $fid, 'owner_user_id' => $uid, 'city_id' => $cityId, 'is_active' => 1, 'is_verified' => 1, 'created_at' => $date(), 'updated_at' => now()]);
            DB::table('product_translations')->insert(['product_id' => $id, 'locale' => 'ar', 'title' => 'مشروع ' . $i, 'created_at' => now(), 'updated_at' => now()]);
            $projects[] = $id;
        }
        $tenants = [];
        foreach ($resuming ? [] : array_chunk(range(1, max(50, intdiv($projectCount, 2))), 500) as $chunk) {
            $rows = array_map(fn ($i) => ['facility_id' => $fid, 'phone' => '05' . mt_rand(10000000, 99999999), 'is_company' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()], $chunk);
            DB::table('tenants')->insert($rows);
        }
        $tenants = DB::table('tenants')->where('facility_id', $fid)->pluck('id')->all();
        $contracts = DB::table('contracts')->where('facility_id', $fid)->pluck('id')->all();
        foreach ($resuming ? [] : $projects as $n => $pid) {
            foreach (range(1, 3) as $k) {
                $contracts[] = DB::table('contracts')->insertGetId([
                    'product_id' => $pid, 'facility_id' => $fid, 'owner_id' => $uid, 'created_by' => $uid,
                    'tenant_id' => $tenants[array_rand($tenants)], 'contract_type' => 'sale', 'status' => 'active',
                    'contract_number' => 'C-' . $fid . '-' . $pid . '-' . $k, 'total_amount' => mt_rand(500000, 20000000),
                    'start_date' => $date()->toDateString(), 'created_at' => $date(), 'updated_at' => now(),
                ]);
            }
        }

        // Accounts used for postings
        $acc = fn (string $type) => ChartOfAccount::where('facility_id', $fid)->where('account_type', $type)->orderByDesc('level')->orderBy('account_code')->first();
        $ar = ChartOfAccount::where('facility_id', $fid)->where('account_type', 'asset')->where('account_name_en', 'like', '%eceivable%')->first() ?? $acc('asset');
        $bank = ChartOfAccount::where('facility_id', $fid)->where('account_type', 'asset')->where(fn ($q) => $q->where('account_name_en', 'like', '%ank%')->orWhere('account_name_en', 'like', '%ash%'))->first() ?? $acc('asset');
        $revenue = ChartOfAccount::forCode($fid, '4300') ?? $acc('revenue');
        $vat = ChartOfAccount::where('facility_id', $fid)->where('account_type', 'liability')->where('account_name_en', 'like', '%VAT%')->first() ?? $acc('liability');
        $expenseAccts = ChartOfAccount::where('facility_id', $fid)->where('account_type', 'expense')->pluck('id')->all() ?: [$acc('expense')->id];

        // Invoices (+ ledger), about 75% paid (+ ledger)
        $bar = $this->output->createProgressBar($invoiceCount);
        $seq = (int) DB::table('journal_entries')->where('facility_id', $fid)->max('seq');
        $already = (int) DB::table('invoices')->where('facility_id', $fid)->count();
        $bar->advance(min($already, $invoiceCount));
        for ($done = $already; $done < $invoiceCount; $done += $this->chunk) {
            $n = min($this->chunk, $invoiceCount - $done);
            $inv = [];
            for ($i = 0; $i < $n; $i++) {
                $d = $date();
                $amount = mt_rand(1000, 500000);
                $tax = round($amount * 0.15, 2);
                $paid = mt_rand(1, 100) <= 75;
                $contract = $contracts[array_rand($contracts)];
                $inv[] = [
                    'facility_id' => $fid, 'contract_id' => $contract, 'created_by' => $uid,
                    'invoice_number' => 'PINV-' . $fid . '-' . ($done + $i + 1), 'invoice_type' => 'sale', 'invoice_kind' => 'standard',
                    'amount' => $amount, 'tax_rate' => 0.15, 'tax_amount' => $tax, 'net_amount' => $amount + $tax, 'tax_category' => 'standard',
                    'paid_amount' => $paid ? $amount + $tax : 0, 'remaining_amount' => $paid ? 0 : $amount + $tax,
                    'status' => $paid ? 'paid' : ($d->lt(now()->subMonth()) ? 'overdue' : 'sent'),
                    'due_date' => $d->copy()->addDays(30)->toDateString(), 'created_at' => $d, 'updated_at' => $paid ? $d->copy()->addDays(mt_rand(1, 60)) : $d,
                ];
            }
            DB::table('invoices')->insert($inv);
            $firstId = (int) DB::getPdo()->lastInsertId();

            $journals = [];
            $lines = [];
            $payments = [];
            foreach ($inv as $k => $row) {
                $invoiceId = $firstId + $k;
                $d = Carbon::parse($row['created_at']);
                $seq++;
                $journals[] = $this->journal($fid, $uid, $seq, $d, 'invoice', $invoiceId, $row['net_amount']);
                $lines[] = [$seq, 'debit', $ar, $row['net_amount'], $d, 'invoice', $invoiceId, $row['contract_id']];
                $lines[] = [$seq, 'credit', $revenue, $row['amount'], $d, 'invoice', $invoiceId, $row['contract_id']];
                $lines[] = [$seq, 'credit', $vat, $row['tax_amount'], $d, 'invoice', $invoiceId, $row['contract_id']];
                if ($row['status'] === 'paid') {
                    $pd = Carbon::parse($row['updated_at']);
                    $payments[] = ['facility_id' => $fid, 'invoice_id' => $invoiceId, 'contract_id' => $row['contract_id'], 'created_by' => $uid,
                        'payment_method' => 'bank_transfer', 'amount' => $row['net_amount'], 'payment_date' => $pd->toDateString(), 'status' => 'confirmed',
                        'created_at' => $pd, 'updated_at' => $pd];
                    $seq++;
                    $journals[] = $this->journal($fid, $uid, $seq, $pd, 'payment', $invoiceId, $row['net_amount']);
                    $lines[] = [$seq, 'debit', $bank, $row['net_amount'], $pd, 'payment', $invoiceId, $row['contract_id']];
                    $lines[] = [$seq, 'credit', $ar, $row['net_amount'], $pd, 'payment', $invoiceId, $row['contract_id']];
                }
                // a cost posting for every other invoice, so expense accounts move too
                if ($k % 2 === 0) {
                    $cd = $date();
                    $cost = round($row['amount'] * mt_rand(40, 80) / 100, 2);
                    $seq++;
                    $journals[] = $this->journal($fid, $uid, $seq, $cd, 'manual', null, $cost);
                    $lines[] = [$seq, 'debit', (object) ['id' => $expenseAccts[array_rand($expenseAccts)], 'account_type' => 'expense'], $cost, $cd, 'manual', null, null];
                    $lines[] = [$seq, 'credit', $bank, $cost, $cd, 'manual', null, null];
                }
            }
            DB::table('payments')->insert($payments);
            // One multi-row insert gets consecutive ids, starting at lastInsertId()
            DB::table('journal_entries')->insert($journals);
            $firstJournal = (int) DB::getPdo()->lastInsertId();
            $ids = [];
            foreach ($journals as $j => $row) {
                $ids[$row['seq']] = $firstJournal + $j;
            }
            $rows = [];
            foreach ($lines as [$s, $type, $account, $amt, $d, $refType, $refId, $contractId]) {
                $rows[] = ['journal_entry_id' => $ids[$s] ?? null, 'facility_id' => $fid, 'entry_type' => $type, 'account_id' => $account->id,
                    'account_type' => $account->account_type, 'amount' => $amt, 'description' => $refType, 'reference_type' => $refType, 'reference_id' => $refId,
                    'contract_id' => $contractId, 'created_by' => $uid, 'entry_date' => $d->toDateString(), 'is_reversed' => 0, 'created_at' => $d, 'updated_at' => $d];
            }
            foreach (array_chunk($rows, 3000) as $part) {
                DB::table('accounting_entries')->insert($part);
            }
            $bar->advance($n);
        }
        $bar->finish();
        $this->newLine();

        // Projects: certificates, purchase orders, subcontracts (once)
        if (DB::table('payment_certificates')->where('facility_id', $fid)->exists()) {
            return;
        }
        $certs = [];
        $pos = [];
        $subs = [];
        foreach ($projects as $pid) {
            $gross = 0;
            foreach (range(1, mt_rand(6, 30)) as $num) {
                $this_ = mt_rand(50000, 900000);
                $gross += $this_;
                $certs[] = ['facility_id' => $fid, 'product_id' => $pid, 'party' => 'client', 'kind' => 'progress', 'number' => $num, 'gross_this' => $this_, 'gross_to_date' => $gross,
                    'previous_gross' => $gross - $this_, 'retention_rate' => 0.1, 'retention_amount' => $this_ * 0.1, 'net_amount' => $this_ * 0.9, 'cumulative_percent' => min(100, $num * 3),
                    'status' => 'approved', 'approved_at' => $date(), 'created_at' => $date(), 'updated_at' => now()];
                if ($num % 3 === 0) {
                    $certs[] = ['facility_id' => $fid, 'product_id' => $pid, 'party' => 'subcontractor', 'kind' => 'progress', 'number' => 1000 + $num, 'gross_this' => $this_ / 3, 'gross_to_date' => $gross / 3,
                        'previous_gross' => 0, 'retention_rate' => 0.05, 'retention_amount' => 0, 'net_amount' => $this_ / 3, 'cumulative_percent' => 0,
                        'status' => 'approved', 'approved_at' => $date(), 'created_at' => $date(), 'updated_at' => now()];
                }
            }
            foreach (range(1, mt_rand(10, 60)) as $k) {
                $sub = mt_rand(5000, 300000);
                $pos[] = ['facility_id' => $fid, 'product_id' => $pid, 'supplier_name' => 'Supplier ' . mt_rand(1, 300), 'reference' => 'PO-' . $fid . '-' . $pid . '-' . $k,
                    'status' => ['approved', 'received', 'draft', 'cancelled'][mt_rand(0, 3)], 'currency' => 'SAR', 'subtotal' => $sub, 'tax_rate' => 15, 'tax_amount' => $sub * 0.15, 'total' => $sub * 1.15,
                    'created_at' => $date(), 'updated_at' => now()];
            }
            $subs[] = ['facility_id' => $fid, 'product_id' => $pid, 'value' => mt_rand(100000, 3000000), 'retention_rate' => 0.05, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()];
        }
        foreach ([['payment_certificates', $certs], ['purchase_orders', $pos], ['subcontracts', $subs]] as [$table, $data]) {
            foreach (array_chunk($data, 1500) as $part) {
                DB::table($table)->insert($part);
            }
        }

        // Employees and attendance (working days over the period, each on a project)
        $emp = [];
        foreach (range(1, $employeeCount) as $i) {
            $emp[] = ['facility_id' => $fid, 'employee_number' => 'E' . $fid . '-' . $i, 'product_id' => $projects[array_rand($projects)], 'hire_date' => $from->toDateString(),
                'basic_salary' => mt_rand(4000, 20000), 'housing_allowance' => 1000, 'transport_allowance' => 500, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('employees')->insert($emp);
        $employees = DB::table('employees')->where('facility_id', $fid)->pluck('product_id', 'id')->all();
        $att = [];
        $attDays = min($days, 365 * 2);   // two years of attendance is plenty
        for ($d = now()->subDays($attDays); $d->lt(now()); $d->addDay()) {
            if ($d->isFriday()) {
                continue;
            }
            foreach ($employees as $eid => $pid) {
                $att[] = ['employee_id' => $eid, 'facility_id' => $fid, 'product_id' => $pid, 'date' => $d->toDateString(), 'status' => mt_rand(1, 10) > 1 ? 'present' : 'absent', 'hours' => 8, 'created_at' => now(), 'updated_at' => now()];
                if (count($att) >= 5000) {
                    DB::table('employee_attendances')->insert($att);
                    $att = [];
                }
            }
        }
        if ($att) {
            DB::table('employee_attendances')->insert($att);
        }
    }

    private function journal(int $fid, int $uid, int $seq, Carbon $d, string $refType, ?int $refId, float $total): array
    {
        return ['facility_id' => $fid, 'number' => 'PJE-' . $seq, 'year' => (int) $d->year, 'seq' => $seq, 'entry_date' => $d->toDateString(), 'description' => $refType,
            'reference_type' => $refType, 'reference_id' => $refId, 'source' => $refType, 'status' => 'posted', 'total_debit' => $total, 'total_credit' => $total,
            'created_by' => $uid, 'posted_at' => $d, 'created_at' => $d, 'updated_at' => $d];
    }
}
