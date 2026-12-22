<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Support\AuditTrail;
use App\Support\Schedule\ProjectSchedule;
use App\Support\Schedule\ScheduleException;
use App\Support\Schedule\ScheduleReader;
use App\Support\Schedule\ScheduleWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Schedule exchange with MS Project (XML) and Primavera (XER / P6 XML): import with preview, and export. */
class ProjectScheduleTransferController extends Controller
{
    /** Until this feature's migrations run, its pages show a notice instead of failing. */
    public function __construct()
    {
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':project_schedule_links');
    }

    private function project(Product $project): Product
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        abort_unless($project->facility_id === $facility->id && $project->isProject(), 404);

        return $project;
    }

    private function cacheKey(string $token): string
    {
        return 'schedule-import:' . Auth::id() . ':' . $token;
    }

    public function upload(Request $request, Product $project)
    {
        $this->project($project);
        $request->validate([
            'file' => 'required|file|max:' . (ScheduleReader::MAX_BYTES / 1024),
            'encoding' => 'nullable|in:auto,UTF-8,Windows-1256,Windows-1252',
        ]);
        try {
            $parsed = ScheduleReader::read((string) file_get_contents($request->file('file')->getRealPath()), $request->input('encoding'));
        } catch (ScheduleException $e) {
            return back()->with('error', $e->getMessage());
        }
        $parsed['file_name'] = mb_substr($request->file('file')->getClientOriginalName(), 0, 120);
        $token = Str::random(24);
        Cache::put($this->cacheKey($token), $parsed, now()->addHour());

        return redirect()->route('facility.projects.phases.schedule-preview', [$project, $token]);
    }

    public function preview(Product $project, string $token)
    {
        $this->project($project);
        $parsed = Cache::get($this->cacheKey($token));
        if (!$parsed) {
            return redirect()->route('facility.projects.commercial', [$project, 'tab' => 'schedule'])->with('error', __('انتهت صلاحية المعاينة؛ ارفع الملف من جديد.'));
        }
        $phases = ProjectPhase::where('product_id', $project->id)->with('translations')->orderBy('sort')->get();

        return view('facility.projects.commercial.schedule-import', [
            'project' => $project,
            'token' => $token,
            'parsed' => $parsed,
            'mapping' => ProjectSchedule::suggestMapping($project, $parsed),
            'phases' => $phases,
            'boqCodes' => \DB::table('boq_items')->where('product_id', $project->id)->whereNotNull('code')->pluck('code')->flip(),
        ]);
    }

    public function commit(Request $request, Product $project, string $token)
    {
        $this->project($project);
        $parsed = Cache::get($this->cacheKey($token));
        if (!$parsed) {
            return redirect()->route('facility.projects.commercial', [$project, 'tab' => 'schedule'])->with('error', __('انتهت صلاحية المعاينة؛ ارفع الملف من جديد.'));
        }
        $data = $request->validate(['map' => 'array', 'map.*' => 'string|max:20', 'link_boq' => 'nullable|boolean']);
        try {
            $stats = ProjectSchedule::apply($project, $parsed, $data['map'] ?? [], $request->boolean('link_boq', true));
        } catch (ScheduleException $e) {
            return back()->with('error', $e->getMessage());
        }
        Cache::forget($this->cacheKey($token));
        AuditTrail::event($project->facility_id, Product::class, $project->id, 'schedule_imported', null, $stats + ['format' => $parsed['format'], 'file' => $parsed['file_name'] ?? null]);

        return redirect()->route('facility.projects.commercial', [$project, 'tab' => 'schedule'])->with('success', __('تم الاستيراد: :c مرحلة جديدة، :u محدثة، :l علاقة، :b ربط بنود كميات.', [
            'c' => $stats['created'], 'u' => $stats['updated'], 'l' => $stats['links'], 'b' => $stats['boq'],
        ]));
    }

    public function export(Product $project, string $format)
    {
        $this->project($project);
        abort_unless(isset(ScheduleWriter::FORMATS[$format]), 404);
        $schedule = ProjectSchedule::forExport($project);
        if (!$schedule['activities']) {
            return back()->with('error', __('لا توجد مراحل بتواريخ للتصدير.'));
        }
        [, $ext, $mime] = ScheduleWriter::FORMATS[$format];
        $name = 'schedule-' . $project->id . '-' . $format . '-' . now()->format('Ymd') . '.' . $ext;

        return response(ScheduleWriter::write($format, $schedule), 200, [
            'Content-Type' => $mime . '; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }
}
