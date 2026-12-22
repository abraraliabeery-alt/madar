<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The company's own roles: the owner names them, ticks their permissions
 * (from the shared permissions table) and assigns them to the team.
 */
class FacilityRoleController extends Controller
{
    private function facility()
    {
        return Auth::user()->facilities()->firstOrFail();
    }

    private function own(Role $role): Role
    {
        abort_unless((int) $role->facility_id === (int) $this->facility()->id, 404);

        return $role;
    }

    private function rules(int $facilityId, ?int $ignoreId = null): array
    {
        return \App\Support\Translations::rules(['display_name', 'description']) + [
            'name' => [
                'required_without:translations', 'nullable', 'string', 'max:60',
                Rule::notIn(FacilityAccess::RESERVED_ROLE_NAMES),
                Rule::unique('roles', 'name')->where('facility_id', $facilityId)->ignore($ignoreId),
            ],
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::in(array_keys(FacilityAccess::CATALOG))],
        ];
    }

    /** The role key: the typed name, else the first translated display name. */
    private function nameFrom(array $data, int $facilityId, ?Role $role = null): string
    {
        if ($role && !isset($data['name'])) {
            return $role->name;
        }
        $name = trim((string) ($data['name'] ?? collect($data['translations'] ?? [])->pluck('display_name')->filter()->first() ?? ''));
        if (!isset($data['name'])) {
            $taken = Role::where('facility_id', $facilityId)->where('name', $name)->when($role, fn ($q) => $q->where('id', '!=', $role->id))->exists();
            if ($name === '' || $taken || in_array($name, FacilityAccess::RESERVED_ROLE_NAMES, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['translations' => __('اسم الدور مستخدم أو غير صالح')]);
            }
        }

        return $name;
    }

    private function syncPermissions(Role $role, array $names): void
    {
        $before = $role->permissions()->pluck('permissions.name')->sort()->values()->all();
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id')->all();
        $role->permissions()->sync($ids);
        $after = DB::table('permissions')->whereIn('id', $ids)->pluck('name')->sort()->values()->all();
        if ($before !== $after) {
            $label = fn ($list) => array_map(fn ($p) => FacilityAccess::CATALOG[$p][0] ?? $p, $list);
            \App\Support\AuditTrail::event((int) $role->facility_id, $role, null, 'permissions',
                ['permissions' => $label(array_values(array_diff($before, $after)))],
                ['permissions' => $label(array_values(array_diff($after, $before)))]);
        }
    }

    public function index()
    {
        $facility = $this->facility();
        FacilityAccess::ensureCatalog();
        $roles = Role::where('facility_id', $facility->id)->with('permissions')->orderBy('name')->get();
        $members = DB::table('user_facility_role')->where('facility_id', $facility->id)
            ->selectRaw('role_id, count(*) c')->groupBy('role_id')->pluck('c', 'role_id');
        $labels = DB::table('permission_translations')->whereIn('name', array_keys(FacilityAccess::CATALOG))
            ->where('locale', app()->getLocale())->pluck('display_name', 'name');
        $limits = \App\Models\ApprovalLimit::where('facility_id', $facility->id)->get()
            ->groupBy('role_id')->map(fn ($rows) => $rows->pluck('max_amount', 'document_type'));

        return view('facility.roles.index', compact('roles', 'members', 'labels', 'limits'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility->id) + ['template' => ['nullable', Rule::in(array_keys(FacilityAccess::TEMPLATES))]]);
        FacilityAccess::ensureCatalog();
        $data['name'] = $this->nameFrom($data, $facility->id);
        $role = Role::create(['facility_id' => $facility->id, 'name' => $data['name'], 'is_active' => true]);
        \App\Support\Translations::sync($role, $data['translations'] ?? null, ['display_name', 'description']);
        $names = $data['permissions'] ?? (!empty($data['template']) ? FacilityAccess::templatePermissions($data['template']) : []);
        $this->syncPermissions($role, $names);

        return redirect()->route('facility.roles.index', ['open' => $role->id])->with('success', __('تم إنشاء الدور') . ': ' . $role->name);
    }

    public function update(Request $request, Role $role)
    {
        $role = $this->own($role);
        $data = $request->validate($this->rules($role->facility_id, $role->id));
        $data['name'] = $this->nameFrom($data, (int) $role->facility_id, $role);
        $role->update(['name' => $data['name']]);
        \App\Support\Translations::sync($role, $data['translations'] ?? null, ['display_name', 'description']);
        $this->syncPermissions($role, $data['permissions'] ?? []);
        FacilityAccess::flush();

        return redirect()->route('facility.roles.index')->with('success', __('تم حفظ صلاحيات الدور') . ': ' . $role->name);
    }

    /** Large-company controls of a role: which projects its members see, and their approval limits. */
    public function updateControls(Request $request, Role $role)
    {
        $role = $this->own($role);
        $data = $request->validate([
            'project_scope' => 'required|in:all,assigned',
            'limits' => 'nullable|array',
            'limits.*' => 'nullable|numeric|min:0|max:9999999999',
        ]);
        $role->update(['project_scope' => $data['project_scope']]);

        foreach (array_keys(\App\Support\ApprovalChain::TYPES) as $type) {
            $value = $data['limits'][$type] ?? null;
            $row = \App\Models\ApprovalLimit::where('role_id', $role->id)->where('document_type', $type)->first();
            if ($value === null || $value === '') {
                // Empty = no limit for this document type
                $row?->delete();
            } elseif ($row) {
                $row->update(['max_amount' => $value]);
            } else {
                \App\Models\ApprovalLimit::create(['facility_id' => $role->facility_id, 'role_id' => $role->id, 'document_type' => $type, 'max_amount' => $value]);
            }
        }
        FacilityAccess::flush();

        return redirect()->route('facility.roles.index', ['open' => $role->id])->with('success', __('تم حفظ ضوابط الدور') . ': ' . $role->name);
    }

    public function destroy(Role $role)
    {
        $role = $this->own($role);
        $count = DB::table('user_facility_role')->where('role_id', $role->id)->count();
        abort_if($count > 0, 422, __('الدور مسند لموظفين') . ' (' . $count . '). ' . __('انقلهم لدور آخر أولا.'));
        $role->permissions()->detach();
        \App\Models\ApprovalLimit::where('role_id', $role->id)->get()->each->delete();
        $role->delete();

        return redirect()->route('facility.roles.index')->with('success', __('تم حذف الدور'));
    }
}
