<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use Illuminate\Http\Request;

/** Who brought whom: every account created from a referral link. */
class AdminReferralController extends Controller
{
    public function index(Request $request)
    {
        $query = Referral::with(['referrer', 'referredUser'])->latest('id');
        if ($request->filled('search')) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('search')) . '%';
            $query->where(fn ($q) => $q->whereHas('referrer', fn ($u) => $u->where('name', 'like', $term)->orWhere('phone_number', 'like', $term))
                ->orWhereHas('referredUser', fn ($u) => $u->where('name', 'like', $term)->orWhere('phone_number', 'like', $term)));
        }
        $referrals = $query->paginate(30)->withQueryString();
        $topReferrers = Referral::selectRaw('referrer_id, count(*) as total')->groupBy('referrer_id')->orderByDesc('total')
            ->with('referrer')->limit(5)->get();

        return view('admin.referrals.index', compact('referrals', 'topReferrers'));
    }
}
