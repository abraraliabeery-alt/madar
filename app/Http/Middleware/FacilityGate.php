<?php

namespace App\Http\Middleware;

use App\Support\FacilityAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * Entry to the facility dashboard: platform admins, facility accounts and team
 * members holding a job role in a facility. Each route then needs the
 * permission FacilityAccess maps it to (view for GET, edit for changes).
 */
class FacilityGate
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $member = FacilityAccess::isOwnerLevel($user) || FacilityAccess::isTeamMember($user);
        $routeName = $request->route()?->getName() ?? '';
        $allowed = $member && FacilityAccess::allows($user, $routeName, $request->method());
        // A task is always open to the people it is assigned to: they may read it and move its status
        if (!$allowed && $member && in_array($routeName, ['facility.tasks.show', 'facility.tasks.status'], true)) {
            $task = $request->route('task');
            $allowed = $assignee = $task instanceof \App\Models\Task && $task->users()->where('users.id', $user->id)->exists();
        }

        // Members limited to their assigned projects can't open another project or its documents
        $projectOk = !$allowed || !empty($assignee) || $this->projectAllowed($request, $user);

        // No page opens a record of a company the user doesn't belong to, even if its own check is missing
        if ($allowed && $projectOk) {
            foreach ($request->route()?->parameters() ?? [] as $record) {
                if ($record instanceof \Illuminate\Database\Eloquent\Model && !\App\Support\CompanyIsolation::allows($user, $record)) {
                    abort(404);   // same answer as a record that doesn't exist
                }
            }

            return $next($request);
        }

        $message = !$projectOk
            ? __('هذا المشروع خارج المشاريع المسندة لك. تواصل مع مدير المنشأة.')
            : ($member ? __('دورك لا يسمح بهذه الصفحة. تواصل مع مدير المنشأة.') : __('غير مصرح لك بالوصول لهذه الصفحة'));
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }
        // A member who opened a page outside their role goes back to their own space
        // (straight to the page they land on, so the message is still there when it opens)
        if ($member && $routeName !== 'facility.dashboard') {
            $home = FacilityAccess::isOwnerLevel($user) ? 'facility.dashboard' : 'facility.users.employee-dashboard';

            return redirect()->route($home)->with('error', $message);
        }

        return redirect()->route('home')->with('error', $message);
    }

    /** Every project (or document of a project) named in the URL must be one of the member's projects. */
    private function projectAllowed(Request $request, $user): bool
    {
        if (!FacilityAccess::projectScoped($user)) {
            return true;
        }
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            $projectId = null;
            if ($value instanceof \App\Models\Product) {
                $projectId = $value->projectRoot()?->id ?? $value->id;
            } elseif ($value instanceof \Illuminate\Database\Eloquent\Model) {
                $projectId = $value->getAttribute('product_id');
                // documents tied to a project through their contract (invoices, payments)
                if (!$projectId && $value->getAttribute('contract_id')) {
                    $projectId = \Illuminate\Support\Facades\DB::table('contracts')->where('id', $value->getAttribute('contract_id'))->value('product_id');
                }
            } elseif (in_array($name, ['project', 'product'], true) && is_numeric($value)) {
                $projectId = (int) $value;
            }
            if ($projectId && !FacilityAccess::canSeeProject($user, $projectId)) {
                return false;
            }
        }

        return true;
    }
}
