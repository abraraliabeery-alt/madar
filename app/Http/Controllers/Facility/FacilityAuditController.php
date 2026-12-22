<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** The company's audit trail: who created, changed or deleted what, when and from where. Read-only. */
class FacilityAuditController extends Controller
{
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->firstOrFail();
        $types = collect(AuditTrail::LABELS)->mapWithKeys(fn ($label, $class) => [class_basename($class) => ['class' => $class, 'label' => __($label)]]);

        $data = $request->validate([
            'user_id' => 'nullable|integer',
            'type' => 'nullable|string|max:60',
            'id' => 'nullable|integer',
            'event' => 'nullable|string|max:40',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $query = AuditLog::where('facility_id', $facility->id)->with('user:id,name,email')->orderByDesc('id');
        if (!empty($data['user_id'])) {
            $query->where('user_id', $data['user_id']);
        }
        if (!empty($data['type']) && isset($types[$data['type']])) {
            $query->where('auditable_type', $types[$data['type']]['class']);
        }
        if (!empty($data['id'])) {
            $query->where('auditable_id', $data['id']);
        }
        if (!empty($data['event']) && isset(AuditTrail::EVENTS[$data['event']])) {
            $query->where('event', $data['event']);
        }
        if (!empty($data['from'])) {
            $query->where('created_at', '>=', $data['from'] . ' 00:00:00');
        }
        if (!empty($data['to'])) {
            $query->where('created_at', '<=', $data['to'] . ' 23:59:59');
        }

        $logs = $query->paginate(50)->withQueryString();
        $userIds = DB::table('audit_logs')->where('facility_id', $facility->id)->whereNotNull('user_id')->distinct()->pluck('user_id');
        $users = \App\Models\User::whereIn('id', $userIds)->orderBy('name')->get(['id', 'name', 'email']);

        return view('facility.audit.index', compact('logs', 'types', 'users'));
    }
}
