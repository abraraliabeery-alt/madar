<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Support\Wathq\WathqLookup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/** "Verify at Wathq" button on customer / supplier forms: returns the registration and national address as JSON. */
class WathqController extends Controller
{
    /** Until this feature's migrations run, its pages show a notice instead of failing. */
    public function __construct()
    {
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':integration_connections,wathq_verifications');
    }

    public function lookup(Request $request)
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        $data = $request->validate(['cr' => 'required|string|max:20']);
        // every inquiry is billed: cap per company
        $key = 'wathq-lookup:' . $facility->id;
        if (RateLimiter::tooManyAttempts($key, 30)) {
            return response()->json(['ok' => false, 'message' => __('محاولات كثيرة؛ انتظر دقيقة.')], 429);
        }
        RateLimiter::hit($key, 60);
        $res = WathqLookup::lookup($facility->id, $data['cr'], Auth::id());

        return response()->json($res, $res['ok'] ? 200 : 422);
    }
}
