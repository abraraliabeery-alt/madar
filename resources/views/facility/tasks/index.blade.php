@extends('facility.layouts.app')

@section('title', __('المهام'))

@section('content')
<div class="fl-page">
    <div class="fl-header">
        <h1 class="text-2xl font-semibold">{{ __('المهام') }}</h1>
        <div class="fl-actions">
            <form action="{{ route('facility.tasks.generate-reminders') }}" method="POST">
                @csrf
                <button class="btn tone-outline" title="{{ __('توليد مهام تذكير للفواتير والحجوزات') }}">
                    {{ __('توليد مهام التذكير') }}
                </button>
            </form>
            <a href="{{ route('facility.tasks.create') }}" class="btn tone-solid">
                {{ __('إضافة مهمة') }}
            </a>
        </div>

    </div>
    <div class="fl-stats">
        @foreach(['total' => __('إجمالي المهام'), 'overdue' => __('متأخرة'), 'due_today' => __('مستحقة اليوم'), 'open' => __('مفتوحة'), 'done_week' => __('منتهية هذا الأسبوع')] as $key => $label)
            <a href="{{ route('facility.tasks.index', request()->only('product_id') + ($key === 'total' ? [] : ['group' => $key])) }}"
               @if(request('group', 'total') === $key) aria-current="page" @endif>
                <span>{{ $label }}</span>
                <strong @class(['text-danger' => $key === 'overdue' && $kpis[$key]])>{{ number_format($kpis[$key]) }}</strong>
            </a>
        @endforeach
    </div>

    <form method="GET" class="fl-filter">
        @foreach(['group', 'product_id', 'type'] as $param)
            @if(request()->filled($param))<input type="hidden" name="{{ $param }}" value="{{ request($param) }}">@endif
        @endforeach
        <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('بحث بالاسم') }}" aria-label="{{ __('بحث بالاسم') }}">
        <select aria-label="{{ __('الحالة') }}" name="status" class="border rounded px-3 py-2">
            <option value="">{{ __('كل الحالات') }}</option>
            @foreach(['open'=>__('مفتوحة'),'assigned'=>__('مسندة'),'in_progress'=>__('قيد التنفيذ'),'done'=>__('منتهية'),'cancelled'=>__('ملغاة')] as $v=>$label)
                <option value="{{ $v }}" @selected(request('status')===$v)>{{ $label }}</option>
            @endforeach
        </select>
        <select aria-label="{{ __('الأولوية') }}" name="priority" class="border rounded px-3 py-2">
            <option value="">{{ __('كل الأولويات') }}</option>
            @foreach(['low'=>__('منخفضة'),'medium'=>__('متوسطة'),'high'=>__('عالية')] as $v=>$label)
                <option value="{{ $v }}" @selected(request('priority')===$v)>{{ $label }}</option>
            @endforeach
        </select>
        <select aria-label="{{ __('المكلّفون') }}" name="assignee_id" class="border rounded px-3 py-2">
            <option value="">{{ __('كل المكلفين') }}</option>
            @foreach($assignees as $u)
                <option value="{{ $u->id }}" @selected(request('assignee_id')==$u->id)>{{ $u->name }}</option>
            @endforeach
        </select>
        <div class="fl-actions">
            <button class="btn tone-solid">{{ __('تصفية') }}</button>
            <a href="{{ route('facility.tasks.index') }}" class="btn tone-outline">{{ __('تفريغ') }}</a>
        </div>
    </form>

    <details class="fl-extra" @if($errors->any()) open @endif>
        <summary><i class="fas fa-bolt"></i> {{ __('إضافة سريعة - نوع المهمة') }}</summary>
        <form action="{{ route('facility.tasks.quick') }}" method="POST" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            @csrf
            <div class="md:col-span-2">
                <label class="block mb-1 text-sm">{{ __('إضافة سريعة - نوع المهمة') }}</label>
                <input type="text" name="type" placeholder="{{ __('مثال: تصوير مشروع') }}" class="w-full border rounded px-3 py-2" required>
            </div>
            <div>
                <label class="block mb-1 text-sm">{{ __('الموعد النهائي') }}</label>
                <input type="date" name="deadline" class="w-full border rounded px-3 py-2">
            </div>
            <div>
                <label class="block mb-1 text-sm">{{ __('الحالة') }}</label>
                <select name="status" class="w-full border rounded px-3 py-2">
                    @foreach(['open'=>__('مفتوحة'),'assigned'=>__('مسندة'),'in_progress'=>__('قيد التنفيذ'),'done'=>__('منتهية'),'cancelled'=>__('ملغاة')] as $v=>$label)
                        <option value="{{ $v }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block mb-1 text-sm">{{ __('الأولوية') }}</label>
                <select name="priority" class="w-full border rounded px-3 py-2">
                    @foreach(['low'=>__('منخفضة'),'medium'=>__('متوسطة'),'high'=>__('عالية')] as $v=>$label)
                        <option value="{{ $v }}" @selected($v==='medium')>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block mb-1 text-sm">{{ __('المكلّفون') }}</label>
                <select name="assignees[]" multiple class="w-full border rounded px-3 py-2 min-h-[42px]">
                    @foreach($assignees as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <button class="btn tone-solid">{{ __('إضافة') }}</button>
            </div>
        </form>
    </details>

    @if(isset($workload) && count($workload))
    <details class="fl-extra">
        <summary><i class="fas fa-users"></i> {{ __('توزيع العبء على الفريق (مهام مفتوحة)') }}</summary>
        <div class="flex flex-wrap gap-3">
            @foreach($workload as $wl)
                <div class="border rounded px-3 py-2 text-sm">
                    <span class="font-medium">{{ $wl['name'] }}</span>
                    <span class="mx-1 text-gray-400">•</span>
                    <span>{{ $wl['open_tasks'] }} {{ __('مهام') }}</span>
                </div>
            @endforeach
        </div>
    </details>
    @endif

    <div class="fl-table">
        <table class="min-w-full">
            <thead>
                <tr class="bg-gray-50 text-gray-700 text-right">
                    <th class="px-6 py-3">#</th>
                    <th class="px-6 py-3">{{ __('المهمة') }}</th>
                    <th class="px-6 py-3">{{ __('الحالة') }}</th>
                    <th class="px-6 py-3">{{ __('الأولوية') }}</th>
                    <th class="px-6 py-3">{{ __('الموعد النهائي') }}</th>
                    <th class="px-6 py-3">{{ __('المكلّفون') }}</th>
                    <th class="px-6 py-3">{{ __('الإجراءات') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tasks as $task)
                    <tr class="border-t">
                        <td class="px-6 py-3">{{ $task->id }}</td>
                        <td class="px-6 py-3">
                            <div class="font-medium text-gray-800"><a href="{{ route('facility.tasks.edit', $task) }}">{{ $task->getTranslatedName() ?: ($task->type ? (__('enums.task_type.' . $task->type) !== 'enums.task_type.' . $task->type ? __('enums.task_type.' . $task->type) : $task->type) : '—') }}</a></div>
                            @if($task->getTranslatedName() && $task->type)<div class="text-xs text-gray-500">{{ __('enums.task_type.' . $task->type) !== 'enums.task_type.' . $task->type ? __('enums.task_type.' . $task->type) : $task->type }}</div>@endif
                            @if($task->project)<a href="{{ route('facility.projects.show', $task->project) }}" class="text-xs tone-text"><i class="fas fa-helmet-safety ml-1"></i>{{ ($task->project->translations->firstWhere('locale', app()->getLocale()) ?? $task->project->translations->first())?->title ?? (__('مشروع #') . $task->project->id) }}</a>@endif
                        </td>
                        <td class="px-6 py-3">{{ __('enums.task_status.'.$task->status) }}</td>
                        <td class="px-6 py-3">{{ __('enums.task_priority.'.$task->priority) }}</td>
                        <td class="px-6 py-3">{{ $task->deadline?->format('Y-m-d') ?? '—' }}</td>
                        <td class="px-6 py-3">
                            <div class="flex flex-wrap gap-1">
                                @foreach($task->users as $u)
                                    <span class="text-xs bg-gray-100 px-2 py-1 rounded">{{ $u->name }}</span>
                                @endforeach
                            </div>
                        </td>
                        <td class="px-6 py-3 text-left whitespace-nowrap">
                            @unless(in_array($task->status, ['done', 'cancelled'], true))
                                <form action="{{ route('facility.tasks.status', $task) }}" method="POST" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="done">
                                    <button class="tone-text font-semibold hover:underline ml-2"><i class="fas fa-check ml-1"></i>{{ __('تمت') }}</button>
                                </form>
                            @endunless
                            <a href="{{ route('facility.tasks.edit', $task) }}" class="text-indigo-600 hover:underline">{{ __('تعديل') }}</a>
                            <form action="{{ route('facility.tasks.destroy', $task) }}" method="POST" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المهمة؟')) }});">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-600 hover:underline">{{ __('حذف') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-6 text-center text-gray-500">{{ __('لا توجد مهام') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $tasks->links() }}
    </div>
</div>
@endsection
