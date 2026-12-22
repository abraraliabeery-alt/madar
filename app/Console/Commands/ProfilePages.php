<?php

namespace App\Console\Commands;

use App\Models\ChartOfAccount;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Times the heavy company pages as a logged-in owner, in-process: wall time, number of
 * queries, time spent in SQL, peak memory, plus the slowest and most repeated queries.
 * Only for a performance database (name must contain "perf").
 *
 *   DB_DATABASE=aqar_perf_x php artisan perf:profile --email=perf-big@perf.local --runs=3
 */
class ProfilePages extends Command
{
    protected $signature = 'perf:profile {--email=perf-big@perf.local} {--runs=3} {--only=} {--details} {--json=}';

    protected $description = 'Time the heavy company pages against a performance database';

    public function handle(): int
    {
        $db = (string) DB::connection()->getDatabaseName();
        if (!str_contains($db, 'perf')) {
            $this->error("Refusing: \"$db\" is not a performance database.");

            return self::FAILURE;
        }
        config(['session.driver' => 'array', 'debugbar.enabled' => false, 'telescope.enabled' => false, 'pulse.enabled' => false]);

        $user = User::where('email', $this->option('email'))->firstOrFail();
        $facility = $user->facilities()->firstOrFail();
        $from = now()->subYears(5)->startOfYear()->toDateString();
        $to = now()->toDateString();
        $ar = ChartOfAccount::where('facility_id', $facility->id)->where('account_type', 'asset')->where('account_name_en', 'like', '%eceivable%')->value('id');

        $pages = [
            'dashboard' => route('facility.dashboard', [], false),
            'accounting_dashboard' => route('facility.accounting.dashboard', [], false),
            'invoices_list' => route('facility.invoices.index', [], false),
            'trial_balance_5y' => route('facility.accounting.reports.trial-balance', ['start_date' => $from, 'end_date' => $to], false),
            'income_statement_1y' => route('facility.accounting.reports.income-statement', ['start_date' => now()->startOfYear()->toDateString(), 'end_date' => $to], false),
            'balance_sheet' => route('facility.accounting.reports.balance-sheet', ['end_date' => $to], false),
            'ledger_account_ar' => $ar ? route('facility.accounting.chart-of-accounts.show', $ar, false) : null,
            'account_details_1m' => route('facility.accounting.reports.account-details', [], false),
            'projects_financial' => route('facility.projects.financial', [], false),
        ];
        $only = array_filter(explode(',', (string) $this->option('only')));

        $results = [];
        foreach ($pages as $name => $url) {
            if (!$url || ($only && !in_array($name, $only, true))) {
                continue;
            }
            $times = [];
            $last = null;
            for ($i = 0; $i < max(1, (int) $this->option('runs')); $i++) {
                $last = $this->measure($user, $url);
                $times[] = $last['ms'];
            }
            sort($times);
            $results[$name] = ['median_ms' => $times[intdiv(count($times), 2)]] + $last;
            $this->line(sprintf('%-22s %4d  %8d ms  %6d queries  %8d ms SQL  %6.0f MB', $name, $last['status'], $results[$name]['median_ms'], $last['queries'], $last['sql_ms'], $last['mb']));
            if ($this->option('details')) {
                foreach ($last['slowest'] as $q) {
                    $this->line('      slow ' . $q);
                }
                foreach ($last['repeated'] as $q) {
                    $this->line('      rep  ' . $q);
                }
            }
        }

        if ($path = $this->option('json')) {
            file_put_contents($path, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }

    private function measure(User $user, string $url): array
    {
        $app = app();
        Auth::forgetGuards();
        \App\Support\FacilityAccess::flush();
        $queries = [];
        DB::flushQueryLog();
        DB::listen(function ($q) use (&$queries) {
            $queries[] = [$q->sql, $q->time];
        });
        memory_reset_peak_usage();
        $base = memory_get_usage();

        $request = Request::create($url, 'GET');
        $kernel = $app->make(HttpKernel::class);
        Auth::login($user);
        $t = microtime(true);
        $response = $kernel->handle($request);
        $ms = (microtime(true) - $t) * 1000;
        $kernel->terminate($request, $response);
        $app['events']->forget(\Illuminate\Database\Events\QueryExecuted::class);

        $bySql = [];
        foreach ($queries as [$sql, $time]) {
            $key = preg_replace('/\s+/', ' ', preg_replace('/\b\d+\b/', '?', $sql));
            $bySql[$key] = [($bySql[$key][0] ?? 0) + 1, ($bySql[$key][1] ?? 0) + $time];
        }
        $slowest = $bySql;
        uasort($slowest, fn ($a, $b) => $b[1] <=> $a[1]);
        $repeated = array_filter($bySql, fn ($v) => $v[0] > 5);
        uasort($repeated, fn ($a, $b) => $b[0] <=> $a[0]);
        $fmt = fn ($arr) => array_map(fn ($k, $v) => sprintf('%dx %dms %s', $v[0], $v[1], mb_substr($k, 0, (int) ($this->option('details') ? 600 : 160))), array_keys(array_slice($arr, 0, 4, true)), array_slice($arr, 0, 4, true));

        return [
            'status' => $response->getStatusCode(),
            'ms' => (int) $ms,
            'queries' => count($queries),
            'sql_ms' => (int) array_sum(array_column($queries, 1)),
            'mb' => (memory_get_peak_usage() - $base) / 1048576,
            'slowest' => $fmt($slowest),
            'repeated' => $fmt($repeated),
        ];
    }
}
