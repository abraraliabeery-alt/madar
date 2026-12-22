@extends('facility.layouts.app')

@section('title', __('مشاريع التنفيذ'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-semibold text-gray-800 mb-1">{{ __('مشاريع التنفيذ') }}</h1>
            <p class="text-sm text-gray-500">{{ __('تتبع مراحل مشاريعك من الفكرة حتى التسليم.') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('facility.projects.create') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 shadow-sm">
                <i class="fas fa-plus"></i>{{ __('مشروع جديد') }}
            </a>
            <a href="{{ route('facility.projects.report') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-white border border-gray-200 text-gray-700 text-sm font-medium hover:bg-gray-50 shadow-sm">
                <i class="fas fa-chart-line text-indigo-500"></i>{{ __('تقرير الأداء') }}
            </a>
        </div>
    </div>

    @if($projects->isEmpty())
        <div class="bg-white rounded-lg shadow-sm p-12 text-center">
            <i class="fas fa-hard-hat text-4xl text-amber-400 mb-4"></i>
            <h3 class="text-lg font-medium text-gray-700 mb-2">{{ __('لا توجد مشاريع بعد') }}</h3>
            <p class="text-sm text-gray-500 mb-4">{{ __('أنشئ مشروعا يدويا، أو يولد تلقائيا عند ترسية عرض على طلب تنفيذ.') }}</p>
            <a href="{{ route('facility.projects.create') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">{{ __('إنشاء مشروع') }}</a>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($projects as $project)
                @php
                    $t = $project->translations->firstWhere('locale', app()->getLocale())
                        ?? $project->translations->first();
                    $stageName = $project->lifecycleStage?->translations->firstWhere('locale', app()->getLocale())?->name
                        ?? $project->lifecycleStage?->translations->first()?->name;
                @endphp
                <a href="{{ route('facility.projects.show', $project) }}" class="block bg-white rounded-lg shadow-sm hover:shadow-md transition p-5 border border-gray-100 text-decoration-none">
                    <div class="flex items-start justify-between mb-3">
                        <h3 class="font-semibold text-gray-800 text-base">{{ $t->title ?? __('مشروع #').$project->id }}</h3>
                        @if($stageName)
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">{{ $stageName }}</span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">{{ __('لم تبدأ') }}</span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 mb-4">{{ $project->category?->translations->forLocale()?->name ?? '—' }}</p>
                    <div class="flex items-center gap-4 text-xs text-gray-500">
                        <span><i class="fas fa-building ml-1"></i>{{ $project->children_count }} {{ __('وحدة') }}</span>
                        <span><i class="fas fa-map-marker-alt ml-1"></i>{{ $project->site_visits_count }} {{ __('زيارة') }}</span>
                    </div>
                    @php $m = $projectMoney[$project->id] ?? null; @endphp
                    @if($m && $m['value'] > 0)
                        <div class="mt-4 pt-3 border-t border-gray-100">
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="text-gray-500">{{ __('قيمة العقد') }}: <b class="text-gray-800">{{ number_format($m['value']) }}</b> {{ __('ر.س') }}</span>
                                <span class="text-gray-500">{{ __('محصل') }} {{ $m['collected_pct'] }}%</span>
                            </div>
                            <div class="h-1.5 tone-track rounded-full overflow-hidden"><div class="h-1.5 tone-bar rounded-full" style="width: {{ $m['collected_pct'] }}%"></div></div>
                            @if($m['overdue'] > 0)
                                <p class="text-xs tone-text font-bold mt-2"><i class="fas fa-triangle-exclamation ml-1"></i>{{ __('متأخر تحصيله') }} {{ number_format($m['overdue']) }} {{ __('ر.س') }}</p>
                            @endif
                        </div>
                    @elseif($m)
                        <p class="mt-4 pt-3 border-t border-gray-100 text-xs text-gray-400">{{ __('لا يوجد عقد موقع بعد') }}</p>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="mt-6">{{ $projects->links() }}</div>
    @endif
</div>
@endsection
