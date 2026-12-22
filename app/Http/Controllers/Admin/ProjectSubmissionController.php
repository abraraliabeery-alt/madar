<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExecutionRequest;
use App\Models\ExecutionRequestTranslation;
use App\Models\Facility;
use App\Models\ProjectSubmission;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Owner-submitted projects ("اطرح مشروعك"). The platform reviews them and publishes
 * each one to the execution marketplace under its own (broker) facility, where its
 * bids are then handled from the facility's existing execution-requests pages.
 */
class ProjectSubmissionController extends Controller
{
    public function index(Request $request)
    {
        $query = ProjectSubmission::query()->with('executionRequest')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $submissions = $query->paginate(20)->withQueryString();

        $stats = [];
        foreach (array_keys(ProjectSubmission::statuses()) as $status) {
            $stats[$status] = ProjectSubmission::where('status', $status)->count();
        }

        return view('admin.project-submissions.index', [
            'submissions' => $submissions,
            'statuses' => ProjectSubmission::statuses(),
            'stats' => $stats,
        ]);
    }

    public function show(ProjectSubmission $projectSubmission)
    {
        $projectSubmission->load('executionRequest.bids');

        return view('admin.project-submissions.show', [
            'submission' => $projectSubmission,
            'statuses' => ProjectSubmission::statuses(),
            'projectTypes' => ProjectSubmission::projectTypes(),
            'facilities' => Facility::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'brokerFacilityId' => (int) Setting::getValue('broker_facility_id', 0),
        ]);
    }

    public function update(Request $request, ProjectSubmission $projectSubmission)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ProjectSubmission::statuses()))],
            'admin_notes' => 'nullable|string|max:5000',
        ]);

        // "published" is set only by publish(); a published project keeps that status
        $isPublished = $projectSubmission->status === ProjectSubmission::STATUS_PUBLISHED;
        abort_if(!$isPublished && $data['status'] === ProjectSubmission::STATUS_PUBLISHED, 422, __('استخدم زر "نشر في السوق" لنشر المشروع.'));
        abort_if($isPublished && $data['status'] !== ProjectSubmission::STATUS_PUBLISHED, 422, __('المشروع منشور في السوق. أغلقه من صفحة طلب التنفيذ أولا.'));

        $projectSubmission->update($data);

        return back()->with('success', __('تم حفظ التعديل'));
    }

    public function publish(Request $request, ProjectSubmission $projectSubmission)
    {
        abort_if($projectSubmission->execution_request_id, 422, __('هذا المشروع منشور مسبقا'));

        $data = $request->validate([
            'facility_id' => ['required', Rule::exists('facilities', 'id')->where('is_active', true)],
            'title' => 'required|string|max:200',
            'description' => 'required|string|max:5000',
            'project_type' => 'nullable|string|max:100',
            'budget' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'remember_facility' => 'nullable|boolean',
        ]);

        $executionRequest = DB::transaction(function () use ($data, $projectSubmission) {
            $executionRequest = ExecutionRequest::create([
                'facility_id' => $data['facility_id'],
                'type' => $data['project_type'] ? (ProjectSubmission::projectTypes()[$data['project_type']] ?? $data['project_type']) : null,
                'status' => 'open',
                'priority' => 'normal',
                'budget_max' => $data['budget'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                // Owner contact details are deliberately not copied here: this record is public
                'data' => [
                    'source' => 'owner_submission',
                    'project_submission_id' => $projectSubmission->id,
                    'city' => $projectSubmission->city,
                    'created_by_user_id' => auth()->id(),
                ],
            ]);

            $locales = array_keys((array) config('locales.available', ['ar' => 'ar'])) ?: ['ar'];
            foreach ($locales as $locale) {
                ExecutionRequestTranslation::create([
                    'execution_request_id' => $executionRequest->id,
                    'locale' => $locale,
                    'title' => $data['title'],
                    'description' => $data['description'],
                ]);
            }

            $projectSubmission->update([
                'status' => ProjectSubmission::STATUS_PUBLISHED,
                'execution_request_id' => $executionRequest->id,
            ]);

            return $executionRequest;
        });

        if ($request->boolean('remember_facility')) {
            Setting::setValue('broker_facility_id', (string) $data['facility_id']);
        }

        return redirect()
            ->route('admin.project-submissions.show', $projectSubmission)
            ->with('success', __('نشر المشروع في سوق المنافسات برقم #:id', ['id' => $executionRequest->id]));
    }
}
