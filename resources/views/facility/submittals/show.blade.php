@extends('facility.layouts.app')

@section('title', $submittal->number)

@section('content')
@php
    $user = auth()->user();
    $canEdit = \App\Support\FacilityAccess::can($user, 'submittals.edit');
    $canReview = \App\Support\FacilityAccess::can($user, 'submittals.review');
    $p = $submittal->project;
    $in = 'w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp
<div class="field-screen p-4 md:p-6 max-w-5xl">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-6">
        <div>
            <a href="{{ route('facility.submittals.index') }}" class="text-sm text-indigo-600 hover:underline">← {{ __('اعتماد المواد') }}</a>
            <h1 class="text-2xl font-bold text-gray-800 mt-1">{{ $submittal->number }} · {{ $submittal->title }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                <span class="px-2.5 py-1 rounded-full text-xs {{ $submittal->statusColor() }}">{{ $submittal->statusLabel() }}</span>
                <span class="text-gray-500">Rev {{ $submittal->current_revision }}</span>
                @if($submittal->is_overdue)<span class="text-red-600 font-semibold">{{ __('متأخر') }}</span>@endif
            </div>
        </div>
        @if($canEdit && $submittal->status === 'draft')
        <div class="flex gap-2">
            <form method="POST" action="{{ route('facility.submittals.submit', $submittal) }}">@csrf
                <button class="px-5 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold">{{ __('تقديم للمراجعة') }}</button></form>
            @if($submittal->current_revision === 0)
            <form method="POST" action="{{ route('facility.submittals.destroy', $submittal) }}" onsubmit="return confirm('{{ __('حذف المسودة؟') }}')">@csrf @method('DELETE')
                <button class="px-5 py-2.5 bg-red-50 text-red-700 rounded-lg text-sm">{{ __('حذف') }}</button></form>
            @endif
        </div>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm mb-6">
        <div><div class="text-gray-500">{{ __('المشروع') }}</div><div class="font-semibold">{{ $p ? (($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? '#' . $p->id) : '—' }}</div></div>
        <div><div class="text-gray-500">{{ __('بند جدول الكميات') }}</div><div class="font-semibold">{{ $submittal->boqItem ? trim(($submittal->boqItem->code ? $submittal->boqItem->code . ' — ' : '') . $submittal->boqItem->tr('description')) : '—' }}</div></div>
        <div><div class="text-gray-500">{{ __('المصنع / العلامة') }}</div><div class="font-semibold">{{ $submittal->manufacturer ?: '—' }}</div></div>
        <div><div class="text-gray-500">{{ __('المورد') }}</div><div class="font-semibold">{{ $submittal->supplier?->name ?? '—' }}</div></div>
        <div><div class="text-gray-500">{{ __('بند المواصفات') }}</div><div class="font-semibold">{{ $submittal->spec_section ?: '—' }}</div></div>
        <div><div class="text-gray-500">{{ __('موعد الاعتماد المطلوب') }}</div><div class="font-semibold">{{ $submittal->due_date?->format('Y-m-d') ?? '—' }}</div></div>
        @if($submittal->description)
        <div class="sm:col-span-2 lg:col-span-3"><div class="text-gray-500">{{ __('الوصف') }}</div><div class="whitespace-pre-line">{{ $submittal->description }}</div></div>
        @endif
    </div>

    @if($canReview && $submittal->status === 'submitted')
    <form method="POST" action="{{ route('facility.submittals.review', $submittal) }}" class="bg-amber-50 border border-amber-200 rounded-lg p-5 mb-6">
        @csrf
        <h2 class="font-bold text-gray-800 mb-3">{{ __('نتيجة المراجعة') }} — Rev {{ $submittal->current_revision }}</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-3">
            @foreach(\App\Models\MaterialSubmittal::REVIEW_RESULTS as $r)
            <label class="flex items-center gap-2 bg-white border rounded-lg px-3 py-3 text-sm cursor-pointer">
                <input type="radio" name="result" value="{{ $r }}" required @checked(old('result') === $r)> {{ __(\App\Models\MaterialSubmittal::STATUSES[$r]) }}
            </label>
            @endforeach
        </div>
        @error('result')<p class="text-red-500 text-xs mb-2">{{ $message }}</p>@enderror
        <textarea name="review_note" rows="3" placeholder="{{ __('ملاحظات المراجع (مطلوبة إلا عند الاعتماد الكامل)') }}" class="{{ $in }}">{{ old('review_note') }}</textarea>
        @error('review_note')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        <button class="mt-3 px-6 py-2.5 bg-gray-800 text-white rounded-lg text-sm font-semibold">{{ __('تسجيل النتيجة') }}</button>
    </form>
    @endif

    @if($canEdit && $submittal->canResubmit())
    <form method="POST" action="{{ route('facility.submittals.resubmit', $submittal) }}" enctype="multipart/form-data" class="bg-indigo-50 border border-indigo-200 rounded-lg p-5 mb-6">
        @csrf
        <h2 class="font-bold text-gray-800 mb-3">{{ __('إعادة التقديم') }} — Rev {{ $submittal->current_revision + 1 }}</h2>
        <textarea name="note" rows="3" required placeholder="{{ __('ما الذي تغير استجابة لملاحظات المراجع؟') }}" class="{{ $in }}">{{ old('note') }}</textarea>
        @error('note')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        <input type="file" name="files[]" multiple class="block w-full text-sm mt-3">
        @error('files.*')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        <button class="mt-3 px-6 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold">{{ __('إعادة التقديم') }}</button>
    </form>
    @endif

    <h2 class="font-bold text-gray-800 mb-3">{{ __('الإصدارات') }}</h2>
    <div class="space-y-4">
        @foreach($submittal->revisions as $rev)
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <div class="font-bold">Rev {{ $rev->revision }}</div>
                <span class="px-2.5 py-1 rounded-full text-xs {{ \App\Models\MaterialSubmittal::STATUS_COLORS[$rev->status] ?? 'bg-gray-100' }}">{{ __(\App\Models\MaterialSubmittal::STATUSES[$rev->status] ?? $rev->status) }}</span>
            </div>
            <div class="text-xs text-gray-500 mb-2">
                @if($rev->submitted_at){{ __('قدمه') }} {{ $rev->submitter?->name ?? '—' }} · {{ $rev->submitted_at->format('Y-m-d H:i') }}@else{{ __('لم يقدم بعد') }}@endif
                @if($rev->reviewed_at) — {{ __('راجعه') }} {{ $rev->reviewer?->name ?? '—' }} · {{ $rev->reviewed_at->format('Y-m-d H:i') }}@endif
            </div>
            @if($rev->note)<p class="text-sm whitespace-pre-line mb-2">{{ $rev->note }}</p>@endif
            @if($rev->review_note)
            <div class="text-sm bg-gray-50 border-r-4 border-amber-400 p-3 rounded mb-2"><div class="text-xs text-gray-500 mb-1">{{ __('ملاحظات المراجع') }}</div><div class="whitespace-pre-line">{{ $rev->review_note }}</div></div>
            @endif
            <div class="flex flex-wrap gap-2">
                @forelse($rev->files as $f)
                <a href="{{ route('facility.submittals.files.download', $f) }}" class="inline-flex items-center gap-1 px-3 py-2 bg-gray-100 rounded-lg text-xs hover:bg-gray-200"><i class="fas fa-paperclip"></i> {{ $f->original_name }}</a>
                @empty
                <span class="text-xs text-gray-400">{{ __('لا توجد مرفقات') }}</span>
                @endforelse
            </div>
            @if($canEdit && $submittal->status === 'draft' && $rev->revision === $submittal->current_revision)
            <form method="POST" action="{{ route('facility.submittals.files.store', $submittal) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2 items-center">
                @csrf
                <input type="file" name="files[]" multiple required class="text-sm">
                <button class="px-4 py-2 bg-gray-800 text-white rounded-lg text-xs">{{ __('رفع') }}</button>
                @error('files')<p class="text-red-500 text-xs w-full">{{ $message }}</p>@enderror
            </form>
            @endif
        </div>
        @endforeach
    </div>
</div>
@endsection
