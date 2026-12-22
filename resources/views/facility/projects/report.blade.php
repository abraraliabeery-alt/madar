@extends('facility.layouts.app')

@section('title', __('تقرير أداء المشاريع'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <a href="{{ route('facility.projects.index') }}" class="text-xs text-gray-400 hover:text-gray-600"><i class="fas fa-arrow-right ml-1"></i>{{ __('مشاريع التنفيذ') }}</a>
        <h1 class="text-2xl font-semibold text-gray-800 mt-1">{{ __('تقرير الأداء') }}</h1>
        <p class="text-sm text-gray-500">{{ __('التزام المراحل بالمدد المستهدفة وأداء المناديب.') }}</p>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-gray-800">{{ $projects->count() }}</p>
            <p class="text-xs text-gray-500">{{ __('مشروع') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold {{ $overdue->count() ? 'text-red-600' : 'text-green-600' }}">{{ $overdue->count() }}</p>
            <p class="text-xs text-gray-500">{{ __('متأخر عن SLA') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-gray-800">{{ $transitions }}</p>
            <p class="text-xs text-gray-500">{{ __('انتقال مرحلة') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-gray-800">{{ $repStats->sum('done') }}</p>
            <p class="text-xs text-gray-500">{{ __('زيارة مكتملة') }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('حالة المشاريع مقابل SLA') }}</h2>
            @forelse($projects as $p)
                @php
                    $pt = $p->translations->forLocale() ?? $p->translations->first();
                    $sn = $p->lifecycleStage?->translations->forLocale()?->name ?? '—';
                    $isOver = $p->isStageOverdue();
                @endphp
                <a href="{{ route('facility.projects.show', $p) }}" class="flex items-center justify-between py-2.5 border-b border-gray-50 last:border-0 hover:bg-gray-50 -mx-2 px-2 rounded">
                    <div>
                        <p class="text-sm text-gray-800">{{ $pt->title ?? __('مشروع #').$p->id }}</p>
                        <p class="text-xs text-gray-400">{{ $sn }}@if($p->stageDueAt()) {{ __('· استحقاق') }} {{ $p->stageDueAt()->format('Y-m-d') }}@endif</p>
                    </div>
                    @if($isOver)
                        <span class="text-xs px-2 py-0.5 rounded-full bg-red-100 text-red-700">{{ __('متأخر') }}</span>
                    @elseif($p->lifecycleStage?->is_terminal && $p->isComplete())
                        <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700">{{ __('مكتمل') }}</span>
                    @elseif($p->lifecycleStage?->is_terminal)
                        @php
                            $gap = $p->completionGaps();
                            $why = collect([
                                $gap['progress'] !== null && $gap['progress'] < 100 ? __('الإنجاز') . ' ' . rtrim(rtrim(number_format($gap['progress'], 1, '.', ''), '0'), '.') . '%' : null,
                                $gap['open_tasks'] ? $gap['open_tasks'] . ' ' . __('مهمة مفتوحة') : null,
                            ])->filter()->join(' · ');
                        @endphp
                        <span class="text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-700" title="{{ $why }}">{{ __('بانتظار الإغلاق') }} — {{ $why }}</span>
                    @else
                        <span class="text-xs px-2 py-0.5 rounded-full bg-blue-50 text-blue-600">{{ __('ضمن المدة') }}</span>
                    @endif
                </a>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا مشاريع.') }}</p>
            @endforelse
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('أداء المناديب') }}</h2>
            @forelse($repStats as $r)
                <div class="flex items-center justify-between py-2.5 border-b border-gray-50 last:border-0">
                    <p class="text-sm text-gray-800">{{ $r->name }}</p>
                    <div class="text-xs text-gray-500 text-left">
                        <span class="font-medium text-gray-700">{{ $r->done }}/{{ $r->total }}</span> {{ __('مكتملة') }}
                        @if($r->avg_minutes) {{ __('· متوسط') }} {{ round($r->avg_minutes) }} {{ __('دقيقة') }}@endif
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا بيانات زيارات.') }}</p>
            @endforelse
        </div>

        {{-- spend, contract values, margins and receivables are commercial data --}}
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'contracting.commercial.view'))
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('الصرف لكل مشروع') }}</h2>
            @forelse($spendPerProject as $s)
                <div class="flex items-center justify-between py-2.5 border-b border-gray-50 last:border-0">
                    <p class="text-sm text-gray-800">{{ $s->title }}</p>
                    <div class="text-xs text-gray-500 text-left">
                        <span class="font-medium text-gray-700">{{ number_format($s->total) }}</span> {{ __('ر.س ·') }} {{ $s->orders }} {{ __('أمر (') }}{{ $s->paid_orders }} {{ __('مسدد)') }}
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا مشتريات.') }}</p>
            @endforelse
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('الصرف لكل مورد') }}</h2>
            @forelse($spendPerSupplier as $s)
                <div class="flex items-center justify-between py-2.5 border-b border-gray-50 last:border-0">
                    <p class="text-sm text-gray-800">{{ $s->name }}</p>
                    <div class="text-xs text-gray-500 text-left">
                        <span class="font-medium text-gray-700">{{ number_format($s->total) }}</span> {{ __('ر.س ·') }} {{ $s->orders }} {{ __('أمر') }}
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا مشتريات.') }}</p>
            @endforelse
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('قيمة العقود بعد التغييرات مقابل التزامات الشراء قبل الضريبة') }}</h2>
            @forelse($profitability as $p)
                @php
                    $contractValue = $p->signed_amount + $p->approved_changes;
                    $margin = $contractValue - $p->spend;
                    $translation = $p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first();
                @endphp
                <div class="flex items-center justify-between py-2.5 border-b border-gray-50 last:border-0">
                    <a class="text-sm text-gray-800" href="{{ route('facility.projects.show', $p) }}">{{ $translation->title ?? __('مشروع') . ' #' . $p->id }}</a>
                    <div class="text-xs text-left">
                        <span class="text-gray-500">{{ __('عقد') }} {{ number_format($contractValue, 2) }} {{ __('− مشتريات') }} {{ number_format($p->spend, 2) }} = </span>
                        <span class="font-semibold {{ $margin >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ number_format($margin, 2) }}</span>
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-400">{{ __('لا عقود مرتبطة بمشاريع.') }}</p>
            @endforelse
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">{{ __('أعمار الذمم المدينة') }}</h2>
            <div class="grid grid-cols-2 gap-2 text-center">
                <div class="bg-gray-50 rounded-lg p-3"><p class="text-xs text-gray-500">{{ __('غير مستحقة') }}</p><p class="font-bold text-sm">{{ number_format($aging->current ?? 0) }}</p></div>
                <div class="bg-yellow-50 rounded-lg p-3"><p class="text-xs text-yellow-700">{{ __('0-30 يوم') }}</p><p class="font-bold text-sm text-yellow-800">{{ number_format($aging->d30 ?? 0) }}</p></div>
                <div class="bg-orange-50 rounded-lg p-3"><p class="text-xs text-orange-700">{{ __('31-60 يوم') }}</p><p class="font-bold text-sm text-orange-800">{{ number_format($aging->d60 ?? 0) }}</p></div>
                <div class="bg-red-50 rounded-lg p-3"><p class="text-xs text-red-700">{{ __('+60 يوم') }}</p><p class="font-bold text-sm text-red-800">{{ number_format($aging->d90 ?? 0) }}</p></div>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
