<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Support\ApprovalChain;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Amount-based approval requests: what waits for my decision, and what I asked for. */
class FacilityApprovalController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $facility = FacilityAccess::facilityFor($user);
        abort_unless($facility, 404);
        $types = array_keys(ApprovalChain::TYPES);

        $pending = Approval::where('facility_id', $facility->id)->whereIn('type', $types)->where('status', 'pending')
            ->with(['requester:id,name', 'approvable'])->latest()->get();
        $forMe = $pending->filter(fn ($a) => ApprovalChain::canDecide($user, $a))->values();
        $owner = FacilityAccess::isOwnerLevel($user);
        // The owner sees every open request; others see the ones waiting on them
        $waiting = $owner ? $pending : $forMe;

        $mine = Approval::where('facility_id', $facility->id)->whereIn('type', $types)->where('requested_by', $user->id)
            ->with(['decider:id,name', 'approvable'])->latest()->limit(30)->get();
        $decided = $owner || FacilityAccess::can($user, 'audit.view')
            ? Approval::where('facility_id', $facility->id)->whereIn('type', $types)->where('status', '!=', 'pending')
                ->with(['requester:id,name', 'decider:id,name', 'approvable'])->latest('decided_at')->limit(30)->get()
            : collect();

        return view('facility.approvals.index', compact('waiting', 'forMe', 'mine', 'decided'));
    }

    public function decide(Request $request, Approval $approval)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'notes' => 'nullable|string|max:500',
        ]);
        [$ok, $message] = ApprovalChain::decide(Auth::user(), $approval, $data['decision'], $data['notes'] ?? null);

        return $ok ? back()->with('success', $message) : back()->withErrors($message);
    }
}
