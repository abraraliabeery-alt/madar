@extends('facility.layouts.app')

@section('title', __('مساحتي'))

@section('content')
@php
    $locale = app()->getLocale();
    $pname = fn ($p) => $p ? (($p->translations->firstWhere('locale', $locale) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id)) : null;
    $late = $myTasks->filter(fn ($t) => $t->deadline && $t->deadline->isBefore(today()));
    $today = $myTasks->filter(fn ($t) => $t->deadline && $t->deadline->isToday());
    $docNames = ['id' => __('الإقامة'), 'work_permit' => __('رخصة العمل'), 'passport' => __('الجواز')];
    $myDocs = $employee ? $employee->expiringDocuments() : [];
@endphp
<div class="fd-work">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مساحتي') }}</h1>
            <p class="text-sm">{{ now()->hour < 12 ? __('صباح الخير') : __('مساء الخير') }} {{ $user->name }} — {{ now()->translatedFormat('l d F') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('facility.tasks.create') }}" class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('مهمة جديدة') }}</a>
            @if($employee?->product_id)
                <a href="{{ route('facility.hr.attendance', ['product_id' => $employee->product_id]) }}" class="btn btn-outline-secondary"><i class="fas fa-calendar-check me-1"></i>{{ __('حضور موقعي اليوم') }}</a>
            @endif
        </div>
    </div>

    {{-- Today at a glance --}}
    <div class="fd-metrics mb-3">
        @foreach([
            ['label' => __('متأخرة'), 'value' => $late->count(), 'icon' => 'fa-triangle-exclamation', 'alert' => $late->isNotEmpty()],
            ['label' => __('مستحقة اليوم'), 'value' => $today->count(), 'icon' => 'fa-calendar-day', 'alert' => false],
            ['label' => __('مهامي المفتوحة'), 'value' => $myTasks->count(), 'icon' => 'fa-list-check', 'alert' => false],
            ['label' => __('أنجزتها هالأسبوع'), 'value' => $doneThisWeek, 'icon' => 'fa-circle-check', 'alert' => false],
        ] as $k)
            <div @class(['fd-late' => $k['alert']])>
                <i class="fas {{ $k['icon'] }}"></i>{{ $k['label'] }}
                <strong>{{ $k['value'] }}</strong>
            </div>
        @endforeach
    </div>

    @if(count($myDocs))
        <div class="rounded-2xl tone-alert p-4 mb-6 text-sm">
            <i class="fas fa-passport ml-1"></i>
            @foreach($myDocs as $d)
                {{ $docNames[$d['key']] ?? '' }}: {{ $d['days'] == 0 ? __('تنتهي اليوم') : ($d['days'] < 0 ? __('منتهية منذ') . ' ' . abs($d['days']) . ' ' . __('يوم') : __('تنتهي بعد') . ' ' . $d['days'] . ' ' . __('يوم')) }}@if(!$loop->last) · @endif
            @endforeach
            — {{ __('راجع الموارد البشرية للتجديد.') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- My tasks --}}
        <div class="lg:col-span-2 fd-panel">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-semibold"><i class="fas fa-list-check ml-1 tone-text"></i>{{ __('مهامي') }}</h2>
                <a href="{{ route('facility.tasks.index') }}" class="text-xs tone-text">{{ __('كل المهام') }}</a>
            </div>
            @forelse($myTasks as $task)
                @php $isLate = $task->deadline && $task->deadline->isBefore(today()); @endphp
                <div class="flex items-center justify-between gap-3 py-3 border-b last:border-0" style="border-color:var(--brand-border)">
                    <div class="min-w-0">
                        <a href="{{ route('facility.tasks.edit', $task) }}" class="font-medium tone-fg">{{ $task->getTranslatedName() ?: ($task->type ?: ('#' . $task->id)) }}</a>
                        <p class="text-xs tone-muted">
                            @if($task->project)<i class="fas fa-helmet-safety ml-1"></i>{{ $pname($task->project) }} · @endif
                            {{ __('enums.task_priority.' . $task->priority) }}
                            @if($task->deadline) · <span class="{{ $isLate ? 'tone-text font-bold' : '' }}">@if($isLate)<i class="fas fa-triangle-exclamation ml-1"></i>@endif{{ $task->deadline->format('Y-m-d') }}</span>@endif
                        </p>
                    </div>
                    <form action="{{ route('facility.tasks.status', $task) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="done">
                        <button class="text-xs px-3 py-1.5 rounded-lg"><i class="fas fa-check ml-1"></i>{{ __('تمت') }}</button>
                    </form>
                </div>
            @empty
                <p class="text-sm tone-muted py-6 text-center"><i class="fas fa-circle-check tone-text ml-1"></i>{{ __('ما عليك مهام مفتوحة. يعطيك العافية!') }}</p>
            @endforelse
        </div>

        <div class="space-y-6">
            {{-- My site visits --}}
            <div class="fd-panel">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-sm font-semibold"><i class="fas fa-map-location-dot ml-1 tone-text"></i>{{ __('زياراتي القادمة') }}</h2>
                    @if(\Illuminate\Support\Facades\Route::has('facility.visits.mine'))
                        <a href="{{ route('facility.visits.mine') }}" class="text-xs tone-text">{{ __('الكل') }}</a>
                    @endif
                </div>
                @forelse($visits as $v)
                    <div class="py-2 border-b last:border-0 text-sm" style="border-color:var(--brand-border)">
                        <span class="font-medium">{{ $pname($v->product) ?? __('زيارة') }}</span>
                        <span class="block text-xs tone-muted">{{ optional($v->planned_at)->translatedFormat('l d F · H:i') }}@if($v->status === 'checked_in') · <b class="tone-text">{{ __('في الموقع الآن') }}</b>@endif</span>
                    </div>
                @empty
                    <p class="text-sm tone-muted">{{ __('لا توجد زيارات مجدولة لك.') }}</p>
                @endforelse
            </div>

            @if(($amountApprovals ?? 0) > 0)
                <a href="{{ route('facility.approval-requests.index') }}" class="block rounded-lg tone-soft p-4 mb-6 text-sm font-semibold">
                    <i class="fas fa-scale-balanced ml-1"></i>{{ __('طلبات فوق حدود الاعتماد بانتظار قرارك') }} ({{ $amountApprovals }})
                </a>
            @endif

            {{-- Waiting for my decision --}}
            @if(($pendingApprovals ?? collect())->isNotEmpty())
                <div class="fd-panel mb-6">
                    <h2 class="text-sm font-semibold mb-4"><i class="fas fa-stamp ml-1 tone-text"></i>{{ __('بانتظار قرارك') }} <span class="px-2 py-0.5 rounded-full text-xs tone-soft">{{ $pendingApprovals->count() }}</span></h2>
                    @foreach($pendingApprovals as $ap)
                        @php $apP = $approvalProjects[$ap->approvable_id] ?? null; $apT = $apP ? ($apP->translations->firstWhere('locale', app()->getLocale()) ?? $apP->translations->first()) : null; @endphp
                        <a href="{{ $apP ? route('facility.projects.show', $apP) : '#' }}#approvals" class="flex items-center justify-between py-2 border-b last:border-0 text-sm" style="border-color:var(--brand-border);text-decoration:none">
                            <span>{{ $ap->notes ?: __('طلب موافقة') }}<span class="block text-xs tone-muted">{{ $apT->title ?? '' }} · {{ $ap->created_at?->diffForHumans() }}</span></span>
                            <i class="fas fa-arrow-left tone-text"></i>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- My projects --}}
            <div class="fd-panel">
                <h2 class="text-sm font-semibold mb-4"><i class="fas fa-helmet-safety ml-1 tone-text"></i>{{ __('مشاريعي') }}</h2>
                @forelse($projects as $p)
                    @php $stage = $p->lifecycleStage?->translations->firstWhere('locale', $locale)?->name ?? $p->lifecycleStage?->translations->first()?->name; @endphp
                    <a href="{{ route('facility.projects.show', $p) }}" class="flex items-center justify-between py-2 border-b last:border-0 text-sm" style="border-color:var(--brand-border);text-decoration:none">
                        <span class="tone-fg">{{ $pname($p) }}</span>
                        @if($stage)<span class="px-2 py-0.5 rounded-full text-xs tone-soft">{{ $stage }}</span>@endif
                    </a>
                @empty
                    <p class="text-sm tone-muted">{{ __('لا توجد مشاريع مرتبطة بك بعد.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
