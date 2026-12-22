@extends('facility.layouts.app')

@section('title', $task->getTranslatedName() ?: $task->type)

@php
    $statuses = ['open' => __('مفتوحة'), 'assigned' => __('مسندة'), 'in_progress' => __('قيد التنفيذ'), 'done' => __('منتهية'), 'cancelled' => __('ملغاة')];
    $priorities = ['low' => __('منخفضة'), 'medium' => __('متوسطة'), 'high' => __('عالية')];
    $tr = $task->translations->firstWhere('locale', app()->getLocale()) ?? $task->translations->first();
    // the assignee moves the task forward; cancelling stays with whoever manages tasks
    $next = ['open' => ['in_progress', 'done'], 'assigned' => ['in_progress', 'done'], 'in_progress' => ['done']][$task->status] ?? [];
@endphp

@section('content')
<div class="container mx-auto px-4 py-6 max-w-3xl">
    <div class="mb-4">
        <h1 class="text-2xl font-semibold">{{ $task->getTranslatedName() ?: $task->type }}</h1>
        <p class="text-sm tone-muted">{{ __('الحالة') }}: {{ $statuses[$task->status] ?? $task->status }}</p>
    </div>

    <div class="bg-white p-6 rounded shadow mb-4 text-sm">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div><span class="tone-muted">{{ __('نوع المهمة') }}:</span> {{ __('enums.task_type.' . $task->type) !== 'enums.task_type.' . $task->type ? __('enums.task_type.' . $task->type) : $task->type }}</div>
            <div><span class="tone-muted">{{ __('الأولوية') }}:</span> {{ $priorities[$task->priority] ?? $task->priority }}</div>
            <div><span class="tone-muted">{{ __('المشروع') }}:</span> {{ $task->project?->title ?? '—' }}</div>
            <div><span class="tone-muted">{{ __('الموعد النهائي') }}:</span>
                <span class="{{ $task->deadline && $task->deadline->isPast() && !in_array($task->status, ['done', 'cancelled'], true) ? 'text-red-700 font-semibold' : '' }}">{{ $task->deadline?->format('Y-m-d') ?? '—' }}</span>
            </div>
            <div><span class="tone-muted">{{ __('المكلفون') }}:</span> {{ $task->users->pluck('name')->join('، ') ?: '—' }}</div>
            <div><span class="tone-muted">{{ __('أنشأها') }}:</span> {{ $task->createdBy?->name ?? '—' }}</div>
        </div>
        @if($tr?->description)
            <p class="mt-4 whitespace-pre-line">{{ $tr->description }}</p>
        @endif
    </div>

    @if(count($next))
        <form method="POST" action="{{ route('facility.tasks.status', $task) }}" class="flex flex-wrap gap-2">
            @csrf
            @method('PATCH')
            @foreach($next as $s)
                <button type="submit" name="status" value="{{ $s }}" class="btn {{ $s === 'done' ? 'btn-primary' : 'btn-outline-secondary' }}">
                    {{ $s === 'done' ? __('تم إنجاز المهمة') : __('بدأت العمل عليها') }}
                </button>
            @endforeach
        </form>
    @endif
</div>
@endsection
