<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Task;
use App\Models\User;
use App\Models\Invoice;
use App\Models\Booking;
use Carbon\Carbon;

class FacilityTaskController extends Controller
{
    /**
     * Display a listing of tasks related to the facility (created by or assigned to facility users).
     */
    public function index(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.create');
        }

        $query = $facility->tasks()->with(['users', 'createdBy', 'translations', 'project.translations']);
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }
        // Members limited to their projects see those projects' tasks and tasks given to them
        if (($scopeIds = \App\Support\FacilityAccess::visibleProjectIds($request->user())) !== null) {
            $query->where(fn ($q) => $q->whereIn('product_id', $scopeIds ?: [0])
                ->orWhereHas('users', fn ($u) => $u->where('users.id', $request->user()->id)));
        }
        // The counters and their links use the same visible projects and dates.
        $base = clone $query;
        $today = Carbon::today();
        $groups = [
            'open' => (clone $base)->whereIn('status', ['open', 'assigned', 'in_progress']),
            'done_week' => (clone $base)->where('status', 'done')->where('updated_at', '>=', $today->copy()->startOfWeek()),
            'overdue' => (clone $base)->whereDate('deadline', '<', $today)->whereNotIn('status', ['done', 'cancelled']),
            'due_today' => (clone $base)->whereDate('deadline', $today)->whereNotIn('status', ['done', 'cancelled']),
        ];
        $kpis = ['total' => $base->count()];
        foreach ($groups as $key => $group) {
            $kpis[$key] = $group->count();
        }
        $groupKey = $request->query('group');
        if (is_string($groupKey) && isset($groups[$groupKey])) {
            $query = clone $groups[$groupKey];
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $needle = (string) $request->string('search')->trim();
            $term = '%' . $needle . '%';
            // Built-in types are stored as codes (maintenance) but shown by name (صيانة): match the shown name too
            $labels = __('enums.task_type');
            $typeCodes = is_array($labels)
                ? array_keys(array_filter($labels, fn ($label) => is_string($label) && mb_stripos($label, $needle) !== false))
                : [];
            $query->where(fn ($q) => $q->where('type', 'like', $term)
                ->when($typeCodes, fn ($q) => $q->orWhereIn('type', $typeCodes))
                ->orWhereHas('translations', fn ($t) => $t->where('name', 'like', $term)->orWhere('description', 'like', $term)));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }
        if ($request->filled('assignee_id')) {
            $query->whereHas('users', function ($q) use ($request) {
                $q->where('users.id', $request->assignee_id);
            });
        }

        $tasks = $query->latest()->paginate(15)->withQueryString();
        $assignees = $facility->staff()->get(['users.id','users.name','users.email']);

        // Workload per assignee (open tasks)
        $workload = [];
        foreach ($assignees as $a) {
            $count = (int) (clone $groups['open'])->whereHas('users', function($q) use ($a){ $q->where('users.id', $a->id); })
                ->count();
            $workload[] = ['id'=>$a->id,'name'=>$a->name,'open_tasks'=>$count];
        }

        return view('facility.tasks.index', compact('tasks','assignees','kpis','workload'));
    }

    /**
     * Show the form for creating a new task.
     */
    public function create()
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.create');
        }
        $assignees = $facility->staff()->get(['users.id','users.name']);
        $projects = $this->facilityProjects($facility);
        return view('facility.tasks.create', compact('assignees', 'projects'));
    }

    /**
     * Store a newly created task in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'type' => 'required|string|max:255',
            'status' => 'required|string|in:open,assigned,in_progress,done,cancelled',
            'priority' => 'required|string|in:low,medium,high',
            'deadline' => 'nullable|date',
            'assignees' => 'nullable|array',
            'assignees.*' => ['integer', \Illuminate\Validation\Rule::in($request->user()->facilities()->first()?->staff()->pluck('users.id')->all() ?? [])],
            'product_id' => 'nullable|integer',
            'translations' => 'nullable|array',
            'translations.*.locale' => 'required_with:translations|string|in:' . implode(',', array_keys(config('locales.available'))) . '|distinct',
            'translations.*.name' => 'nullable|string|max:255',
            'translations.*.description' => 'nullable|string',
        ]);

        $task = Task::create([
            'product_id' => $this->projectIdFor($request),
            'type' => $request->type,
            'status' => $request->status,
            'priority' => $request->priority,
            'deadline' => $request->deadline,
            'created_by' => Auth::id(),
        ]);

        $this->syncTranslations($task, $request->input('translations', []));
        $this->syncAssignees($task, $request->input('assignees', []));

        return redirect()->route('facility.tasks.index')->with('success', __('تم إنشاء المهمة بنجاح'));
    }

    /**
     * Quick create a task from index with minimal inputs.
     */
    public function quickStore(Request $request)
    {
        $request->validate([
            'type' => 'required|string|max:255',
            'status' => 'nullable|string|in:open,assigned,in_progress,done,cancelled',
            'priority' => 'nullable|string|in:low,medium,high',
            'deadline' => 'nullable|date',
            'assignees' => 'nullable|array',
            'assignees.*' => ['integer', \Illuminate\Validation\Rule::in($request->user()->facilities()->first()?->staff()->pluck('users.id')->all() ?? [])],
            'product_id' => 'nullable|integer',
            'translations' => 'nullable|array',
            'translations.*.locale' => 'required_with:translations|string|in:' . implode(',', array_keys(config('locales.available'))) . '|distinct',
            'translations.*.name' => 'nullable|string|max:255',
            'translations.*.description' => 'nullable|string',
        ]);

        $task = Task::create([
            'product_id' => $this->projectIdFor($request),
            'type' => $request->type,
            'status' => $request->input('status', 'open'),
            'priority' => $request->input('priority', 'medium'),
            'deadline' => $request->deadline,
            'created_by' => Auth::id(),
        ]);

        $this->syncTranslations($task, $request->input('translations', []));
        $this->syncAssignees($task, $request->input('assignees', []));

        return redirect()->route('facility.tasks.index')->with('success', __('تمت إضافة مهمة سريعة'));
    }

    /**
     * Show the form for editing the specified task.
     */
    public function show(Task $task)
    {
        $this->ensureTaskBelongsToFacility($task);
        if (\App\Support\FacilityAccess::can(Auth::user(), 'tasks.edit')) {
            return redirect()->route('facility.tasks.edit', $task);
        }
        // assignees (and read-only members) see the task and move its status, without editing it
        $task->load(['users', 'translations', 'project.translations', 'createdBy']);

        return view('facility.tasks.show', compact('task'));
    }

    public function edit(Task $task)
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.create');
        }
        $this->ensureTaskBelongsToFacility($task);
        $assignees = $facility->staff()->get(['users.id','users.name']);
        $task->load(['users', 'translations']);
        $projects = $this->facilityProjects($facility);
        return view('facility.tasks.edit', compact('task','assignees','projects'));
    }

    /**
     * Update the specified task in storage.
     */
    public function update(Request $request, Task $task)
    {
        $this->ensureTaskBelongsToFacility($task);

        $request->validate([
            'type' => 'required|string|max:255',
            'status' => 'required|string|in:open,assigned,in_progress,done,cancelled',
            'priority' => 'required|string|in:low,medium,high',
            'deadline' => 'nullable|date',
            'assignees' => 'nullable|array',
            'assignees.*' => ['integer', \Illuminate\Validation\Rule::in($request->user()->facilities()->first()?->staff()->pluck('users.id')->all() ?? [])],
            'product_id' => 'nullable|integer',
            'translations' => 'nullable|array',
            'translations.*.locale' => 'required_with:translations|string|in:' . implode(',', array_keys(config('locales.available'))) . '|distinct',
            'translations.*.name' => 'nullable|string|max:255',
            'translations.*.description' => 'nullable|string',
        ]);

        $task->update([
            'product_id' => $this->projectIdFor($request),
            'type' => $request->type,
            'status' => $request->status,
            'priority' => $request->priority,
            'deadline' => $request->deadline,
        ]);

        $this->syncTranslations($task, $request->input('translations', []));
        $this->syncAssignees($task, $request->input('assignees', []));

        return redirect()->route('facility.tasks.index')->with('success', __('تم تحديث المهمة بنجاح'));
    }

    /**
     * Remove the specified task from storage.
     */
    /** The facility's top-level projects, for the task form's project picker. */
    private function facilityProjects($facility)
    {
        return \App\Support\FacilityAccess::scopeProjects(\App\Models\Product::where('facility_id', $facility->id))
            ->projects()
            ->with('translations')
            ->latest()
            ->get();
    }

    /** product_id from the request, only if it is one of this facility's projects. */
    private function projectIdFor(Request $request): ?int
    {
        if (!$request->filled('product_id')) {
            return null;
        }
        $facility = Auth::user()->facilities()->first();

        return \App\Support\FacilityAccess::scopeProjects(\App\Models\Product::where('facility_id', $facility?->id))
            ->projects()
            ->whereKey($request->product_id)
            ->value('id');
    }

    /**
     * Change only the status from the list (e.g. "mark done") without opening the edit form.
     */
    public function updateStatus(Request $request, Task $task)
    {
        $this->ensureTaskBelongsToFacility($task);
        // without task management rights an assignee can only start or finish their task
        $allowed = \App\Support\FacilityAccess::can(Auth::user(), 'tasks.edit') ? 'open,assigned,in_progress,done,cancelled' : 'in_progress,done';
        $request->validate(['status' => 'required|string|in:' . $allowed]);
        $task->update(['status' => $request->status]);

        return back()->with('success', __('تم تحديث حالة المهمة'));
    }

    /**
     * Save the task name/description per locale in task_translations
     * (base table + translations table, like the other models).
     */
    private function syncAssignees(Task $task, array $assignees): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($task, $assignees) {
            $changes = $task->users()->sync($assignees);
            foreach ($task->users()->whereIn('users.id', $changes['attached'])->get() as $employee) {
                $employee->notify(new \App\Notifications\GenericNotification(
                    'task.assigned', __('أسندت إليك مهمة').': '.($task->getTranslatedName() ?: '#'.$task->id),
                    ['url' => route('facility.tasks.show', $task)]
                ));
            }
        });
    }

    private function syncTranslations(Task $task, array $translations): void
    {
        foreach ($translations as $t) {
            if (empty($t['locale'])) {
                continue;
            }
            if (blank($t['name'] ?? null) && blank($t['description'] ?? null)) {
                $task->translations()->where('locale', $t['locale'])->delete();
                continue;
            }
            \App\Models\TaskTranslation::updateOrCreate(
                ['task_id' => $task->id, 'locale' => $t['locale']],
                ['name' => $t['name'] ?? null, 'description' => $t['description'] ?? null]
            );
        }
    }

    /**
     * A task belongs to the facility when its creator or one of its assignees is a facility member.
     */
    private function ensureTaskBelongsToFacility(Task $task): void
    {
        $facility = Auth::user()->facilities()->first();
        abort_unless($facility, 404);
        $memberIds = $facility->users()->pluck('users.id');
        $belongs = $memberIds->contains($task->created_by)
            || $task->users()->whereIn('users.id', $memberIds)->exists();
        abort_unless($belongs, 404);
    }

    public function destroy(Task $task)
    {
        $this->ensureTaskBelongsToFacility($task);
        $task->delete();
        return redirect()->route('facility.tasks.index')->with('success', __('تم حذف المهمة بنجاح'));
    }

    /**
     * Generate reminder tasks (no DB schema changes):
     * - Overdue invoices
     * - Due today invoices
     * - Today's bookings
     */
    public function generateReminders(Request $request)
    {
        $facility = Auth::user()->facilities()->first();
        if (!$facility) {
            return redirect()->route('facility.tasks.index')->with('error', __('لا توجد منشأة مرتبطة'));
        }

        $today = Carbon::today();
        $created = 0;

        // Overdue invoices (due_date < today and unpaid)
        if (method_exists($facility, 'invoices')) {
            $overdue = $facility->invoices()
                ->whereDate('due_date', '<', $today)
                ->whereNotIn('status', ['draft', 'paid', 'cancelled'])
                ->limit(200)
                ->get();

            foreach ($overdue as $inv) {
                $type = 'تذكير فاتورة متأخرة #' . $inv->id;
                if (!Task::where('type', $type)->whereDate('created_at', $today)->exists()) {
                    Task::create([
                        'type' => $type,
                        'status' => 'open',
                        'priority' => 'high',
                        'deadline' => $today,
                        'created_by' => Auth::id(),
                    ]);
                    $created++;
                }
            }

            // Due today invoices
            $dueToday = $facility->invoices()
                ->whereDate('due_date', '=', $today)
                ->whereNotIn('status', ['draft', 'paid', 'cancelled'])
                ->limit(200)
                ->get();

            foreach ($dueToday as $inv) {
                $type = 'تذكير فاتورة مستحقة اليوم #' . $inv->id;
                if (!Task::where('type', $type)->whereDate('created_at', $today)->exists()) {
                    Task::create([
                        'type' => $type,
                        'status' => 'open',
                        'priority' => 'medium',
                        'deadline' => $today,
                        'created_by' => Auth::id(),
                    ]);
                    $created++;
                }
            }
        }

        // Today's bookings
        if (method_exists($facility, 'bookings')) {
            $bookingsToday = $facility->bookings()
                ->whereDate('preferred_date', $today)
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->limit(200)
                ->get();

            foreach ($bookingsToday as $bk) {
                $type = 'متابعة حجز اليوم #' . $bk->id;
                if (!Task::where('type', $type)->whereDate('created_at', $today)->exists()) {
                    Task::create([
                        'type' => $type,
                        'status' => 'open',
                        'priority' => 'medium',
                        'deadline' => $today,
                        'created_by' => Auth::id(),
                    ]);
                    $created++;
                }
            }
        }

        return redirect()->route('facility.tasks.index')->with('success', __('تم توليد ') . $created . ' مهام تذكير');
    }
}
