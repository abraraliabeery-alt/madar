<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The phone-first entry point for site staff (الميدان): pick a project, then one tap to the daily
 * report, quality & safety, material submittals, material issue, my visits and my work. Every tile
 * is shown only if the member may open it.
 */
class FacilityFieldController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $facility = $user->mainFacility() ?? abort(404);
        $projects = FacilityAccess::scopeProjects(Product::where('facility_id', $facility->id)->projects()->where('is_active', true))
            ->with('translations')->latest('id')->limit(100)->get();
        $project = $projects->firstWhere('id', (int) $request->input('project', session('field.project')))
            ?? ($projects->count() === 1 ? $projects->first() : null);
        if ($project) {
            session(['field.project' => $project->id]);
        }

        $isContractor = (bool) $facility->isContractor() || $facility->facilityCategory?->platform_mode === 'lifecycle';
        // $also: the permission of the page tab itself (the site page opens with any one of its tabs)
        $tile = fn (string $route, array $params, string $icon, string $label, string $color, ?string $also = null) => FacilityAccess::allows($user, $route, 'GET') && \Illuminate\Support\Facades\Route::has($route) && (!$also || FacilityAccess::can($user, $also))
            ? ['url' => route($route, $params), 'icon' => $icon, 'label' => __($label), 'color' => $color] : null;

        $projectTiles = $project && $isContractor ? array_values(array_filter([
            $tile('facility.projects.site', [$project, 'tab' => 'daily'], 'fa-clipboard-list', 'التقرير اليومي', 'bg-indigo-600', 'site.daily.view'),
            $tile('facility.projects.site', [$project, 'tab' => 'hse'], 'fa-helmet-safety', 'الحوادث والفحوصات', 'bg-red-600', 'hse.view'),
            $tile('facility.submittals.create', ['product_id' => $project->id], 'fa-clipboard-check', 'طلب اعتماد مادة', 'bg-teal-600'),
            $tile('facility.submittals.index', ['product_id' => $project->id], 'fa-list-check', 'اعتمادات المواد', 'bg-teal-700'),
        ])) : [];
        $generalTiles = array_values(array_filter([
            $isContractor ? $tile('facility.visits.mine', [], 'fa-location-dot', 'زياراتي', 'bg-amber-600') : null,
            $tile('facility.users.employee-dashboard', [], 'fa-user-check', 'أعمالي', 'bg-slate-700'),
            $isContractor ? $tile('facility.procurement.inventory', [], 'fa-dolly', 'صرف مواد للموقع', 'bg-emerald-700') : null,
            $tile('facility.tasks.index', [], 'fa-list-ul', 'المهام', 'bg-sky-700'),
            $tile('facility.notifications', [], 'fa-bell', 'الإشعارات', 'bg-gray-700'),
        ]));

        return view('facility.field.index', compact('projects', 'project', 'projectTiles', 'generalTiles'));
    }
}
