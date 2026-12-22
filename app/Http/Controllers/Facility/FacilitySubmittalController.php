<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\BoqItem;
use App\Models\MaterialSubmittal;
use App\Models\MaterialSubmittalFile;
use App\Models\MaterialSubmittalRevision;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Support\DocumentNumber;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Material submittals (اعتماد المواد): prepare → submit → review (approve / approve as noted /
 * revise & resubmit / reject) → resubmit as a new revision with its own files.
 */
class FacilitySubmittalController extends Controller
{
    private const FILE_RULE = 'file|max:20480|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,dwg,zip';

    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(MaterialSubmittal $submittal): MaterialSubmittal
    {
        abort_unless((int) $submittal->facility_id === (int) $this->facility()->id, 404);
        abort_unless(FacilityAccess::canSeeProject(Auth::user(), $submittal->product_id), 403);

        return $submittal;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $base = FacilityAccess::scopeProjects(MaterialSubmittal::where('facility_id', $facility->id), 'product_id');
        $counts = (clone $base)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $submittals = (clone $base)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', (int) $request->product_id))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%' . $request->q . '%')
                ->orWhere('number', 'like', '%' . $request->q . '%')->orWhere('manufacturer', 'like', '%' . $request->q . '%')))
            ->with(['project.translations', 'boqItem.translations', 'supplier:id,name'])
            ->latest('id')->paginate(20)->withQueryString();
        $projects = $this->projects($facility->id);

        return view('facility.submittals.index', compact('submittals', 'counts', 'projects'));
    }

    public function create(Request $request)
    {
        $facility = $this->facility();
        $projects = $this->projects($facility->id);
        $boqItems = BoqItem::where('facility_id', $facility->id)->whereIn('product_id', $projects->pluck('id'))
            ->with('translations')->orderBy('sort')->orderBy('id')->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->map(fn ($b) => ['id' => $b->id, 'label' => trim(($b->code ? $b->code . ' — ' : '') . Str::limit((string) $b->tr('description'), 80))])->values());
        $suppliers = Supplier::where('facility_id', $facility->id)->active()->orderBy('name')->get(['id', 'name']);

        return view('facility.submittals.create', compact('projects', 'boqItems', 'suppliers'));
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate(\App\Support\Translations::rules(['title', 'description', 'manufacturer']) + [
            'product_id' => ['required', Rule::exists('products', 'id')->where('facility_id', $facility->id)->where(fn ($q) => \App\Models\Product::constrainToProjects($q))],
            'boq_item_id' => ['nullable', Rule::exists('boq_items', 'id')->where('facility_id', $facility->id)->where('product_id', $request->input('product_id'))],
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('facility_id', $facility->id)],
            'title' => 'required_without:translations|nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'manufacturer' => 'nullable|string|max:255',
            'spec_section' => 'nullable|string|max:100',
            'due_date' => 'nullable|date',
            'note' => 'nullable|string|max:5000',
            'files' => 'nullable|array|max:10',
            'files.*' => self::FILE_RULE,
            'submit_now' => 'nullable|boolean',
        ]);
        $data['title'] ??= collect($data['translations'] ?? [])->pluck('title')->filter()->first();
        $data['description'] ??= collect($data['translations'] ?? [])->pluck('description')->filter()->first();
        $data['manufacturer'] ??= collect($data['translations'] ?? [])->pluck('manufacturer')->filter()->first();
        abort_unless(FacilityAccess::canSeeProject(Auth::user(), $data['product_id']), 403);

        $submittal = DB::transaction(function () use ($data, $facility, $request) {
            $submittal = MaterialSubmittal::create([
                'facility_id' => $facility->id,
                'product_id' => $data['product_id'],
                'boq_item_id' => $data['boq_item_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'number' => DocumentNumber::next($facility->id, 'material_submittals', 'number', 'MS'),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'manufacturer' => $data['manufacturer'] ?? null,
                'spec_section' => $data['spec_section'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'status' => 'draft',
                'current_revision' => 0,
                'created_by' => Auth::id(),
            ]);
            \App\Support\Translations::syncFromRequest($submittal, $request, ['title', 'description', 'manufacturer'], 'title');
            $revision = $submittal->revisions()->create(['revision' => 0, 'status' => 'draft', 'note' => $data['note'] ?? null]);
            $this->storeFiles($revision, $request->file('files', []), $submittal->product_id);

            return $submittal;
        });

        if ($request->boolean('submit_now')) {
            $this->doSubmit($submittal);
        }

        return redirect()->route('facility.submittals.show', $submittal)->with('success', __('تم حفظ طلب اعتماد المادة'));
    }

    public function show(MaterialSubmittal $submittal)
    {
        $this->own($submittal)->load(['project.translations', 'boqItem.translations', 'supplier', 'creator:id,name', 'revisions.files', 'revisions.submitter:id,name', 'revisions.reviewer:id,name']);

        return view('facility.submittals.show', compact('submittal'));
    }

    /** Add files to the draft (Rev 0 before it is first submitted). */
    public function addFiles(Request $request, MaterialSubmittal $submittal)
    {
        $this->own($submittal);
        if ($submittal->status !== 'draft') {
            throw ValidationException::withMessages(['files' => __('لا يمكن إضافة ملفات بعد التقديم، أعد التقديم بإصدار جديد')]);
        }
        $request->validate(['files' => 'required|array|min:1|max:10', 'files.*' => self::FILE_RULE]);
        $this->storeFiles($submittal->latestRevision(), $request->file('files', []), $submittal->product_id);

        return back()->with('success', __('تم رفع الملفات'));
    }

    public function submit(MaterialSubmittal $submittal)
    {
        $this->own($submittal);
        if ($submittal->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('تم تقديم هذا الطلب مسبقا')]);
        }
        $this->doSubmit($submittal);

        return back()->with('success', __('تم تقديم الطلب للمراجعة'));
    }

    /** The reviewer's result for the current revision. Anything short of a clean approval needs comments. */
    public function review(Request $request, MaterialSubmittal $submittal)
    {
        $this->own($submittal);
        $data = $request->validate([
            'result' => ['required', Rule::in(MaterialSubmittal::REVIEW_RESULTS)],
            'review_note' => ['nullable', 'string', 'max:5000', Rule::requiredIf(fn () => $request->input('result') !== 'approved')],
        ]);

        DB::transaction(function () use ($submittal, $data) {
            $locked = MaterialSubmittal::whereKey($submittal->id)->lockForUpdate()->first();
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['result' => __('الطلب ليس بانتظار المراجعة')]);
            }
            $locked->latestRevision()->update([
                'status' => $data['result'],
                'review_note' => $data['review_note'] ?? null,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);
            $locked->update(['status' => $data['result']]);
        });

        $this->notify($submittal->fresh(), null, __('نتيجة مراجعة طلب الاعتماد') . ': ' . $submittal->fresh()->statusLabel(), $submittal->created_by);

        return back()->with('success', __('تم تسجيل نتيجة المراجعة'));
    }

    /** After "revise & resubmit" or "rejected": a new revision with its own note and files, sent straight for review. */
    public function resubmit(Request $request, MaterialSubmittal $submittal)
    {
        $this->own($submittal);
        $data = $request->validate([
            'note' => 'required|string|max:5000',
            'files' => 'nullable|array|max:10',
            'files.*' => self::FILE_RULE,
        ]);

        DB::transaction(function () use ($submittal, $data, $request) {
            $locked = MaterialSubmittal::whereKey($submittal->id)->lockForUpdate()->first();
            if (!$locked->canResubmit()) {
                throw ValidationException::withMessages(['note' => __('لا يعاد التقديم إلا بعد الرفض أو طلب التعديل')]);
            }
            $next = $locked->current_revision + 1;
            $revision = $locked->revisions()->create([
                'revision' => $next, 'status' => 'submitted', 'note' => $data['note'],
                'submitted_by' => Auth::id(), 'submitted_at' => now(),
            ]);
            $this->storeFiles($revision, $request->file('files', []), $locked->product_id);
            $locked->update(['current_revision' => $next, 'status' => 'submitted']);
        });
        $this->notify($submittal->fresh(), 'submittals.review', __('طلب اعتماد مادة أعيد تقديمه'));

        return back()->with('success', __('تم إعادة التقديم بإصدار جديد'));
    }

    public function destroy(MaterialSubmittal $submittal)
    {
        $this->own($submittal);
        if ($submittal->status !== 'draft' || $submittal->current_revision > 0) {
            throw ValidationException::withMessages(['status' => __('لا يحذف إلا طلب لم يقدم بعد')]);
        }
        $paths = MaterialSubmittalFile::whereIn('material_submittal_revision_id', $submittal->revisions()->pluck('id'))->pluck('path');
        $submittal->delete();
        Storage::disk('local')->delete($paths->all());

        return redirect()->route('facility.submittals.index')->with('success', __('تم حذف المسودة'));
    }

    public function download(MaterialSubmittalFile $file)
    {
        $submittal = $file->revision?->submittal ?? abort(404);
        $this->own($submittal);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    // ---------------------------------------------------------------------------------------------

    private function projects(int $facilityId)
    {
        return FacilityAccess::scopeProjects(Product::where('facility_id', $facilityId)->projects())->with('translations')->get();
    }

    private function doSubmit(MaterialSubmittal $submittal): void
    {
        DB::transaction(function () use ($submittal) {
            $locked = MaterialSubmittal::whereKey($submittal->id)->lockForUpdate()->first();
            if ($locked->status !== 'draft') {
                return;
            }
            $locked->latestRevision()->update(['status' => 'submitted', 'submitted_by' => Auth::id(), 'submitted_at' => now()]);
            $locked->update(['status' => 'submitted']);
        });
        $this->notify($submittal->fresh(), 'submittals.review', __('طلب اعتماد مادة بانتظار مراجعتك'));
    }

    private function storeFiles(MaterialSubmittalRevision $revision, array $files, int $projectId): void
    {
        foreach ($files as $file) {
            $revision->files()->create([
                'path' => $file->store('submittals/' . $projectId, 'local'),
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime' => $file->getClientMimeType(),
                'size' => (int) $file->getSize(),
                'uploaded_by' => Auth::id(),
            ]);
        }
    }

    /**
     * Notify the company's active members who hold $permission and can see the project
     * (or one user directly when $userId is given), never the actor.
     */
    private function notify(MaterialSubmittal $submittal, ?string $permission, string $label, ?int $userId = null): void
    {
        $facility = \App\Models\Facility::find($submittal->facility_id);
        if (!$facility) {
            return;
        }
        if ($userId) {
            $users = User::where('is_active', true)->whereKey($userId)->get();
        } else {
            $users = $facility->users()->where('is_active', true)->get()->keyBy('id');
            if ($facility->owner_user_id && !$users->has($facility->owner_user_id)) {
                $owner = User::where('is_active', true)->find($facility->owner_user_id);
                $owner && $users->put($owner->id, $owner);
            }
        }
        $message = $label . ' · ' . $submittal->number . ' · ' . $submittal->title;
        $url = route('facility.submittals.show', $submittal, false);
        foreach ($users as $u) {
            if ((int) $u->id === (int) Auth::id()
                || (int) FacilityAccess::facilityFor($u)?->id !== (int) $facility->id
                || ($permission && !FacilityAccess::can($u, $permission))
                || !FacilityAccess::canSeeProject($u, $submittal->product_id)) {
                continue;
            }
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => 'submittal.' . ($permission ?? 'result'),
                'notifiable_type' => $u->getMorphClass(), 'notifiable_id' => $u->id,
                'data' => json_encode(['message' => $message, 'url' => $url, 'urgent' => false], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
