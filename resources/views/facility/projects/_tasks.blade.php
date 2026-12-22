{{-- مهام المشروع: المفتوح أولا، والمتأخر مميز، وإنهاء المهمة بضغطة --}}
@php
    $openTasks = $projectTasks->whereIn('status', ['open', 'assigned', 'in_progress']);
    $lateCount = $openTasks->filter(fn ($t) => $t->deadline && $t->deadline->isPast())->count();
@endphp
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
        <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-list-check ml-1 tone-text"></i>{{ __('مهام المشروع') }}
            <span class="tone-muted text-xs font-normal">— {{ $openTasks->count() }} {{ __('مفتوحة') }}@if($lateCount), <b class="tone-text">{{ $lateCount }} {{ __('متأخرة') }}</b>@endif</span>
        </h2>
        <div class="flex gap-2">
            <a href="{{ route('facility.tasks.index', ['product_id' => $project->id]) }}" class="text-xs px-3 py-1.5 rounded-lg">{{ __('الكل') }}</a>
            <a href="{{ route('facility.tasks.create', ['product_id' => $project->id]) }}" class="text-xs px-3 py-1.5 rounded-lg bg-indigo-600 text-white"><i class="fas fa-plus ml-1"></i>{{ __('مهمة جديدة') }}</a>
        </div>
    </div>
    @forelse($projectTasks->take(8) as $task)
        @php $late = in_array($task->status, ['open', 'assigned', 'in_progress'], true) && $task->deadline && $task->deadline->isPast(); @endphp
        <div class="flex items-center justify-between gap-3 py-2 border-b border-gray-100 last:border-0">
            <div class="min-w-0">
                <a href="{{ route('facility.tasks.edit', $task) }}" class="text-sm font-medium tone-fg {{ in_array($task->status, ['done', 'cancelled'], true) ? 'line-through opacity-60' : '' }}">{{ $task->getTranslatedName() ?: ($task->type ?: ('#' . $task->id)) }}</a>
                <p class="text-xs tone-muted">
                    {{ __('enums.task_status.' . $task->status) }}
                    @if($task->users->isNotEmpty()) · {{ $task->users->pluck('name')->join('، ') }} @endif
                    @if($task->deadline) · <span class="{{ $late ? 'tone-text font-bold' : '' }}">@if($late)<i class="fas fa-triangle-exclamation ml-1"></i>@endif{{ $task->deadline->format('Y-m-d') }}</span>@endif
                </p>
            </div>
            @if(!in_array($task->status, ['done', 'cancelled'], true))
                <form action="{{ route('facility.tasks.status', $task) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="done">
                    <button class="text-xs px-3 py-1.5 rounded-lg"><i class="fas fa-check ml-1"></i>{{ __('تمت') }}</button>
                </form>
            @endif
        </div>
    @empty
        <p class="text-sm tone-muted">{{ __('لا توجد مهام على هذا المشروع بعد.') }}</p>
    @endforelse
</div>
