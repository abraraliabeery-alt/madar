<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportRun;
use App\Models\ChartOfAccount;
use App\Models\ReportRun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Heavy reports prepared in the background, then downloaded (Accounting → Reports → Background reports). */
class ReportRunController extends Controller
{
    /** Until this feature's migrations run, its pages show a notice instead of failing. */
    public function __construct()
    {
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':report_runs');
    }

    private function facilityId(): int
    {
        $facility = Auth::user()->mainFacility() ?? Auth::user()->facilities()->first();
        abort_unless($facility, 404);

        return (int) $facility->id;
    }

    public function index()
    {
        $fid = $this->facilityId();
        $runs = ReportRun::where('facility_id', $fid)->with('user:id,name')->latest('id')->limit(50)->get();
        $accounts = ChartOfAccount::where('facility_id', $fid)->orderBy('account_code')->get(['id', 'account_code', 'account_name_ar', 'account_name_en']);

        return view('facility.accounting.reports.runs', compact('runs', 'accounts'));
    }

    public function store(Request $request)
    {
        $fid = $this->facilityId();
        $data = $request->validate([
            'report' => ['required', Rule::in(array_keys(ReportRun::REPORTS))],
            'from' => 'nullable|date|required_if:report,general_ledger',
            'to' => 'nullable|date|required_if:report,general_ledger,trial_balance|after_or_equal:from',
            'account_id' => ['nullable', 'integer', Rule::exists('chart_of_accounts', 'id')->where('facility_id', $fid)],
            'status' => 'nullable|in:draft,sent,paid,overdue,cancelled',
        ]);

        // one report of a kind at a time per company keeps the queue fair
        $busy = ReportRun::where('facility_id', $fid)->where('report', $data['report'])->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>', now()->subHours(2))->exists();
        if ($busy) {
            return back()->with('error', __('يوجد تقرير من نفس النوع قيد التجهيز، انتظر حتى ينتهي.'));
        }

        $run = ReportRun::create([
            'facility_id' => $fid,
            'user_id' => Auth::id(),
            'report' => $data['report'],
            'params' => array_filter(array_intersect_key($data, array_flip(['from', 'to', 'account_id', 'status'])), fn ($v) => $v !== null),
            'status' => 'queued',
        ]);
        GenerateReportRun::dispatch($run->id);

        return redirect()->route('facility.accounting.reports.runs.index')
            ->with('success', __('بدأ تجهيز التقرير في الخلفية. سيظهر رابط التنزيل هنا عند اكتماله.'));
    }

    public function download(int $run)
    {
        $r = ReportRun::where('facility_id', $this->facilityId())->findOrFail($run);
        abort_unless($r->status === 'done' && $r->file_path && Storage::disk('local')->exists($r->file_path), 404);

        return Storage::disk('local')->download($r->file_path, $r->report . '-' . $r->id . '.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function status(int $run)
    {
        $r = ReportRun::where('facility_id', $this->facilityId())->findOrFail($run);

        return response()->json(['status' => $r->status, 'rows' => $r->row_count, 'error' => $r->status === 'failed' ? __('تعذر تجهيز التقرير') : null]);
    }
}
