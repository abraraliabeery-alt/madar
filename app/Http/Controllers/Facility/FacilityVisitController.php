<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FacilityVisitController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    public function index(Request $request)
    {
        $facility = $this->facility();

        if (!\App\Support\FacilityAccess::can($request->user(), 'contracting.visits.manage')) {
            return redirect()->route('facility.visits.mine');
        }

        $visits = \App\Support\FacilityAccess::scopeProjects(SiteVisit::where('facility_id', $facility->id), 'product_id')
            ->with(['user', 'product.translations'])
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('user_id'), fn ($q, $u) => $q->where('user_id', $u))
            ->latest('planned_at')
            ->paginate(20)
            ->withQueryString();

        $today = \App\Support\FacilityAccess::scopeProjects(SiteVisit::where('facility_id', $facility->id), 'product_id')
            ->whereDate('planned_at', today())
            ->with(['user', 'product.translations'])
            ->orderBy('planned_at')
            ->get();

        $activeNow = \App\Support\FacilityAccess::scopeProjects(SiteVisit::where('facility_id', $facility->id), 'product_id')
            ->active()
            ->with(['user', 'product.translations'])
            ->get();

        $projects = \App\Support\FacilityAccess::scopeProjects(Product::where('facility_id', $facility->id))
            ->projects()
            ->with('translations')
            ->get();

        $reps = $facility->users()->get();

        return view('facility.visits.index', compact('visits', 'today', 'activeNow', 'projects', 'reps'));
    }

    public function mine()
    {
        $facility = $this->facility();

        $visits = SiteVisit::where('facility_id', $facility->id)
            ->where('user_id', Auth::id())
            ->with('product.translations')
            ->orderByRaw("FIELD(status, 'checked_in', 'planned', 'completed', 'cancelled')")
            ->orderByRaw("CASE WHEN status = 'planned' THEN planned_at END ASC")
            ->latest('planned_at')
            ->orderByDesc('id')
            ->paginate(15);

        return view('facility.visits.mine', compact('visits'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();

        $data = $request->validate([
            'product_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('products', 'id')->where('facility_id', $facility->id)->whereNull('deleted_at')],
            'user_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('facility_user', 'user_id')->where('facility_id', $facility->id)],
            'planned_at' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        SiteVisit::create([
            'facility_id' => $facility->id,
            'product_id' => $data['product_id'] ?? null,
            'user_id' => $data['user_id'],
            'planned_at' => $data['planned_at'],
            'notes' => $data['notes'] ?? null,
            'status' => 'planned',
        ]);

        return back()->with('success', __('تمت جدولة الزيارة'));
    }

    public function checkIn(Request $request, SiteVisit $visit)
    {
        $facility = $this->facility();
        abort_unless($visit->facility_id === $facility->id, 404);
        abort_unless($visit->user_id == $request->user()->id || \App\Support\FacilityAccess::can($request->user(), 'contracting.visits.manage'), 403);


        $data = $request->validate([
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
        ]);

        $changed = $visit->newQuery()->whereKey($visit->id)->where('status', 'planned')->update([
            'status' => 'checked_in',
            'check_in_at' => now(),
            'check_in_lat' => $data['lat'] ?? null,
            'check_in_lng' => $data['lng'] ?? null,
        ]);

        if (!$changed) {
            abort_unless($visit->refresh()->status === 'checked_in', 422, __('الزيارة ليست في حالة مجدولة'));
            return back()->with('success', __('سبق تسجيل الحضور'));
        }

        return back()->with('success', __('تم تسجيل الحضور'));
    }

    public function checkOut(Request $request, SiteVisit $visit)
    {
        $facility = $this->facility();
        abort_unless($visit->facility_id === $facility->id, 404);
        abort_unless($visit->user_id == $request->user()->id || \App\Support\FacilityAccess::can($request->user(), 'contracting.visits.manage'), 403);
        if ($visit->status === 'completed') {
            return back()->with('success', __('سبق إنهاء الزيارة'));
        }
        abort_unless($visit->status === 'checked_in', 422, __('الزيارة ليست قيد التنفيذ'));
        abort_unless($visit->check_in_at, 422, __('لا يمكن تسجيل الانصراف قبل الحضور'));

        $data = $request->validate([
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'report' => 'nullable|string|max:2000',
        ]);

        $checkOutAt = now();
        abort_if($checkOutAt->lt($visit->check_in_at), 422, __('وقت الانصراف لا يمكن أن يسبق وقت الحضور'));

        $changed = $visit->newQuery()->whereKey($visit->id)->where('status', 'checked_in')->update([
            'status' => 'completed',
            'check_out_at' => $checkOutAt,
            'check_out_lat' => $data['lat'] ?? null,
            'check_out_lng' => $data['lng'] ?? null,
            'duration_minutes' => (int) $visit->check_in_at->diffInMinutes($checkOutAt),
            'report' => $data['report'] ?? null,
        ]);

        if (!$changed) {
            abort_unless($visit->refresh()->status === 'completed', 422, __('الزيارة ليست قيد التنفيذ'));
            return back()->with('success', __('سبق إنهاء الزيارة'));
        }

        return back()->with('success', __('تم إنهاء الزيارة'));
    }

    public function cancel(SiteVisit $visit)
    {
        $facility = $this->facility();
        abort_unless($visit->facility_id === $facility->id, 404);

        $changed = $visit->newQuery()->whereKey($visit->id)->where('status', 'planned')->update(['status' => 'cancelled']);
        abort_unless($changed || $visit->refresh()->status === 'cancelled', 422, __('يمكن إلغاء زيارة مجدولة فقط'));

        return back()->with('success', __('تم إلغاء الزيارة'));
    }
}
