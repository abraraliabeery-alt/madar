<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\AccountingPeriod;
use App\Models\AccountingEntry;
use App\Models\Budget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class FinancialReportController extends Controller
{
    /** Above this many ledger lines the account-details page is generated in the background instead. */
    private const ON_SCREEN_LEDGER_LINES_DEFAULT = 20000;

    private static function onScreenLedgerLines(): int
    {
        return max(1, (int) config('performance.on_screen_ledger_lines', self::ON_SCREEN_LEDGER_LINES_DEFAULT));
    }

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('facility.access');
    }

    /**
     * عرض قائمة التقارير المالية
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        // حساب ملخص سريع
        $summary = $this->getSummaryData($facility->id, $request);

        return view('facility.accounting.reports.index', compact('periods', 'summary'));
    }

    /**
     * الحصول على بيانات الملخص السريع
     */
    private function getSummaryData($facilityId, $request)
    {
        $periodId = $request->period_id;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        } elseif (!$startDate || !$endDate) {
            $currentPeriod = AccountingPeriod::where('facility_id', $facilityId)
                ->where('is_current', true)
                ->first();
            
            if ($currentPeriod) {
                $startDate = $currentPeriod->start_date;
                $endDate = $currentPeriod->end_date;
            } else {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $totalRevenue = $this->calculateAccountBalance('revenue', $facilityId, $startDate, $endDate);
        $totalExpenses = $this->calculateAccountBalance('expense', $facilityId, $startDate, $endDate);
        $netProfit = $totalRevenue - $totalExpenses;
        
        $assets = $this->getAssets($facilityId, $endDate);
        $totalAssets = $assets['total'];

        return [
            'total_revenue' => (float) $totalRevenue,
            'total_expenses' => (float) $totalExpenses,
            'net_profit' => (float) $netProfit,
            'total_assets' => (float) $totalAssets,
        ];
    }

    /**
     * قائمة الدخل
     */
    public function incomeStatement(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $filters = $request->validate([
            'period_id' => 'nullable|integer',
            'start_date' => 'nullable|date|required_with:end_date',
            'end_date' => 'nullable|date|required_with:start_date|after_or_equal:start_date',
        ]);
        $periodQuery = AccountingPeriod::where('facility_id', $facility->id);
        $period = null;
        if (!empty($filters['period_id'])) {
            $period = $periodQuery->findOrFail($filters['period_id']);
        } elseif (empty($filters['start_date'])) {
            $period = $periodQuery->where('is_current', true)->first();
        }
        $startDate = $period?->start_date ?? Carbon::parse($filters['start_date'] ?? now()->startOfMonth());
        $endDate = $period?->end_date ?? Carbon::parse($filters['end_date'] ?? now()->endOfMonth());

        // حساب الإيرادات
        $revenue = $this->calculateAccountBalance('revenue', $facility->id, $startDate, $endDate);
        
        // حساب المصروفات
        $expenses = $this->calculateAccountBalance('expense', $facility->id, $startDate, $endDate);
        
        // حساب تكلفة المبيعات
        $costOfSales = $this->calculateAccountBalance('cost_of_sales', $facility->id, $startDate, $endDate);

        // صافي الدخل
        $netIncome = $revenue - $expenses - $costOfSales;

        // تفاصيل الإيرادات
        $revenueDetails = $this->getAccountDetails('revenue', $facility->id, $startDate, $endDate);
        
        // تفاصيل المصروفات
        $expenseDetails = $this->getAccountDetails('expense', $facility->id, $startDate, $endDate);

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        $summary = ['total_revenue' => $revenue, 'total_expenses' => $expenses + $costOfSales, 'net_profit' => $netIncome];
        $rows = fn ($details) => collect($details)->map(fn ($row) => (object) [
            'account_name' => $row['account']->account_name, 'total_amount' => $row['balance'],
        ]);
        $revenues = $rows($revenueDetails);
        $expensesList = $rows(array_merge($expenseDetails, $this->getAccountDetails('cost_of_sales', $facility->id, $startDate, $endDate)));
        return view('facility.accounting.reports.income-statement', compact(
            'summary', 'revenues', 'expensesList', 'period',
            'revenue',
            'expenses',
            'costOfSales',
            'netIncome',
            'revenueDetails',
            'expenseDetails',
            'startDate',
            'endDate',
            'periods'
        ));
    }

    /**
     * الميزانية العمومية
     */
    public function balanceSheet(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $periodId = $request->period_id;
        $asOfDate = $request->as_of_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $asOfDate = $period->end_date;
        } elseif (!$asOfDate) {
            $asOfDate = Carbon::now()->toDateString();
        }

        // (The page is built from the trial-balance totals below; the old per-account
        // getAssets/getLiabilities/getEquity pass read every ledger line and was not shown.)

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        // الميزانية تبنى من نفس أرصدة ميزان المراجعة التراكمية حتى التاريخ،
        // وتضاف أرباح/خسائر الفترة غير المقفلة إلى حقوق الملكية حتى تتوازن.
        $rows = collect($this->getTrialBalanceData($facility->id, null, $asOfDate));
        $catByCode = ChartOfAccount::where('facility_id', $facility->id)->pluck('account_category', 'account_code');
        $net = fn ($r) => $r['debit_balance'] - $r['credit_balance'];
        $line = fn ($r, $sign) => (object) ['account_name' => $r['account_name'] ?: $r['account_code'], 'balance' => $sign * $net($r), 'raw' => $sign * $net($r)];
        $assetRows = $rows->where('account_type', 'asset');
        $isFixed = fn ($r) => !ChartOfAccount::isInventoryAccount($catByCode[$r['account_code']] ?? null, (string) $r['account_code'], (int) $facility->id)
            && (($catByCode[$r['account_code']] ?? null) === 'fixed_asset' || (string) $r['account_code'] >= '1500');
        $currentAssets = $assetRows->reject($isFixed)->map(fn ($r) => $line($r, 1))->values();
        $fixedAssets = $assetRows->filter($isFixed)->map(fn ($r) => $line($r, 1))->values();
        $liabRows = $rows->where('account_type', 'liability');
        $isLong = fn ($r) => ($catByCode[$r['account_code']] ?? null) === 'long_term_liability' || (string) $r['account_code'] >= '2500';
        $equity = $rows->where('account_type', 'equity')->map(fn ($r) => $line($r, -1))->values();
        // Profit not yet closed to retained earnings: the current year's, and any earlier year not closed yet
        $earnings = -$rows->whereNotIn('account_type', ['asset', 'liability', 'equity'])->sum($net);
        // the company's fiscal year (it may start in any month), not the calendar year
        $yearStart = \App\Services\FiscalYearService::bounds(\App\Services\FiscalYearService::yearOf($asOfDate, $facility->id), $facility->id)[0];
        $priorRows = collect($this->getTrialBalanceData($facility->id, null, Carbon::parse($yearStart)->subDay()->toDateString()));
        $priorEarnings = -$priorRows->whereNotIn('account_type', ['asset', 'liability', 'equity'])->sum($net);
        if (round($priorEarnings, 2) != 0) {
            $equity->push((object) ['account_name' => __('أرباح سنوات سابقة لم تقفل بعد'), 'balance' => $priorEarnings, 'raw' => $priorEarnings]);
        }
        $currentEarnings = $earnings - $priorEarnings;
        if (round($currentEarnings, 2) != 0) {
            $equity->push((object) ['account_name' => __('صافي ربح (خسارة) العام الحالي'), 'balance' => $currentEarnings, 'raw' => $currentEarnings]);
        }
        $sumCur = $currentAssets->sum('raw');
        $sumFix = $fixedAssets->sum('raw');
        $curLiab = -$liabRows->reject($isLong)->sum($net);
        $longLiab = -$liabRows->filter($isLong)->sum($net);
        $totA = $sumCur + $sumFix;
        $totL = $curLiab + $longLiab;
        $totE = $equity->sum('raw');
        // kept for the view contract, from the same trial-balance figures
        $totalAssets = $totA;
        $totalLiabilities = $totL;
        $totalEquity = $totE;
        $assets = ['current' => $currentAssets->all(), 'fixed' => $fixedAssets->all(), 'total' => $totA];
        $liabilities = ['total' => $totL, 'current' => $curLiab, 'long_term' => $longLiab];
        $fmt = fn ($v) => number_format($v, 2);
        $summary = [
            'total_assets' => $fmt($totA), 'current_assets' => $fmt($sumCur), 'fixed_assets' => $fmt($sumFix),
            'total_liabilities' => $fmt($totL), 'current_liabilities' => $fmt($curLiab), 'long_term_liabilities' => $fmt($longLiab),
            'total_equity' => $fmt($totE), 'total_liabilities_equity' => $fmt($totL + $totE), 'net_worth' => $fmt($totA - $totL),
            'liquidity_ratio' => $curLiab > 0 ? number_format($sumCur / $curLiab, 2) : '—',
            'debt_ratio' => $totA > 0 ? number_format($totL / $totA * 100, 1) . '%' : '—',
            'equity_ratio' => $totA > 0 ? number_format($totE / $totA * 100, 1) . '%' : '—',
        ];
        $pct = fn ($v, $t) => $t > 0 ? round($v / $t * 100, 1) : 0;
        $assetAnalysis = $currentAssets->concat($fixedAssets)->map(fn ($a) => ['name' => $a->account_name, 'percentage' => $pct($a->raw, $totA)])->values();
        $liabilityAnalysis = $liabRows->map(fn ($r) => ['name' => $r['account_name'] ?: $r['account_code'], 'percentage' => $pct(-$net($r), $totL + $totE)])
            ->push(['name' => __('حقوق الملكية'), 'percentage' => $pct($totE, $totL + $totE)])->values();
        $period = $periodId ? $period : null;

        return view('facility.accounting.reports.balance-sheet', compact(
            'currentAssets', 'fixedAssets', 'summary', 'assetAnalysis', 'liabilityAnalysis', 'period',
            'assets',
            'liabilities',
            'equity',
            'totalAssets',
            'totalLiabilities',
            'totalEquity',
            'asOfDate',
            'periods'
        ));
    }

    /**
     * حساب رصيد نوع حساب معين
     */
    private function calculateAccountBalance($accountType, $facilityId, $startDate, $endDate)
    {
        return (float) $this->periodMovements($accountType, $facilityId, $startDate, $endDate)->value('balance');
    }

    /**
     * الحصول على تفاصيل الحسابات
     */
    private function periodMovements($accountType, $facilityId, $startDate, $endDate)
    {
        $normalSide = in_array($accountType, ['revenue', 'liability', 'equity'], true) ? 'credit' : 'debit';
        // Original and reversing entries offset each other on their posting dates.
        return AccountingEntry::where('facility_id', $facilityId)
            ->where('account_type', $accountType)
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->excludingClosing()
            ->selectRaw('COALESCE(SUM(CASE WHEN entry_type = ? THEN amount ELSE -amount END), 0) AS balance', [$normalSide]);
    }

    private function getAccountDetails($accountType, $facilityId, $startDate, $endDate)
    {
        $movements = $this->periodMovements($accountType, $facilityId, $startDate, $endDate)
            ->addSelect('account_id')->groupBy('account_id')->get();
        $accounts = ChartOfAccount::where('facility_id', $facilityId)
            ->whereIn('id', $movements->pluck('account_id'))->get()->keyBy('id');

        return $movements->filter(fn ($row) => $row->balance != 0 && $accounts->has($row->account_id))
            ->map(fn ($row) => ['account' => $accounts->get($row->account_id), 'balance' => $row->balance])
            ->values()->all();
    }

    /**
     * الحصول على الأصول
     */
    private function getAssets($facilityId, $asOfDate)
    {
        $assetAccounts = ChartOfAccount::where('facility_id', $facilityId)
            ->where('account_type', 'asset')
            ->where('is_active', true)
            ->get();

        $assets = [
            'current' => [],
            'fixed' => [],
            'total' => 0
        ];

        foreach ($assetAccounts as $account) {
            $balance = $account->getBalanceForPeriod(
                $account->created_at->toDateString(),
                $asOfDate
            );

            if ($balance != 0) {
                $assetData = [
                    'account' => $account,
                    'balance' => $balance,
                ];

                if ($account->account_category === 'current_asset') {
                    $assets['current'][] = $assetData;
                } else {
                    $assets['fixed'][] = $assetData;
                }

                $assets['total'] += $balance;
            }
        }

        return $assets;
    }

    /**
     * الحصول على الخصوم
     */
    private function getLiabilities($facilityId, $asOfDate)
    {
        $liabilityAccounts = ChartOfAccount::where('facility_id', $facilityId)
            ->where('account_type', 'liability')
            ->where('is_active', true)
            ->get();

        $liabilities = [
            'current' => [],
            'long_term' => [],
            'total' => 0
        ];

        foreach ($liabilityAccounts as $account) {
            $balance = $account->getBalanceForPeriod(
                $account->created_at->toDateString(),
                $asOfDate
            );

            if ($balance != 0) {
                $liabilityData = [
                    'account' => $account,
                    'balance' => $balance,
                ];

                if ($account->account_category === 'current_liability') {
                    $liabilities['current'][] = $liabilityData;
                } else {
                    $liabilities['long_term'][] = $liabilityData;
                }

                $liabilities['total'] += $balance;
            }
        }

        return $liabilities;
    }

    /**
     * الحصول على حقوق الملكية
     */
    private function getEquity($facilityId, $asOfDate)
    {
        $equityAccounts = ChartOfAccount::where('facility_id', $facilityId)
            ->where('account_type', 'equity')
            ->where('is_active', true)
            ->get();

        $equity = [
            'accounts' => [],
            'total' => 0
        ];

        foreach ($equityAccounts as $account) {
            $balance = $account->getBalanceForPeriod(
                $account->created_at->toDateString(),
                $asOfDate
            );

            if ($balance != 0) {
                $equity['accounts'][] = [
                    'account' => $account,
                    'balance' => $balance,
                ];

                $equity['total'] += $balance;
            }
        }

        return $equity;
    }

    /**
     * تصدير جميع التقارير المالية
     */
    public function exportAll(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $periodId = $request->period_id;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        } elseif (!$startDate || !$endDate) {
            $currentPeriod = AccountingPeriod::where('facility_id', $facility->id)
                ->where('is_current', true)
                ->first();
            
            if ($currentPeriod) {
                $startDate = $currentPeriod->start_date;
                $endDate = $currentPeriod->end_date;
            } else {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        // جمع بيانات جميع التقارير
        $reportsData = [
            'facility' => $facility,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'income_statement' => $this->getIncomeStatementData($facility->id, $startDate, $endDate),
            'balance_sheet' => $this->getBalanceSheetData($facility->id, $endDate),
            'cash_flow' => $this->getCashFlowData($facility->id, $startDate, $endDate),
            'trial_balance' => $this->getTrialBalanceData($facility->id, $startDate, $endDate),
        ];

        $token = (string) \Illuminate\Support\Str::uuid();
        $cacheKey = "facility-report:{$facility->id}:{$token}";
        \Illuminate\Support\Facades\Cache::put($cacheKey, $reportsData, now()->addMinutes(15));
        $download = route('facility.accounting.reports.download', ['file' => $token]);
        if ($request->expectsJson()) {
            return response()->json(['message' => __('تم تجهيز التقارير للتصدير'), 'data' => $reportsData, 'download_url' => $download]);
        }
        return redirect($download);
    }

    /**
     * الحصول على بيانات قائمة الدخل
     */
    public function download(Request $request, string $file)
    {
        $facility = $request->user()->mainFacility();
        abort_unless($facility && \Illuminate\Support\Str::isUuid($file), 404);
        $data = \Illuminate\Support\Facades\Cache::get("facility-report:{$facility->id}:{$file}");
        abort_unless($data, 404);
        $path = tempnam(sys_get_temp_dir(), 'facility-report-');
        $zip = new \ZipArchive();
        try {
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to create report archive');
            }
            foreach (['period', 'income_statement', 'balance_sheet', 'cash_flow', 'trial_balance'] as $name) {
                $zip->addFromString($name.'.json', json_encode($data[$name], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
            if (!$zip->close()) {
                throw new \RuntimeException('Unable to finalize report archive');
            }
            return response()->download($path, 'financial-reports.zip')->deleteFileAfterSend();
        } catch (\Throwable $error) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }

    private function getIncomeStatementData($facilityId, $startDate, $endDate)
    {
        $revenue = $this->calculateAccountBalance('revenue', $facilityId, $startDate, $endDate);
        $expenses = $this->calculateAccountBalance('expense', $facilityId, $startDate, $endDate);
        $costOfSales = $this->calculateAccountBalance('cost_of_sales', $facilityId, $startDate, $endDate);
        $netIncome = $revenue - $expenses - $costOfSales;

        return [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'cost_of_sales' => $costOfSales,
            'net_income' => $netIncome,
            'revenue_details' => $this->getAccountDetails('revenue', $facilityId, $startDate, $endDate),
            'expense_details' => $this->getAccountDetails('expense', $facilityId, $startDate, $endDate),
        ];
    }

    /**
     * الحصول على بيانات الميزانية العمومية
     */
    private function getBalanceSheetData($facilityId, $asOfDate)
    {
        $assets = $this->getAssets($facilityId, $asOfDate);
        $liabilities = $this->getLiabilities($facilityId, $asOfDate);
        $equity = $this->getEquity($facilityId, $asOfDate);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $assets['total'],
            'total_liabilities' => $liabilities['total'],
            'total_equity' => $equity['total'],
        ];
    }

    /**
     * الحصول على بيانات التدفق النقدي
     */
    private function getCashFlowData($facilityId, $startDate, $endDate)
    {
        // Indirect method (IAS 7), reconciled to the movement of cash and bank
        $s = app(\App\Services\CashFlowStatementService::class)->statement((int) $facilityId, $startDate, $endDate);

        return [
            'operating_cash_flow' => $s['operating_cash_flow'],
            'investing_cash_flow' => $s['investing_cash_flow'],
            'financing_cash_flow' => $s['financing_cash_flow'],
            'net_cash_flow' => $s['net_cash_flow'],
            'beginning_cash' => $s['beginning_cash'],
            'ending_cash' => $s['ending_cash'],
            'statement' => $s,
        ];
    }

    /**
     * الحصول على بيانات ميزان المراجعة
     */
    private function getTrialBalanceData($facilityId, $startDate, $endDate)
    {
        // ميزان المراجعة = أرصدة تراكمية حتى تاريخ النهاية (مدين − دائن)،
        // الرصيد الموجب في عمود المدين والسالب في عمود الدائن مهما كانت طبيعة الحساب.
        $end = Carbon::parse($endDate)->toDateString();
        // facility + plain date comparison (entry_date is a DATE column) so MySQL reads the covering
        // (facility_id, entry_date, account_id, entry_type, amount) index instead of every row
        // Cached under the company's ledger version: any posting/edit/delete recomputes it.
        $ledger = \App\Support\Performance\LedgerVersion::class;
        $sums = collect($ledger::remember((int) $facilityId, 'tb-sums:' . $end, fn () => \Illuminate\Support\Facades\DB::table(\Illuminate\Support\Facades\DB::raw($ledger::ledgerTable('ae_facility_date_cover')))
            ->where('facility_id', $facilityId)
            ->where('entry_date', '<=', $end)
            ->selectRaw("account_id, SUM(CASE WHEN entry_type='debit' THEN amount ELSE 0 END) dr, SUM(CASE WHEN entry_type='credit' THEN amount ELSE 0 END) cr")
            ->groupBy('account_id')
            ->get()->all()))->keyBy('account_id');

        $accounts = ChartOfAccount::where('facility_id', $facilityId)->orderBy('account_code')->get();

        $trialBalance = [];
        foreach ($accounts as $account) {
            $opening = (float) ($account->opening_balance ?? 0);
            $opening = $account->normal_balance === 'credit' ? -$opening : $opening;
            $row = $sums->get($account->id);
            $balance = round($opening + (float) ($row->dr ?? 0) - (float) ($row->cr ?? 0), 2);
            if ($balance == 0 && !$row) {
                continue;
            }
            $trialBalance[] = [
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'account_type' => $account->account_type,
                'debit_balance' => $balance > 0 ? $balance : 0,
                'credit_balance' => $balance < 0 ? abs($balance) : 0,
            ];
        }

        return $trialBalance;
    }

    /**
     * تقرير الميزانية
     */
    public function budgetReport(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $periodId = $request->period_id;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        } elseif (!$startDate || !$endDate) {
            $currentPeriod = AccountingPeriod::where('facility_id', $facility->id)
                ->where('is_current', true)
                ->first();
            
            if ($currentPeriod) {
                $startDate = $currentPeriod->start_date;
                $endDate = $currentPeriod->end_date;
            } else {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        // الحصول على الميزانيات
        $budgets = Budget::where('facility_id', $facility->id)
            ->whereBetween('start_date', [$startDate, $endDate])
            ->orWhereBetween('end_date', [$startDate, $endDate])
            ->get();

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        return view('facility.accounting.reports.budget-report', compact(
            'budgets',
            'startDate',
            'endDate',
            'periods'
        ));
    }

    /**
     * التدفق النقدي
     */
    public function cashFlow(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $periodId = $request->period_id;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        } elseif (!$startDate || !$endDate) {
            $currentPeriod = AccountingPeriod::where('facility_id', $facility->id)
                ->where('is_current', true)
                ->first();
            
            if ($currentPeriod) {
                $startDate = $currentPeriod->start_date;
                $endDate = $currentPeriod->end_date;
            } else {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);
        $cashFlowData = $this->getCashFlowData($facility->id, $startDate, $endDate);

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        $s = $cashFlowData['statement'];
        $fmt = fn ($v) => round((float) $v, 2);
        $operatingFlows = $s['operating'];
        $investingFlows = $s['investing'];
        $financingFlows = $s['financing'];
        $summary = [
            'operating_cash_flow' => $fmt($s['operating_cash_flow']), 'investing_cash_flow' => $fmt($s['investing_cash_flow']),
            'financing_cash_flow' => $fmt($s['financing_cash_flow']), 'net_cash_flow' => $fmt($s['net_cash_flow']),
            'beginning_cash' => $fmt($s['beginning_cash']), 'ending_cash' => $fmt($s['ending_cash']),
            'reconciliation_difference' => $fmt($s['difference']),
        ];
        unset($cashFlowData['statement']);

        return view('facility.accounting.reports.cash-flow', compact(
            'summary', 'operatingFlows', 'investingFlows', 'financingFlows',
            'cashFlowData',
            'startDate',
            'endDate',
            'periods'
        ));
    }

    /**
     * ميزان المراجعة
     */
    public function trialBalance(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $periodId = $request->period_id;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        } elseif (!$startDate || !$endDate) {
            $currentPeriod = AccountingPeriod::where('facility_id', $facility->id)
                ->where('is_current', true)
                ->first();
            
            if ($currentPeriod) {
                $startDate = $currentPeriod->start_date;
                $endDate = $currentPeriod->end_date;
            } else {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        $trialBalance = $this->getTrialBalanceData($facility->id, $startDate, $endDate);

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        $endDate = Carbon::parse($endDate);
        $accounts = collect($trialBalance)->map(fn ($r) => (object) $r);
        $net = fn ($type) => $accounts->where('account_type', $type)->sum(fn ($a) => $a->debit_balance - $a->credit_balance);
        $totalDebit = round($accounts->sum('debit_balance'), 2);
        $totalCredit = round($accounts->sum('credit_balance'), 2);
        $summary = [
            'total_debit' => number_format($totalDebit, 2, '.', ''),
            'total_credit' => number_format($totalCredit, 2, '.', ''),
            'asset_balance' => number_format($net('asset'), 2),
            'liability_balance' => number_format(-$net('liability'), 2),
            'equity_balance' => number_format(-$net('equity'), 2),
            'revenue_balance' => number_format(-$net('revenue'), 2),
            'debit_accounts_count' => $accounts->where('debit_balance', '>', 0)->count(),
            'credit_accounts_count' => $accounts->where('credit_balance', '>', 0)->count(),
            'balanced_accounts_count' => $accounts->filter(fn ($a) => $a->debit_balance == 0 && $a->credit_balance == 0)->count(),
            'total_accounts_count' => $accounts->count(),
        ];
        $period = $periodId ? $period : null;
        $accountTypes = ChartOfAccount::getAccountTypes();

        return view('facility.accounting.reports.trial-balance', compact(
            'trialBalance', 'accounts', 'summary', 'period', 'accountTypes',
            'startDate',
            'endDate',
            'periods'
        ));
    }

    /**
     * تفاصيل الحسابات
     */
    public function accountDetails(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $periodId = $request->period_id;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if ($periodId) {
            $period = AccountingPeriod::where('facility_id', $facility->id)->findOrFail($periodId);
            $startDate = $period->start_date;
            $endDate = $period->end_date;
        } elseif (!$startDate || !$endDate) {
            $currentPeriod = AccountingPeriod::where('facility_id', $facility->id)
                ->where('is_current', true)
                ->first();
            
            if ($currentPeriod) {
                $startDate = $currentPeriod->start_date;
                $endDate = $currentPeriod->end_date;
            } else {
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
            }
        }

        // This page lists every line of every account in the period. A long period at a large
        // company would load hundreds of thousands of rows: send it to the background report instead.
        $from = Carbon::parse($startDate)->toDateString();
        $to = Carbon::parse($endDate)->toDateString();
        // counts at most the threshold + 1 lines (stops early), from the covering index
        $lines = \Illuminate\Support\Facades\DB::query()->fromSub(
            \Illuminate\Support\Facades\DB::table(\Illuminate\Support\Facades\DB::raw(\App\Support\Performance\LedgerVersion::ledgerTable('ae_facility_date_cover')))
                ->where('facility_id', $facility->id)->whereBetween('entry_date', [$from, $to])->select('facility_id')->limit(self::onScreenLedgerLines() + 1),
            'capped'
        )->count();
        if ($lines > self::onScreenLedgerLines() && !$request->expectsJson()) {
            return redirect()->route('facility.accounting.reports.runs.index', ['report' => 'general_ledger', 'from' => $from, 'to' => $to])
                ->with('error', __('الفترة المختارة فيها أكثر من :n حركة، وعرضها في الصفحة يبطئ النظام. جهزها هنا في الخلفية وحملها عند اكتمالها.', ['n' => number_format(self::onScreenLedgerLines())]));
        }

        $accounts = ChartOfAccount::where('facility_id', $facility->id)
            ->where('is_active', true)
            ->get();

        $accountDetails = [];
        foreach ($accounts as $account) {
            $balance = $account->getBalanceForPeriod($startDate, $endDate);
            $accountDetails[] = [
                'account' => $account,
                'balance' => $balance,
                'entries' => $account->accountingEntries()
                    ->whereBetween('entry_date', [$startDate, $endDate])
                    ->where('is_reversed', false)
                    ->get()
            ];
        }

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        return view('facility.accounting.reports.account-details', compact(
            'accountDetails',
            'startDate',
            'endDate',
            'periods'
        ));
    }

    /**
     * تقرير مخصص
     */
    public function customReport(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $periods = AccountingPeriod::where('facility_id', $facility->id)
            ->orderBy('start_date', 'desc')
            ->get();

        return view('facility.accounting.reports.custom', compact('periods'));
    }

    /**
     * تنزيل CSV بالعربية — يضيف BOM ليتصحح العرض في Excel
     */
    private function exportCsv(string $filename, array $columns, iterable $rows)
    {
        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, $columns);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * تصدير أرصدة الحسابات
     */
    public function exportAccountDetails(Request $request)
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        $startDate = $request->start_date ?? Carbon::now()->startOfMonth()->toDateString();
        $endDate = $request->end_date ?? Carbon::now()->endOfMonth()->toDateString();

        $accounts = ChartOfAccount::where('facility_id', $facility->id)
            ->where('is_active', true)
            ->get();

        $rows = [];
        foreach ($accounts as $account) {
            $rows[] = [
                $account->account_code ?? $account->code ?? $account->id,
                $account->account_name ?? $account->name,
                $account->account_type ?? '',
                $account->getBalanceForPeriod($startDate, $endDate),
            ];
        }

        return $this->exportCsv(
            'account-details-' . now()->format('Y-m-d') . '.csv',
            ['رقم الحساب', 'اسم الحساب', 'النوع', 'الرصيد'],
            $rows
        );
    }

    /**
     * تصدير تقرير مخصص — القيود ضمن الفترة المحددة
     */
    public function exportCustomReport(Request $request)
    {
        $facility = Auth::user()->facilities()->firstOrFail();

        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $entries = AccountingEntry::where('facility_id', $facility->id)
            ->where('is_reversed', false)
            ->when($request->start_date, fn ($q) => $q->where('entry_date', '>=', $request->start_date))
            ->when($request->end_date, fn ($q) => $q->where('entry_date', '<=', $request->end_date))
            ->when($request->account_type, fn ($q) => $q->where('account_type', $request->account_type))
            ->orderBy('entry_date')
            ->get();

        return $this->exportCsv(
            'custom-report-' . now()->format('Y-m-d') . '.csv',
            ['#', 'التاريخ', 'الوصف', 'نوع الحساب', 'مدين/دائن', 'المبلغ'],
            $entries->map(fn ($e) => [
                $e->id, $e->entry_date, $e->description,
                $e->account_type, $e->entry_type, $e->amount,
            ])
        );
    }

    /**
     * تصدير قائمة الدخل
     */
    public function exportIncomeStatement(Request $request)
    {
        // Implementation for exporting income statement
        return response()->json(['message' => __('تصدير قائمة الدخل')]);
    }

    /**
     * تصدير الميزانية العمومية
     */
    public function exportBalanceSheet(Request $request)
    {
        // Implementation for exporting balance sheet
        return response()->json(['message' => __('تصدير الميزانية العمومية')]);
    }

    /**
     * تصدير التدفق النقدي
     */
    public function exportCashFlow(Request $request)
    {
        // Implementation for exporting cash flow
        return response()->json(['message' => __('تصدير التدفق النقدي')]);
    }

    /**
     * تصدير تقرير الميزانية
     */
    public function exportBudgetReport(Request $request)
    {
        // Implementation for exporting budget report
        return response()->json(['message' => __('تصدير تقرير الميزانية')]);
    }

    /**
     * تصدير ميزان المراجعة
     */
    public function exportTrialBalance(Request $request)
    {
        // Implementation for exporting trial balance
        return response()->json(['message' => __('تصدير ميزان المراجعة')]);
    }
}