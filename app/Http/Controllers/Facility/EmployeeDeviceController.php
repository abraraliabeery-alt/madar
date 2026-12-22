<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Services\EmployeeWebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeDeviceController extends Controller
{
    public function store(Request $request, EmployeeWebPush $push)
    {
        $endpoint = $request->validate(['endpoint' => 'required|string|max:3000'])['endpoint'];
        abort_unless(EmployeeWebPush::validEndpoint($endpoint), 422);
        abort_unless($push->publicKey(), 503);
        $hash = hash('sha256', $endpoint);
        $user = $request->user();
        // An existing subscription for this account keeps its delivery cursor.
        if (!DB::table('employee_push_devices')->where('endpoint_hash', $hash)->where('user_id', $user->id)->exists()) {
            $now = now()->startOfSecond();
            $ids = $user->unreadNotifications()->where('created_at', $now)->pluck('id');
            DB::table('employee_push_devices')->upsert([[
                'endpoint_hash' => $hash, 'endpoint' => $endpoint, 'user_id' => $user->id,
                'cursor_at' => $now, 'cursor_ids' => $ids->toJson(), 'retry_at' => null,
            ]], ['endpoint_hash'], ['user_id', 'cursor_at', 'cursor_ids', 'retry_at']);
        }
        return response()->noContent();
    }

    public function destroy(Request $request)
    {
        $endpoint = $request->validate(['endpoint' => 'required|string|max:3000'])['endpoint'];
        DB::table('employee_push_devices')->where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $endpoint))->delete();
        return response()->noContent();
    }
}
