@extends('facility.layouts.app')

@section('title', __('facility.dashboard.title'))

@section('content')
@php
    $execution = $facility->facilityCategory?->isContracting() ?? true;
    $appointments = isset($stats['appointments']) && !$facility->isContractor();
    $nba = config('features.facility_nba_widget') ? ($stats['nba'] ?? null) : null;
    $ranges = ['today' => __('اليوم'), '7d' => __('آخر 7 أيام'), '30d' => __('آخر 30 يوم'), 'month' => __('هذا الشهر')];
    $recent = [
        ['invoices', __('أحدث الفواتير'), 'invoice_status', $stats['recent_invoices']],
        ['tasks', __('أحدث المهام'), 'task_status', $stats['recent_tasks']],
    ];
    if ($execution) {
        $recent[] = ['execution-requests', __('أحدث طلبات التنفيذ'), 'execution_request_status', $stats['recent_execution_requests']];
    }
@endphp
<div class="fd-board" id="facilityBoard">
    <header class="fd-line">
        <div>
            <h1>{{ $facility->name }}</h1>
            <small>{{ now()->translatedFormat('l d F Y') }}</small>
        </div>
        <div class="fd-tools">
            <a class="btn tone-solid" href="{{ route('facility.tasks.create') }}"><i class="fas fa-plus"></i> {{ __('مهمة جديدة') }}</a>
            <a class="btn tone-outline" href="{{ route('facility.contracts.create') }}">{{ __('إنشاء عقد') }}</a>
            @if($execution)
                <a class="btn tone-outline" href="{{ route('facility.execution-requests.create') }}">{{ __('طلب تنفيذ جديد') }}</a>
            @endif
        </div>
    </header>

    <section class="fd-box fd-finance">
        <div class="fd-line">
            <h2><i class="fas fa-wallet"></i> {{ __('إجمالي التحصيل') }} @unless($filters['enabled']) · {{ __('هذا الشهر') }} @endunless</h2>
            @if($filters['enabled'])
                <div class="fd-tools">
                    @foreach($ranges as $key => $label)
                        <a href="{{ route('facility.home-v2', ['range' => $key]) }}" @if($filters['range'] === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                    @if($filters['range'] === 'custom')
                        <bdi>{{ $filters['from'] }} – {{ $filters['to'] }}</bdi>
                    @endif
                </div>
            @endif
        </div>
        <div class="fd-line">
            <a href="{{ route('facility.payments.index') }}">
                <strong><bdi>{{ number_format($stats['paid_amount_month'], 2) }}</bdi> <small>{{ __('ر.س') }}</small></strong>
                {{ __('تفاصيل المدفوعات') }} <i class="fas fa-angle-left"></i>
            </a>
            <a href="{{ route('facility.invoices.index') }}">
                <strong>{{ number_format($stats['total_invoices_month']) }}</strong>
                {{ __('الفواتير') }}
            </a>
        </div>
    </section>

    <div class="fd-metrics">
        <a href="{{ route('facility.tasks.index', ['group' => 'open']) }}">
            <i class="fas fa-list-check"></i>{{ __('مهام مفتوحة') }}
            <strong>{{ number_format($stats['open_tasks']) }}</strong>
        </a>
        <a href="{{ route('facility.invoices.index', ['status' => 'overdue']) }}" @class(['fd-late' => $stats['overdue_invoices'] > 0])>
            <i class="fas fa-clock"></i>{{ __('فواتير متأخرة') }}
            <strong>{{ number_format($stats['overdue_invoices']) }}</strong>
        </a>
        <a href="{{ route('facility.contracts.index') }}">
            <i class="fas fa-file-signature"></i>{{ __('العقود') }}
            <strong>{{ number_format($stats['total_contracts']) }}</strong>
            <small>{{ __('العقود النشطة:') }} {{ $stats['active_contracts'] }}</small>
        </a>
        @if($appointments)
            <a href="{{ route('facility.appointments.index') }}">
                <i class="fas fa-calendar-day"></i>{{ __('مواعيد اليوم') }}
                <strong>{{ $stats['appointments']['today'] }}</strong>
                <small>{{ __('مواعيد قادمة (7 أيام)') }} · {{ $stats['appointments']['upcoming'] }}</small>
            </a>
        @endif
        @if($execution)
            <a href="{{ route('facility.execution-requests.index') }}">
                <i class="fas fa-gavel"></i>{{ __('طلبات التنفيذ') }}
                <strong>{{ number_format($stats['total_execution_requests']) }}</strong>
                <small>{{ __('نسبة التحويل لعقود') }} · {{ $stats['occupancy_percent'] }}%</small>
            </a>
        @endif
    </div>

    <div class="fd-line">
        <div class="fd-tools">
            @if($nba)
                <a href="{{ route('facility.invoices.index', ['due'=>'today']) }}">{{ __('فواتير مستحقة اليوم') }} · {{ $nba['invoices_due_today'] }}</a>
                @if($execution)
                    <a href="{{ route('facility.execution-requests.index', ['status'=>'open']) }}">{{ __('طلبات تنفيذ مفتوحة') }} · {{ $stats['open_execution_requests'] }}</a>
                @endif
            @endif
            @if($execution)
                <a href="{{ route('facility.execution-requests.workspace') }}"><i class="fas fa-briefcase"></i> {{ __('مساحة العمل') }}
                    @if($nba) · {{ __('facility.dashboard.total_bids_received') }} {{ $stats['total_execution_bids_received'] }} @endif
                </a>
            @endif
        </div>
        <a href="{{ route('facility.dashboard', ['v1'=>1]) }}">{{ __('facility.dashboard.title') }} <i class="fas fa-angle-left"></i></a>
    </div>

    <div class="fd-lists">
        @foreach($recent as [$section, $title, $enum, $items])
            <section class="fd-box">
                <div class="fd-line">
                    <h2>{{ $title }}</h2>
                    <a href="{{ route('facility.'.$section.'.index') }}">{{ __('الكل') }}</a>
                </div>
                @forelse($items as $item)
                    @php
                        $status = 'enums.'.$enum.'.'.$item->status;
                        $name = match ($section) {
                            'tasks' => $item->getTranslatedName() ?: (Lang::has('enums.task_type.'.$item->type) ? __('enums.task_type.'.$item->type) : $item->type),
                            'invoices' => $item->invoice_number,
                            default => $item->getTranslatedTitle() ?: $item->translations->first()?->title,
                        };
                    @endphp
                    <a class="fd-entry" href="{{ route('facility.'.$section.($section === 'tasks' ? '.edit' : '.show'), $item->id) }}">
                        <span><bdi>{{ $name ?: '#'.$item->id }}</bdi>
                            <small>{{ $item->created_at?->format('Y/m/d') }}
                                @if($section === 'invoices') · {{ number_format($item->amount, 2) }} {{ __('ر.س') }} @endif
                            </small>
                        </span>
                        <span @class(['fd-state', 'fd-late' => $item->status === 'overdue'])>{{ Lang::has($status) ? __($status) : $item->status }}</span>
                    </a>
                @empty
                    <small class="fd-empty">{{ __('لا توجد بيانات') }}</small>
                @endforelse
            </section>
        @endforeach
    </div>

    <details class="fd-box">
        <summary><i class="fas fa-bell"></i> {{ __('تذكيرات') }}</summary>
        <form class="fd-line" method="POST" action="{{ route('facility.tasks.generate-reminders') }}">
            @csrf
            <small>{{ __('توليد تذكيرات للفواتير المتأخرة/المستحقة وحجوزات اليوم — تظهر كمهام في قائمة المهام.') }}</small>
            <button class="btn tone-outline btn-sm">{{ __('توليد التذكيرات الآن') }}</button>
        </form>
    </details>
    @if(config('features.facility_lifecycle_widgets') && ($stats['lifecycle'] ?? null))
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 ">
        <div class="bg-white rounded-lg shadow p-4">
            <h3 class="font-semibold text-gray-800 mb-3">{{ __('قمع دورة الحياة') }}</h3>
            <div class="grid grid-cols-3 xl:grid-cols-4 gap-4 text-center">
                @php($fp = $stats['lifecycle']['funnel_plus'])
                <div><div class="text-xs text-gray-500 mb-1">{{ __('مشاهدات') }}</div><div class="text-xl font-bold">{{ number_format($fp['views'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('مفضلة') }}</div><div class="text-xl font-bold">{{ number_format($fp['favorites'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('حجوزات') }}</div><div class="text-xl font-bold">{{ number_format($fp['bookings'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('عروض') }}</div><div class="text-xl font-bold">{{ number_format($fp['offers'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('عقود') }}</div><div class="text-xl font-bold">{{ number_format($fp['contracts'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('فواتير') }}</div><div class="text-xl font-bold">{{ number_format($fp['invoices'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('مدفوعات') }}</div><div class="text-xl font-bold">{{ number_format($fp['payments'] ?? 0) }}</div></div>
            </div>
        </div>
        <div class="bg-white rounded-lg shadow p-4">
            <h3 class="font-semibold text-gray-800 mb-3">{{ __('مراحل العميل') }}</h3>
            @php($cs = $stats['lifecycle']['customer_stages'])
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 text-center">
                <div><div class="text-xs text-gray-500 mb-1">{{ __('عملاء محتملون') }}</div><div class="text-xl font-bold">{{ number_format($cs['leads'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('تفاوض') }}</div><div class="text-xl font-bold">{{ number_format($cs['negotiation'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('عملاء') }}</div><div class="text-xl font-bold">{{ number_format($cs['customers'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('دافعون') }}</div><div class="text-xl font-bold">{{ number_format($cs['active_payers'] ?? 0) }}</div></div>
                <div><div class="text-xs text-gray-500 mb-1">{{ __('متأخرون') }}</div><div class="text-xl font-bold text-red-600">{{ number_format($cs['overdue_customers'] ?? 0) }}</div></div>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection
