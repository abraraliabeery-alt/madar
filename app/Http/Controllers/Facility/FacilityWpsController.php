<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityWpsSetting;
use App\Models\PayrollRun;
use App\Services\WpsFileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Wage protection (حماية الأجور): the company's WPS settings and the salary file of a payroll run. */
class FacilityWpsController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(PayrollRun $run): PayrollRun
    {
        abort_unless((int) $run->facility_id === (int) $this->facility()->id, 404);

        return $run;
    }

    public function settings()
    {
        $settings = FacilityWpsSetting::for($this->facility()->id);

        return view('facility.hr.payroll.wps-settings', compact('settings'));
    }

    public function updateSettings(Request $request)
    {
        $request->merge(['iban' => $request->filled('iban') ? strtoupper(str_replace(' ', '', $request->iban)) : null]);
        $data = $request->validate([
            'mol_establishment_number' => ['required', 'string', 'max:30', 'regex:/^[0-9][0-9\-]{2,29}$/'],
            'mudad_establishment_id' => 'nullable|string|max:30',
            'cr_number' => ['nullable', 'regex:/^\d{10}$/'],
            'bank_name' => 'nullable|string|max:100',
            'iban' => ['required', 'regex:/^SA\d{22}$/'],
        ]);
        $facility = $this->facility();
        FacilityWpsSetting::updateOrCreate(['facility_id' => $facility->id], $data + ['updated_by' => Auth::id()]);

        return back()->with('success', __('تم حفظ إعدادات حماية الأجور'));
    }

    /** What the file will contain and what still blocks it. */
    public function show(PayrollRun $run, WpsFileService $wps)
    {
        $this->own($run);
        $file = $wps->build($run);

        return view('facility.hr.payroll.wps', compact('run', 'file'));
    }

    public function download(PayrollRun $run, WpsFileService $wps)
    {
        $this->own($run);
        $file = $wps->build($run);
        if ($file['issues']) {
            return redirect()->route('facility.hr.payroll.wps', $run)->with('error', __('صحح الملاحظات أولا ثم نزل الملف'));
        }

        return response($wps->csv($run), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="wps-' . $run->period . '.csv"',
        ]);
    }
}
