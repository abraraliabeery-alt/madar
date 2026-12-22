<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ProjectSubmission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "اطرح مشروعك": an owner describes a project without needing an account.
 * The submission waits for the platform's review before anything is published.
 */
class ProjectSubmissionController extends Controller
{
    public function form()
    {
        return view('public.project-submissions.form', [
            'projectTypes' => ProjectSubmission::projectTypes(),
        ]);
    }

    public function store(Request $request)
    {
        // Honeypot: real visitors never fill this hidden field
        if (filled($request->input('website'))) {
            return redirect()->route('public.project-submissions.form')->with('project_submitted', true);
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s\-]{8,20}$/'],
            'email' => 'nullable|email|max:190',
            'city' => 'nullable|string|max:100',
            'project_type' => ['nullable', Rule::in(array_keys(ProjectSubmission::projectTypes()))],
            'title' => 'required|string|max:200',
            'description' => 'required|string|min:20|max:5000',
            'budget' => 'nullable|numeric|min:0|max:9999999999',
            'due_date' => 'nullable|date|after:today',
            'consent' => 'accepted',
        ], [], [
            'name' => __('الاسم'),
            'phone' => __('رقم الجوال'),
            'email' => __('البريد الإلكتروني'),
            'city' => __('المدينة'),
            'project_type' => __('نوع المشروع'),
            'title' => __('عنوان المشروع'),
            'description' => __('وصف المشروع'),
            'budget' => __('الميزانية التقريبية'),
            'due_date' => __('موعد البدء المطلوب'),
            'consent' => __('الموافقة على التواصل'),
        ]);

        unset($data['consent']);

        $submission = ProjectSubmission::create($data + [
            'status' => ProjectSubmission::STATUS_NEW,
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
        ]);

        \App\Services\NotificationService::notifyAdmins(
            'project_submission',
            __('مشروع جديد من مالك') . ': ' . $submission->title . (filled($submission->city) ? ' — ' . $submission->city : ''),
            route('admin.project-submissions.show', $submission)
        );

        return redirect()->route('public.project-submissions.form')->with('project_submitted', true);
    }
}
