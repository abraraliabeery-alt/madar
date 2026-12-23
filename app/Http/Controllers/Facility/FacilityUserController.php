<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Role;
use App\Models\Facility;
use App\Models\Product;
use App\Models\Booking;
use App\Models\UserFacilityRole;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FacilityUserController extends Controller
{
    /**
     * لوحة الموظف الحالي: عرض ملخص عقاراته وأدائه داخل المنشأة
     */
    public function employeeDashboard(Request $request)
    {
        $user = Auth::user();
        $facility = $user->facilities()->first();

        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // التحقق من أن المستخدم جزء من هذه المنشأة
        if (!$facility->users()->where('user_id', $user->id)->exists()) {
            abort(403, __('غير مسموح بالوصول'));
        }

        // شركات المقاولات: مساحة عمل الفرد (مهامي، زياراتي، مشاريعي، وثائقي)
        if ($facility->isContractor()) {
            return $this->contractingWorkspace($facility, $user);
        }

        // عقارات الموظف كموظف مسؤول
        $productsQuery = $facility->products()
            ->where('seller_user_id', $user->id)
            ->with(['owner', 'category'])
            ->withCount('bookings');

        $totalProducts = (clone $productsQuery)->count();

        // عقارات تحتاج تحسين باستخدام منطق مبسط:
        // أي عقار بدون صورة رئيسية أو بدون إحداثيات موقع
        $needsAttentionQuery = (clone $productsQuery)->where(function($q) {
            $q->whereNull('main_image')
              ->orWhere('main_image', '=','')
              ->orWhereNull('latitude')
              ->orWhereNull('longitude');
        });

        $needsAttentionCount = (clone $needsAttentionQuery)->count();

        // إجمالي الحجوزات لعقارات الموظف
        // bookings_count هو alias ناتج عن withCount وليست خانة فعلية في قاعدة البيانات،
        // لذلك نجمعه على مستوى الـ Collection بدلا من SUM في الاستعلام.
        $totalBookings = (int) (clone $productsQuery)->get()->sum('bookings_count');

        // مجموع المشاهدات لعقارات الموظف (إن وجدت)
        $totalViews = (int) (clone $productsQuery)->sum('views_count');

        // تحميل قائمة العقارات للعرض في الجدول
        $products = $productsQuery
            ->orderByDesc('created_at')
            ->paginate(15)
            ->appends($request->query());

        $stats = [
            'total_products' => $totalProducts,
            'needs_attention' => $needsAttentionCount,
            'total_bookings' => $totalBookings,
            'total_views' => $totalViews,
        ];

        // the member's own work first: open tasks given to them, and approvals they raised that are still waiting
        $openTasks = \App\Models\Task::whereHas('users', fn ($q) => $q->where('users.id', $user->id))
            ->whereNotIn('status', ['done', 'cancelled']);
        $today = today();
        // late first, then due today, then by priority and deadline
        $myTasks = (clone $openTasks)->with(['translations', 'project.translations'])
            ->orderByRaw('CASE WHEN deadline IS NOT NULL AND DATE(deadline) < ? THEN 0 WHEN DATE(deadline) = ? THEN 1 ELSE 2 END', [$today->toDateString(), $today->toDateString()])
            ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")
            ->orderByRaw('deadline is null')->orderBy('deadline')->limit(10)->get();
        $myPendingApprovals = \App\Models\Approval::where('requested_by', $user->id)->where('status', 'pending')->latest('id')->limit(5)->get();
        // approvals waiting on this member's decision (same rule as the approvals page)
        $toDecide = \App\Models\Approval::where('facility_id', $facility->id)->where('status', 'pending')
            ->whereIn('type', array_keys(\App\Support\ApprovalChain::TYPES))->get()
            ->filter(fn ($a) => \App\Support\ApprovalChain::canDecide($user, $a))->count();
        $today_kpis = [
            'open' => (clone $openTasks)->count(),
            'overdue' => (clone $openTasks)->whereDate('deadline', '<', $today)->count(),
            'due_today' => (clone $openTasks)->whereDate('deadline', $today)->count(),
            'high' => (clone $openTasks)->where('priority', 'high')->count(),
            'to_decide' => $toDecide,
        ];

        return view('facility.users.employee-dashboard', compact('facility', 'user', 'stats', 'products', 'myTasks', 'myPendingApprovals', 'today_kpis'));
    }

    /**
     * عرض قائمة مستخدمي المنشأة
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $query = $facility->users()->with(['roles']);

        // فلترة حسب الدور
        if ($request->has('role_id') && $request->role_id) {
            $query->whereHas('roles', function ($q) use ($request) {
                $q->where('roles.id', $request->role_id);
            });
        }

        // البحث
        if ($request->has('search') && $request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%')
                  ->orWhere('phone_number', 'like', '%' . $request->search . '%');
            });
        }

        $users = $query->paginate(15);
        $roles = $facility->roles;
        $availableRoles = Role::where('facility_id', $facility->id)->get();

        return view('facility.users.index', compact('users', 'roles', 'availableRoles', 'facility'));
    }

    /**
     * عرض صفحة إضافة مستخدم جديد
     */
    public function create()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // Each company names its own roles: send the owner to create the first one
        $roles = $facility->roles;
        if ($roles->isEmpty()) {
            return redirect()->route('facility.roles.index')
                ->with('success', __('أنشئ أول دور (مثل: مهندس، محاسب) وحدد صلاحياته، ثم أضف موظفيك عليه.'));
        }
        return view('facility.users.create', compact('roles', 'facility'));
    }

    /**
     * إضافة مستخدم موجود إلى المنشأة
     */
    public function addExistingUser(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $request->validate([
            'identifier' => 'required|string|max:255',
            'role_id' => ['required', \Illuminate\Validation\Rule::exists('roles', 'id')->where('facility_id', $facility->id)],
        ]);

        // Find the person by their exact phone or email (the platform's user list is never shown to companies)
        $id = trim((string) $request->identifier);
        $user = User::where('email', $id)->orWhere('phone_number', $id)->orWhere('phone_number', \App\Support\Phone::normalize((string) $id) ?: '-')->first();
        if (!$user) {
            return redirect()->back()->withInput()->withErrors(['identifier' => __('ما لقينا حساب بهذا الجوال أو البريد. تأكد منه، أو أضفه كمستخدم جديد.')]);
        }
        
        // التحقق من أن المستخدم غير موجود في المنشأة
        if ($facility->users()->where('user_id', $user->id)->exists()) {
            return redirect()->back()
                ->with('error', __('المستخدم موجود بالفعل في هذه المنشأة'));
        }

        // إضافة المستخدم إلى المنشأة
        $facility->users()->attach($user->id);

        // تعيين الدور
        UserFacilityRole::create([
            'user_id' => $user->id,
            'facility_id' => $facility->id,
            'role_id' => $request->role_id,
        ]);

        return $this->afterRoleChange(redirect()->route('facility.users.index')
            ->with('success', __('تم إضافة المستخدم بنجاح')), $facility, $user, []);
    }

    /**
     * إنشاء مستخدم جديد وإضافته للمنشأة
     */
    public function store(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $request->validate(\App\Support\Translations::rules(['name', 'info']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone_number' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (\App\Support\Phone::normalize((string) $value) === '') {
                    $fail(__('رقم الجوال غير صحيح'));
                } elseif (\App\Support\Phone::takenBy((string) $value)) {
                    $fail(__('رقم الجوال مستخدم لحساب آخر. كل موظف يدخل برقمه هو.'));
                }
            }],
            'password' => 'required|string|min:8|confirmed',
            'role_id' => ['required', \Illuminate\Validation\Rule::exists('roles', 'id')->where('facility_id', $facility->id)],
            'bank_account' => 'nullable|string',
            'bank_id' => 'nullable|exists:banks,id',
        ]);

        $displayName = $request->name ?: collect($request->input('translations', []))->pluck('name')->filter()->first();
        // The account, its names, its place in the company and its role are saved together or not at all
        // (a failure half-way used to leave an account that belongs to no company)
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $facility, $displayName) {
        // إنشاء المستخدم
        $user = User::create([
            'name' => $displayName,
            'email' => $request->email,
            'phone_number' => \App\Support\Phone::normalize((string) $request->phone_number),
            'password' => Hash::make($request->password),
            'bank_account' => $request->bank_account,
            'bank_id' => $request->bank_id,
            'primary_role' => 'facility_user',
        ]);

        // إضافة المستخدم إلى المنشأة
        if (User::hasNameTranslations()) {
            \App\Support\Translations::sync($user, $request->input('translations'), ['name', 'info']);
        }
        $facility->users()->attach($user->id);

        // تعيين الدور
        UserFacilityRole::create([
            'user_id' => $user->id,
            'facility_id' => $facility->id,
            'role_id' => $request->role_id,
        ]);
        });

        return redirect()->route('facility.users.index')
            ->with('success', __('تم إنشاء المستخدم وإضافته للمنشأة بنجاح'));
    }

    /**
     * عرض تفاصيل المستخدم
     */
    public function show(User $user)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // التحقق من أن المستخدم ينتمي للمنشأة
        if (!$facility->users()->where('user_id', $user->id)->exists()) {
            abort(403, __('غير مسموح بالوصول لهذا المستخدم'));
        }

        $user->load(['roles']);
        $userRoles = $user->roles()->where('user_facility_role.facility_id', $facility->id)->with('permissions', 'translations')->get();

        return view('facility.users.show', compact('user', 'userRoles', 'facility'));
    }

    /**
     * عرض صفحة تعديل المستخدم
     */
    public function edit(User $user)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // التحقق من أن المستخدم ينتمي للمنشأة
        if (!$facility->users()->where('user_id', $user->id)->exists()) {
            abort(403, __('غير مسموح بالوصول لهذا المستخدم'));
        }

        $roles = $facility->roles;
        $userRoles = $user->roles()->where('user_facility_role.facility_id', $facility->id)->pluck('roles.id')->toArray();

        return view('facility.users.edit', compact('user', 'roles', 'userRoles', 'facility'));
    }

    /**
     * تحديث بيانات المستخدم
     */
    public function update(Request $request, User $user)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // التحقق من أن المستخدم ينتمي للمنشأة
        if (!$facility->users()->where('user_id', $user->id)->exists()) {
            abort(403, __('غير مسموح بالوصول لهذا المستخدم'));
        }

        $request->validate(\App\Support\Translations::rules(['name', 'info']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'phone_number' => ['required', 'string', 'max:20', function ($attr, $value, $fail) use ($user) {
                if (\App\Support\Phone::normalize((string) $value) === '') {
                    $fail(__('رقم الجوال غير صحيح'));
                } elseif (\App\Support\Phone::takenBy((string) $value, $user->id)) {
                    $fail(__('رقم الجوال مستخدم لحساب آخر. كل موظف يدخل برقمه هو.'));
                }
            }],
            'password' => 'nullable|string|min:8|confirmed',
            'role_ids' => 'required|array',
            'role_ids.*' => [\Illuminate\Validation\Rule::exists('roles', 'id')->where('facility_id', $facility->id)],
            'bank_account' => 'nullable|string',
            'bank_id' => 'nullable|exists:banks,id',
        ]);

        $userData = [
            'name' => $request->name ?: (collect($request->input('translations', []))->pluck('name')->filter()->first() ?? $user->name),
            'email' => $request->email,
            'phone_number' => \App\Support\Phone::normalize((string) $request->phone_number),
            'bank_account' => $request->bank_account,
            'bank_id' => $request->bank_id,
        ];

        if ($request->password) {
            $userData['password'] = Hash::make($request->password);
        }

        $user->update($userData);
        if (User::hasNameTranslations()) {
            \App\Support\Translations::sync($user, $request->input('translations'), ['name', 'info']);
        }

        // تحديث الأدوار
        $rolesBefore = $this->roleNames((int) $facility->id, (int) $user->id);
        UserFacilityRole::where('user_id', $user->id)
            ->where('facility_id', $facility->id)
            ->delete();

        foreach ($request->role_ids as $roleId) {
            UserFacilityRole::create([
                'user_id' => $user->id,
                'facility_id' => $facility->id,
                'role_id' => $roleId,
            ]);
        }

        return $this->afterRoleChange(redirect()->route('facility.users.index')
            ->with('success', __('تم تحديث بيانات المستخدم بنجاح')), $facility, $user, $rolesBefore);
    }

    /**
     * إزالة المستخدم من المنشأة
     */
    public function removeFromFacility(User $user)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // التحقق من أن المستخدم ينتمي للمنشأة
        if (!$facility->users()->where('user_id', $user->id)->exists()) {
            abort(403, __('غير مسموح بالوصول لهذا المستخدم'));
        }

        // منع إزالة مالك المنشأة
        if ($facility->owner_user_id == $user->id) {
            return redirect()->back()
                ->with('error', __('لا يمكن إزالة مالك المنشأة'));
        }

        // حذف الأدوار
        UserFacilityRole::where('user_id', $user->id)
            ->where('facility_id', $facility->id)
            ->delete();

        // إزالة المستخدم من المنشأة
        $facility->users()->detach($user->id);

        return redirect()->route('facility.users.index')
            ->with('success', __('تم إزالة المستخدم من المنشأة بنجاح'));
    }

    /**
     * حذف المستخدم نهائيا
     */
    public function destroy(User $user)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        // التحقق من أن المستخدم ينتمي للمنشأة
        if (!$facility->users()->where('user_id', $user->id)->exists()) {
            abort(403, __('غير مسموح بالوصول لهذا المستخدم'));
        }

        // منع حذف مالك المنشأة
        if ($facility->owner_user_id == $user->id) {
            return redirect()->back()
                ->with('error', __('لا يمكن حذف مالك المنشأة'));
        }

        // حذف الأدوار
        UserFacilityRole::where('user_id', $user->id)
            ->where('facility_id', $facility->id)
            ->delete();

        // إزالة المستخدم من المنشأة
        $facility->users()->detach($user->id);

        // Work done by this person, or their membership of another company, keeps the account
        if ($user->facilities()->exists() || \App\Support\DeletionGuard::hasRecords($user)) {
            return redirect()->route('facility.users.index')
                ->with('success', __('تمت إزالة المستخدم من المنشأة. بقي حسابه محفوظا لأنه مرتبط بسجلات أو منشأة أخرى.'));
        }

        // حذف المستخدم نهائيا
        $user->delete();

        return redirect()->route('facility.users.index')
            ->with('success', __('تم حذف المستخدم نهائيا بنجاح'));
    }

    /**
     * تعيين دور للمستخدم
     */
    public function assignRole(Request $request, User $user)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $request->validate([
            'role_id' => ['required', \Illuminate\Validation\Rule::exists('roles', 'id')->where('facility_id', $facility->id)],
        ]);

        // التحقق من أن الدور ينتمي للمنشأة
        $role = Role::findOrFail($request->role_id);
        if ($role->facility_id != $facility->id) {
            return redirect()->back()
                ->with('error', __('هذا الدور لا ينتمي لهذه المنشأة'));
        }

        // التحقق من عدم وجود الدور مسبقا
        if (UserFacilityRole::where('user_id', $user->id)
            ->where('facility_id', $facility->id)
            ->where('role_id', $request->role_id)
            ->exists()) {
            return redirect()->back()
                ->with('error', __('المستخدم لديه هذا الدور بالفعل'));
        }

        $rolesBefore = $this->roleNames((int) $facility->id, (int) $user->id);
        UserFacilityRole::create([
            'user_id' => $user->id,
            'facility_id' => $facility->id,
            'role_id' => $request->role_id,
        ]);

        return $this->afterRoleChange(redirect()->back()
            ->with('success', __('تم تعيين الدور بنجاح')), $facility, $user, $rolesBefore);
    }

    /**
     * إلغاء دور من المستخدم
     */
    public function removeRole(User $user, Role $role)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $rolesBefore = $this->roleNames((int) $facility->id, (int) $user->id);
        UserFacilityRole::where('user_id', $user->id)
            ->where('facility_id', $facility->id)
            ->where('role_id', $role->id)
            ->delete();

        return $this->afterRoleChange(redirect()->back()
            ->with('success', __('تم إلغاء الدور بنجاح')), $facility, $user, $rolesBefore);
    }

    /**
     * إحصائيات المستخدمين
     */
    public function statistics()
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $totalUsers = $facility->users()->count();
        $verifiedUsers = $facility->users()
            ->where(fn ($q) => $q->whereNotNull('users.email_verified_at')->orWhereNotNull('users.phone_verified_at'))
            ->count();
        $usersWithAvatar = $facility->users()->whereNotNull('users.profile_picture')->count();

        $stats = [
            'total_users' => $totalUsers,
            'active_users' => $facility->users()->where('users.is_active', true)->count(),
            'inactive_users' => $facility->users()->where('users.is_active', false)->count(),
            'new_users_this_month' => $facility->users()->whereMonth('users.created_at', now()->month)
                ->whereYear('users.created_at', now()->year)->count(),
            'verified_users' => $verifiedUsers,
            'unverified_users' => $totalUsers - $verifiedUsers,
            'verified_percentage' => $totalUsers ? round($verifiedUsers / $totalUsers * 100, 1) : 0,
            'unverified_percentage' => $totalUsers ? round(($totalUsers - $verifiedUsers) / $totalUsers * 100, 1) : 0,
            'users_with_avatar' => $usersWithAvatar,
            'avatar_percentage' => $totalUsers ? round($usersWithAvatar / $totalUsers * 100, 1) : 0,
        ];

        $maleCount = $facility->users()->where('users.gender', 'male')->count();
        $femaleCount = $facility->users()->where('users.gender', 'female')->count();
        $genderStats = [
            'male' => $maleCount,
            'female' => $femaleCount,
            'male_percentage' => $totalUsers ? round($maleCount / $totalUsers * 100, 1) : 0,
            'female_percentage' => $totalUsers ? round($femaleCount / $totalUsers * 100, 1) : 0,
        ];

        $roleStats = DB::table('user_facility_role')
            ->join('roles', 'user_facility_role.role_id', '=', 'roles.id')
            ->where('user_facility_role.facility_id', $facility->id)
            ->selectRaw('roles.name, COUNT(*) as users_count')
            ->groupBy('roles.id', 'roles.name')
            ->get()
            ->map(fn ($r) => tap($r, fn ($x) => $x->percentage = $totalUsers ? round($x->users_count / $totalUsers * 100, 1) : 0));

        $recentUsers = $facility->users()->latest('users.created_at')->take(5)->get();

        $monthlyStats = collect(range(0, 5))->map(function ($i) use ($facility) {
            $date = now()->subMonths($i);
            $count = $facility->users()->whereYear('users.created_at', $date->year)
                ->whereMonth('users.created_at', $date->month)->count();
            return ['month_name' => $date->translatedFormat('F'), 'year' => $date->year, 'new_users' => $count];
        })->reverse()->values();
        $monthlyTotal = max($monthlyStats->sum('new_users'), 1);
        $monthlyStats->transform(fn ($m) => $m + ['percentage' => round($m['new_users'] / $monthlyTotal * 100, 1)]);

        return view('facility.users.statistics', compact('stats', 'roleStats', 'recentUsers', 'monthlyStats', 'genderStats', 'facility'));
    }

    /**
     * تصدير قائمة المستخدمين
     */
    public function export(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        
        if (!$facility) {
            return redirect()->route('facility.onboarding.create')
                ->with('error', __('يجب إنشاء منشأة أولا'));
        }

        $query = $facility->users()->with(['roles']);

        // تطبيق نفس الفلاتر المستخدمة في index
        if ($request->has('role_id') && $request->role_id) {
            $query->whereHas('roles', function ($q) use ($request) {
                $q->where('roles.id', $request->role_id);
            });
        }

        if ($request->has('search') && $request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%')
                  ->orWhere('phone_number', 'like', '%' . $request->search . '%');
            });
        }

        $users = $query->get();

        // هنا يمكن إضافة منطق التصدير (CSV, Excel, PDF)
        // للبساطة، سنعيد البيانات كـ JSON
        return response()->json($users);
    }

    /**
     * "My workspace" for a contracting team member: what is on *my* plate today —
     * my open tasks (late first), my upcoming site visits, the projects I work on,
     * and my own iqama / work-permit expiry if I have an employee file.
     */
    private function contractingWorkspace(Facility $facility, User $user)
    {
        $myTasks = \App\Models\Task::query()
            ->whereHas('users', fn ($q) => $q->where('users.id', $user->id))
            ->whereIn('status', ['open', 'assigned', 'in_progress'])
            ->with(['translations', 'project.translations'])
            ->orderByRaw('deadline IS NULL, deadline')
            ->get();

        $visits = \App\Models\SiteVisit::where('facility_id', $facility->id)
            ->where('user_id', $user->id)
            ->whereIn('status', ['planned', 'checked_in'])
            ->with('product.translations')
            ->orderBy('planned_at')
            ->take(8)
            ->get();

        $employee = \App\Models\Employee::where('facility_id', $facility->id)
            ->where('user_id', $user->id)
            ->with(['translations', 'project.translations'])
            ->first();

        $projectIds = $myTasks->pluck('product_id')
            ->merge($visits->pluck('product_id'))
            ->push($employee?->product_id)
            // and the projects whose team they are on
            ->merge(\Illuminate\Support\Facades\DB::table('product_user_relations')->where('user_id', $user->id)->where('relation_type', \App\Support\FacilityAccess::PROJECT_MEMBER)->pluck('product_id'))
            ->filter()->unique();
        $projects = Product::whereIn('id', $projectIds)
            ->where('facility_id', $facility->id)
            ->with(['translations', 'lifecycleStage.translations'])
            ->get();

        $doneThisWeek = \App\Models\Task::whereHas('users', fn ($q) => $q->where('users.id', $user->id))
            ->where('status', 'done')
            ->where('updated_at', '>=', now()->startOfWeek())
            ->count();

        // Requests waiting for this person's decision (only for roles that may decide)
        $pendingApprovals = \App\Support\FacilityAccess::can($user, 'contracting.approvals.decide')
            ? \App\Models\Approval::where('status', 'pending')
                ->where('approvable_type', Product::class)
                ->whereIn('approvable_id', Product::where('facility_id', $facility->id)->select('id'))
                ->where('requested_by', '!=', $user->id)
                ->latest()->take(8)->get()
            : collect();
        $approvalProjects = Product::whereIn('id', $pendingApprovals->pluck('approvable_id'))->with('translations')->get()->keyBy('id');

        // Amount-based requests (purchase orders, payments...) waiting on this person
        $amountApprovals = \App\Models\Approval::where('facility_id', $facility->id)->where('status', 'pending')
            ->whereIn('type', array_keys(\App\Support\ApprovalChain::TYPES))->get()
            ->filter(fn ($a) => \App\Support\ApprovalChain::canDecide($user, $a))->count();

        return view('facility.dashboard.my_work', compact('facility', 'user', 'myTasks', 'visits', 'employee', 'projects', 'doneThisWeek', 'pendingApprovals', 'approvalProjects', 'amountApprovals'));
    }
    /** Names of the user's roles in this facility. */
    private function roleNames(int $facilityId, int $userId): array
    {
        return \Illuminate\Support\Facades\DB::table('user_facility_role')->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
            ->where('user_facility_role.facility_id', $facilityId)->where('user_facility_role.user_id', $userId)
            ->orderBy('roles.name')->pluck('roles.name')->all();
    }

    /**
     * After a change of someone's roles: write it to the audit log, and warn when one of
     * their roles grants nothing (they would open the dashboard and find every page closed).
     */
    private function afterRoleChange($redirect, $facility, User $user, array $before)
    {
        $after = $this->roleNames((int) $facility->id, (int) $user->id);
        if ($before !== $after) {
            \App\Support\AuditTrail::event((int) $facility->id, $user, null, 'roles', ['roles' => $before], ['roles' => $after]);
        }
        \App\Support\FacilityAccess::flush();
        $empty = Role::where('facility_id', $facility->id)->whereIn('name', $after)->doesntHave('permissions')->pluck('name')->all();
        if ($empty) {
            $redirect->with('warning', __('تنبيه: هذا الدور بلا صلاحيات، فلن يفتح الموظف أي صفحة حتى تحدد صلاحياته:') . ' ' . implode('، ', $empty));
        }

        return $redirect;
    }
}
