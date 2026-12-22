<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Switches the company a user works in when they belong to several companies of a group (الشركة الحالية).
 * The choice lives in the session; User::facilities() puts that company first, so the whole dashboard follows it.
 */
class FacilityCompanySwitchController extends Controller
{
    public function __invoke(Request $request, Facility $company)
    {
        $user = Auth::user();
        $belongs = \Illuminate\Support\Facades\DB::table('facility_user')
            ->where('user_id', $user->id)->where('facility_id', $company->id)->exists();
        abort_unless($belongs, 404);

        $request->session()->put(User::CURRENT_FACILITY_SESSION_KEY, $company->id);
        // anything remembered about the previous company in this session (list filters) no longer applies
        foreach (array_keys($request->session()->get('facility', []) ?: []) as $key) {
            $request->session()->forget('facility.' . $key);
        }

        return redirect()->route('facility.dashboard')
            ->with('success', __('تم الانتقال إلى :company', ['company' => $company->trName()]));
    }
}
