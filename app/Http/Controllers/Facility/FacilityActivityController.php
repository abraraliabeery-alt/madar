<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\BusinessActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The company switches its own lines of business on and off. */
class FacilityActivityController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    public function index()
    {
        $facility = $this->facility();
        $activities = BusinessActivity::active()->with('translations')->orderBy('sort')->orderBy('id')->get();
        $enabled = $facility->activities()->pluck('business_activities.id')->all();

        return view('facility.activities.index', compact('activities', 'enabled'));
    }

    public function update(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'activities' => 'nullable|array',
            'activities.*' => ['integer', Rule::exists('business_activities', 'id')->where('is_active', true)],
        ]);

        // An activity the platform has since retired stays as it was; only active ones are toggled here
        $retired = $facility->activities()->where('business_activities.is_active', false)->pluck('business_activities.id')->all();
        $facility->activities()->sync(array_unique(array_merge($data['activities'] ?? [], $retired)));

        return redirect()->route('facility.activities.index')->with('success', __('تم حفظ أنشطة الشركة'));
    }
}
