<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\ZakatAssessment;
use App\Services\ZakatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** إقرار الزكاة: احتساب الوعاء من الدفاتر، مراجعة البنود وتعديلها، الترحيل، والتصدير. */
class ZakatController extends Controller
{
    public function __construct(private ZakatService $svc)
    {
    }

    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function year(Request $request): int
    {
        $y = (int) ($request->input('year') ?: now()->subYear()->year);

        return max(2000, min((int) now()->year + 1, $y));
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $year = $this->year($request);
        $assessment = ZakatAssessment::where('facility_id', $facility->id)->where('fiscal_year', $year)->with('journal')->first();
        $ledger = $assessment?->lines ?? $this->svc->ledgerLines($facility->id, $year);
        $effective = $assessment ? ZakatService::effectiveLines($assessment) : $ledger;
        $method = $assessment?->method ?? 'gregorian';
        $calc = ZakatService::calculate($effective, $assessment ? (float) $assessment->saudi_share_pct : ZakatService::ownershipPct($facility), $method);
        $history = ZakatAssessment::where('facility_id', $facility->id)->orderByDesc('fiscal_year')->get();

        return view('facility.accounting.zakat', [
            'facility' => $facility, 'year' => $year, 'assessment' => $assessment, 'ledger' => $ledger,
            'effective' => $effective, 'calc' => $calc, 'method' => $method, 'history' => $history,
            'labels' => ZakatService::labels(),
        ]);
    }

    public function compute(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'year' => 'required|integer|min:2000|max:' . (now()->year + 1),
            'method' => 'required|in:gregorian,hijri',
            'saudi_ownership_pct' => 'nullable|numeric|min:0|max:100',
            'overrides' => 'nullable|array',
            'overrides.*' => 'nullable|numeric',
            'notes' => 'nullable|string|max:2000',
        ]);

        if ($request->has('saudi_ownership_pct')) {
            $facility->update(['saudi_ownership_pct' => $data['saudi_ownership_pct']]);
        }

        try {
            $this->svc->compute($facility->fresh(), (int) $data['year'], $data['method'], $data['overrides'] ?? [], $data['notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.zakat.index', ['year' => $data['year']])->with('success', __('تم احتساب الزكاة وحفظ المسودة'));
    }

    private function own(ZakatAssessment $assessment): ZakatAssessment
    {
        abort_unless((int) $assessment->facility_id === (int) $this->facility()->id, 404);

        return $assessment;
    }

    public function post(ZakatAssessment $assessment)
    {
        $a = $this->own($assessment);
        try {
            $this->svc->post($a);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.zakat.index', ['year' => $a->fiscal_year])->with('success', __('تم ترحيل قيد الزكاة'));
    }

    public function unpost(Request $request, ZakatAssessment $assessment)
    {
        $a = $this->own($assessment);
        try {
            $this->svc->unpost($a, $request->input('reason'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('facility.accounting.zakat.index', ['year' => $a->fiscal_year])->with('success', __('تم عكس قيد الزكاة وإعادة الإقرار مسودة'));
    }

    public function export(ZakatAssessment $assessment)
    {
        $a = $this->own($assessment);
        $rows = ZakatService::exportRows($a);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Arabic
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, 'zakat-' . $a->fiscal_year . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
