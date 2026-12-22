<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChartOfAccountController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('facility.access');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $query = ChartOfAccount::where('facility_id', $facility->id)
            ->with(['parentAccount', 'childAccounts']);

        // فلترة حسب نوع الحساب
        if ($request->account_type) {
            $query->where('account_type', $request->account_type);
        }

        // فلترة حسب فئة الحساب
        if ($request->account_category) {
            $query->where('account_category', $request->account_category);
        }

        // فلترة حسب الحالة
        if ($request->is_active !== null) {
            $query->where('is_active', $request->is_active);
        }

        // البحث
        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('account_code', 'like', '%' . $request->search . '%')
                  ->orWhere('account_name_ar', 'like', '%' . $request->search . '%')
                  ->orWhere('account_name_en', 'like', '%' . $request->search . '%');
            });
        }

        $accounts = $query->orderBy('account_code')->paginate(20);

        $accountTypes = ChartOfAccount::getAccountTypes();
        $accountCategories = ChartOfAccount::getAccountCategories();

        return view('facility.accounting.chart-of-accounts.index', compact(
            'accounts',
            'accountTypes',
            'accountCategories'
        ));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $parentAccounts = ChartOfAccount::where('facility_id', $facility->id)
            ->where('is_active', true)
            ->whereNull('parent_account_id')
            ->orderBy('account_code')
            ->get();

        $accountTypes = ChartOfAccount::getAccountTypes();
        $accountCategories = ChartOfAccount::getAccountCategories();

        return view('facility.accounting.chart-of-accounts.create', compact(
            'parentAccounts',
            'accountTypes',
            'accountCategories'
        ));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $facility = Auth::user()->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $request->validate([
            // Codes are unique within a company, not across companies
            'account_code' => ['required', 'string', 'max:20', \Illuminate\Validation\Rule::unique('chart_of_accounts', 'account_code')->where('facility_id', $facility->id)],
            'account_name_ar' => 'required|string|max:255',
            'account_name_en' => 'required|string|max:255',
            'account_type' => 'required|in:asset,liability,equity,revenue,expense,cost_of_sales',
            'account_category' => 'required|string|max:255',
            'normal_balance' => 'required|in:debit,credit',
            'parent_account_id' => ['nullable', \Illuminate\Validation\Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facility->id)],
            'description' => 'nullable|string',
            'opening_balance' => 'nullable|numeric|min:0',
        ]);

        // حساب المستوى
        $level = 1;
        if ($request->parent_account_id) {
            $parentAccount = ChartOfAccount::where('facility_id', $facility->id)->findOrFail($request->parent_account_id);
            $level = $parentAccount->level + 1;
        }

        ChartOfAccount::create([
            'account_code' => $request->account_code,
            'account_name_ar' => $request->account_name_ar,
            'account_name_en' => $request->account_name_en,
            'account_type' => $request->account_type,
            'account_category' => $request->account_category,
            'normal_balance' => $request->normal_balance,
            'parent_account_id' => $request->parent_account_id,
            'level' => $level,
            'description' => $request->description,
            'opening_balance' => $request->opening_balance ?? 0,
            'current_balance' => $request->opening_balance ?? 0,
            'facility_id' => $facility->id,
            'created_by' => Auth::id(),
        ]);

        return redirect()->route('facility.accounting.chart-of-accounts.index')
            ->with('success', __('تم إنشاء الحساب بنجاح'));
    }

    /**
     * Display the specified resource.
     */
    public function show(ChartOfAccount $chartOfAccount)
    {
        $this->authorize('view', $chartOfAccount);
        
        // Never load every line of the account (a receivable account can hold hundreds of thousands)
        $chartOfAccount->load(['parentAccount', 'childAccounts']);

        // إحصائيات الحساب — one aggregate query instead of five
        $agg = (object) \App\Support\Performance\LedgerVersion::remember((int) $chartOfAccount->facility_id, 'account-stats:' . $chartOfAccount->id, fn () => (array) \Illuminate\Support\Facades\DB::table(\Illuminate\Support\Facades\DB::raw(\App\Support\Performance\LedgerVersion::ledgerTable('ae_account_date_cover')))
            ->where('account_id', $chartOfAccount->id)->selectRaw(
            "COUNT(*) total, SUM(entry_type = 'debit') debit_n, SUM(entry_type = 'credit') credit_n,
             COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount END), 0) dr, COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount END), 0) cr"
        )->first());
        $stats = [
            'total_entries' => (int) $agg->total,
            'debit_entries' => (int) $agg->debit_n,
            'credit_entries' => (int) $agg->credit_n,
            'total_debit' => (float) $agg->dr,
            'total_credit' => (float) $agg->cr,
        ];

        // آخر القيود
        $recentEntries = $chartOfAccount->accountingEntries()
            ->with(['createdBy', 'period'])
            ->orderByDesc('entry_date')->orderByDesc('id')   // served by the (account_id, entry_date) index
            ->limit(10)
            ->get();

        $chartOfAccount->setRelation('children', $chartOfAccount->childAccounts);
        // The view only checks whether there are entries and lists the latest ones
        $chartOfAccount->setRelation('entries', $recentEntries);
        $chartOfAccount->children_count = $chartOfAccount->childAccounts->count();
        $chartOfAccount->entries_count = $stats['total_entries'];
        $account = $chartOfAccount;
        return view('facility.accounting.chart-of-accounts.show', compact(
            'account',
            'chartOfAccount',
            'stats',
            'recentEntries'
        ));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ChartOfAccount $chartOfAccount)
    {
        $this->authorize('update', $chartOfAccount);
        
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $parentAccounts = ChartOfAccount::where('facility_id', $facility->id)
            ->where('is_active', true)
            ->where('id', '!=', $chartOfAccount->id)
            ->whereNull('parent_account_id')
            ->orderBy('account_code')
            ->get();

        $accountTypes = ChartOfAccount::getAccountTypes();
        $accountCategories = ChartOfAccount::getAccountCategories();

        $chartOfAccount->entries_count = $chartOfAccount->accountingEntries()->count();
        $account = $chartOfAccount;
        return view('facility.accounting.chart-of-accounts.edit', compact(
            'account',
            'chartOfAccount',
            'parentAccounts',
            'accountTypes',
            'accountCategories'
        ));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('update', $chartOfAccount);

        $facilityId = (int) $chartOfAccount->facility_id;
        $request->validate([
            'account_code' => ['required', 'string', 'max:20', \Illuminate\Validation\Rule::unique('chart_of_accounts', 'account_code')->where('facility_id', $facilityId)->ignore($chartOfAccount->id)],
            'account_name_ar' => 'required|string|max:255',
            'account_name_en' => 'required|string|max:255',
            'account_type' => 'required|in:asset,liability,equity,revenue,expense,cost_of_sales',
            'account_category' => 'required|string|max:255',
            'normal_balance' => 'required|in:debit,credit',
            'parent_account_id' => ['nullable', 'not_in:' . $chartOfAccount->id, \Illuminate\Validation\Rule::exists('chart_of_accounts', 'id')->where('facility_id', $facilityId)],
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        // System accounts and accounts that automatic postings use keep their code, type and side:
        // changing them would split the company's ledger between two accounts.
        if ($chartOfAccount->isPostingProtected()) {
            $changed = collect(['account_code', 'account_type', 'normal_balance'])
                ->filter(fn ($f) => (string) $request->input($f) !== (string) $chartOfAccount->{$f});
            if ($changed->isNotEmpty()) {
                return back()->withInput()->withErrors(['account_code' => __('هذا حساب نظامي أو مربوط بالترحيل الآلي: لا يمكن تغيير رقمه أو نوعه أو طبيعة رصيده. غير الربط من شاشة "ربط الحسابات" بدلا من ذلك.')]);
            }
        }

        // حساب المستوى
        $level = 1;
        if ($request->parent_account_id) {
            $parentAccount = ChartOfAccount::where('facility_id', $facilityId)->findOrFail($request->parent_account_id);
            $level = $parentAccount->level + 1;
        }

        $chartOfAccount->update([
            'account_code' => $request->account_code,
            'account_name_ar' => $request->account_name_ar,
            'account_name_en' => $request->account_name_en,
            'account_type' => $request->account_type,
            'account_category' => $request->account_category,
            'normal_balance' => $request->normal_balance,
            'parent_account_id' => $request->parent_account_id,
            'level' => $level,
            'description' => $request->description,
            'is_active' => $request->has('is_active'),
        ]);

        return redirect()->route('facility.accounting.chart-of-accounts.index')
            ->with('success', __('تم تحديث الحساب بنجاح'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ChartOfAccount $chartOfAccount)
    {
        $this->authorize('delete', $chartOfAccount);

        if (!$chartOfAccount->canBeDeleted()) {
            return back()->with('error', __('لا يمكن حذف هذا الحساب لأنه يحتوي على قيود محاسبية أو حسابات فرعية'));
        }

        $chartOfAccount->delete();

        return redirect()->route('facility.accounting.chart-of-accounts.index')
            ->with('success', __('تم حذف الحساب بنجاح'));
    }

    /**
     * تحديث الرصيد الافتتاحي
     */
    public function updateOpeningBalance(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('update', $chartOfAccount);

        $request->validate([
            'opening_balance' => 'required|numeric'
        ]);

        $chartOfAccount->update([
            'opening_balance' => $request->opening_balance,
            'current_balance' => $request->opening_balance,
        ]);

        return back()->with('success', __('تم تحديث الرصيد الافتتاحي بنجاح'));
    }

    /**
     * تصدير دليل الحسابات
     */
    public function export(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        $query = ChartOfAccount::where('facility_id', $facility->id)
            ->with(['parentAccount']);

        // تطبيق نفس الفلاتر من index
        if ($request->account_type) {
            $query->where('account_type', $request->account_type);
        }
        if ($request->account_category) {
            $query->where('account_category', $request->account_category);
        }
        if ($request->is_active !== null) {
            $query->where('is_active', $request->is_active);
        }

        $accounts = $query->orderBy('account_code')->get();

        $filename = 'chart_of_accounts_' . date('Y-m-d_H-i-s') . '.csv';
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function() use ($accounts) {
            $file = fopen('php://output', 'w');
            
            // إضافة BOM للدعم العربي
            fwrite($file, "\xEF\xBB\xBF");
            
            // رؤوس الأعمدة
            fputcsv($file, [
                'كود الحساب',
                'اسم الحساب (عربي)',
                'اسم الحساب (إنجليزي)',
                'نوع الحساب',
                'فئة الحساب',
                'الرصيد الطبيعي',
                'الحساب الأب',
                'المستوى',
                'الرصيد الافتتاحي',
                'الرصيد الحالي',
                'الحالة'
            ]);

            foreach ($accounts as $account) {
                fputcsv($file, [
                    $account->account_code,
                    $account->account_name_ar,
                    $account->account_name_en,
                    $account->account_type,
                    $account->account_category,
                    $account->normal_balance === 'debit' ? __('مدين') : __('دائن'),
                    $account->parentAccount->account_name ?? '',
                    $account->level,
                    $account->opening_balance,
                    $account->current_balance,
                    $account->is_active ? __('نشط') : __('غير نشط')
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * إنشاء دليل الحسابات الافتراضي
     */
    public function createDefault()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }
        
        if (ChartOfAccount::where('facility_id', $facility->id)->exists()) {
            return back()->with('error', __('يوجد بالفعل دليل حسابات لهذه المنشأة'));
        }

        try {
            ChartOfAccount::createDefaultAccounts($facility->id, Auth::id());
            
            return redirect()->route('facility.accounting.chart-of-accounts.index')
                ->with('success', __('تم إنشاء دليل الحسابات الافتراضي بنجاح'));
        } catch (\Exception $e) {
            return back()->with('error', __('حدث خطأ أثناء إنشاء دليل الحسابات: ') . $e->getMessage());
        }
    }
}