@extends('facility.layouts.app')

@section('title', $employee->name)

@section('content')
@php
    $fmt = fn ($v) => number_format((float) $v, 0);
    $docs = collect($employee->expiringDocuments())->keyBy('key');
    $statusLabels = ['active' => __('على رأس العمل'), 'on_leave' => __('في إجازة'), 'terminated' => __('منتهي الخدمة')];
    $attLabels = ['present' => __('حاضر'), 'absent' => __('غائب'), 'leave' => __('إجازة'), 'sick' => __('مرضية')];
    $projectName = fn ($p) => $p ? (($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id)) : null;
    $docRows = [
        ['key' => 'id', 'label' => $employee->id_type === 'national_id' ? __('الهوية الوطنية') : __('الإقامة'), 'number' => $employee->id_number, 'date' => $employee->id_expiry],
        ['key' => 'work_permit', 'label' => __('رخصة العمل'), 'number' => $employee->work_permit_number, 'date' => $employee->work_permit_expiry],
        ['key' => 'passport', 'label' => __('الجواز'), 'number' => $employee->passport_number, 'date' => $employee->passport_expiry],
    ];
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $employee->name }}</h1>
            <p class="text-sm">{{ $employee->job_title }}@if($employee->employee_number) · {{ $employee->employee_number }}@endif · {{ $statusLabels[$employee->status] ?? $employee->status }}</p>
        </div>
        <a href="{{ route('facility.hr.employees.edit', $employee) }}" class="btn btn-primary"><i class="fas fa-pen me-1"></i>{{ __('تعديل الملف') }}</a>
    </div>

    @include('facility.hr._nav')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            {{-- Documents with expiry --}}
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold mb-4"><i class="fas fa-passport ml-1 tone-text"></i>{{ __('الوثائق') }}</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    @foreach($docRows as $d)
                        @php $warn = $docs->get($d['key']); @endphp
                        <div class="rounded-lg p-3 {{ $warn ? 'tone-alert' : 'tone-faint' }}">
                            <p class="text-xs tone-muted">{{ $d['label'] }}</p>
                            <p class="font-semibold tone-fg" dir="ltr">{{ $d['number'] ?: '—' }}</p>
                            <p class="text-sm {{ $warn ? 'tone-text font-bold' : 'tone-muted' }}">
                                @if($d['date'])
                                    @if($warn)<i class="fas fa-triangle-exclamation ml-1"></i>@endif
                                    {{ __('تنتهي') }} {{ $d['date']->format('Y-m-d') }}
                                    @if($warn)
                                        <span class="block text-xs">{{ $warn['days'] < 0 ? __('منتهية منذ') . ' ' . abs($warn['days']) . ' ' . __('يوم') : __('باقي') . ' ' . $warn['days'] . ' ' . __('يوم') }}</span>
                                    @endif
                                @else
                                    {{ __('لا يوجد تاريخ انتهاء') }}
                                @endif
                            </p>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Labour cost charged to projects --}}
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold mb-4"><i class="fas fa-helmet-safety ml-1 tone-text"></i>{{ __('تكلفته على المشاريع (من الحضور)') }}</h2>
                @forelse($costByProject as $row)
                    <div class="flex items-center justify-between py-2 border-b last:border-0" style="border-color:var(--brand-border)">
                        <a href="{{ route('facility.projects.show', $row->product_id) }}" class="tone-text">{{ $projectName($row->project) }}</a>
                        <span class="text-sm">{{ $row->days }} {{ __('يوم') }} × {{ $fmt($employee->daily_cost) }} = <b>{{ $fmt($row->days * $employee->daily_cost) }} {{ __('ر.س') }}</b></span>
                    </div>
                @empty
                    <p class="text-sm tone-muted">{{ __('لا يوجد حضور مسجل على المشاريع بعد.') }} <a href="{{ route('facility.hr.attendance') }}" class="tone-text">{{ __('سجل الحضور') }}</a></p>
                @endforelse
            </div>

            {{-- This month attendance --}}
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold mb-4"><i class="fas fa-calendar-check ml-1 tone-text"></i>{{ __('حضور هذا الشهر') }}</h2>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-center">
                    @foreach($attLabels as $k => $l)
                        <div class="rounded-lg p-3 {{ $k === 'absent' && $monthSummary[$k] > 0 ? 'tone-alert' : 'tone-faint' }}">
                            <p class="text-xs tone-muted">{{ $l }}</p>
                            <p class="text-xl font-bold tone-fg">{{ $monthSummary[$k] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="space-y-6">
            {{-- Pay, IBAN and end-of-service are for HR/payroll only, not every colleague who can see the team list --}}
            @if(\App\Support\FacilityAccess::can(auth()->user(), ['payroll.view', 'hr.edit']))
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold mb-4"><i class="fas fa-sack-dollar ml-1 tone-text"></i>{{ __('الراتب') }}</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('الأساسي') }}</dt><dd>{{ $fmt($employee->basic_salary) }}</dd></div>
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('بدل السكن') }}</dt><dd>{{ $fmt($employee->housing_allowance) }}</dd></div>
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('بدل النقل') }}</dt><dd>{{ $fmt($employee->transport_allowance) }}</dd></div>
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('بدلات أخرى') }}</dt><dd>{{ $fmt($employee->other_allowance) }}</dd></div>
                    <div class="flex justify-between pt-2 border-t font-bold" style="border-color:var(--brand-border)"><dt>{{ __('الإجمالي الشهري') }}</dt><dd class="tone-text">{{ $fmt($employee->monthly_total) }} {{ __('ر.س') }}</dd></div>
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('تكلفة اليوم') }}</dt><dd>{{ $fmt($employee->daily_cost) }}</dd></div>
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('البنك') }}</dt><dd>{{ $employee->bank_name ?: '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="tone-muted">{{ __('الآيبان') }}</dt><dd dir="ltr" class="text-xs">{{ $employee->iban ?: '—' }}</dd></div>
                </dl>
            </div>

            @endif

            <x-custom-fields-view :model="$employee" />

            @if(\App\Support\FacilityAccess::can(auth()->user(), ['payroll.view', 'hr.edit']))

            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold mb-1"><i class="fas fa-hand-holding-dollar ml-1 tone-text"></i>{{ __('مكافأة نهاية الخدمة') }}</h2>
                <p class="text-xs tone-muted mb-4">{{ __('حسب نظام العمل: نصف راتب عن كل سنة من أول 5 سنوات، وراتب كامل بعدها، على الأساسي + السكن.') }}</p>
                @if($employee->hire_date)
                    <p class="text-sm mb-3">{{ __('مدة الخدمة') }}: <b>{{ $eos['termination']['years'] }}</b> {{ __('سنة') }}</p>
                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="rounded-lg p-3 tone-soft">
                            <p class="text-xs">{{ __('عند إنهاء العقد') }}</p>
                            <p class="text-lg font-bold">{{ $fmt($eos['termination']['amount']) }}</p>
                        </div>
                        <div class="rounded-lg p-3 tone-faint">
                            <p class="text-xs tone-muted">{{ __('عند الاستقالة') }}</p>
                            <p class="text-lg font-bold tone-fg">{{ $fmt($eos['resignation']['amount']) }}</p>
                        </div>
                    </div>
                @else
                    <p class="text-sm tone-muted">{{ __('أضف تاريخ المباشرة لحساب المكافأة.') }}</p>
                @endif
            </div>

            @endif

            <div class="bg-white rounded-lg shadow-sm p-5 text-sm space-y-2">
                <div class="flex justify-between"><span class="tone-muted">{{ __('المشروع الحالي') }}</span>
                    @if($employee->project)<a href="{{ route('facility.projects.show', $employee->project) }}" class="tone-text">{{ $projectName($employee->project) }}</a>@else<span>{{ __('بدون مشروع') }}</span>@endif
                </div>
                <div class="flex justify-between"><span class="tone-muted">{{ __('تاريخ المباشرة') }}</span><span>{{ optional($employee->hire_date)->format('Y-m-d') ?: '—' }}</span></div>
                <div class="flex justify-between"><span class="tone-muted">{{ __('انتهاء العقد') }}</span><span>{{ optional($employee->contract_end_date)->format('Y-m-d') ?: '—' }}</span></div>
                <div class="flex justify-between"><span class="tone-muted">{{ __('الجوال') }}</span><span dir="ltr">{{ $employee->phone ?: '—' }}</span></div>
            </div>

            <div class="bg-white rounded-lg shadow-sm p-5 text-sm">
                <h3 class="font-semibold text-gray-800 mb-3">{{ __('السلف') }}</h3>
                @forelse($advances ?? [] as $adv)
                    <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-0">
                        <div>
                            <p class="font-medium">{{ number_format((float) $adv->amount, 2) }} {{ __('ريال') }}</p>
                            <p class="text-xs tone-muted">{{ __('قسط شهري') }}: {{ number_format((float) $adv->monthly_deduction, 2) }} — {{ $adv->reason ?: __('بدون سبب مسجل') }}</p>
                        </div>
                        <div class="text-left">
                            @if($adv->status === 'settled')
                                <span class="text-xs bg-green-100 text-green-700 rounded-full px-2 py-1">{{ __('مسددة') }}</span>
                            @elseif($adv->status === 'cancelled')
                                <span class="text-xs bg-gray-100 text-gray-500 rounded-full px-2 py-1">{{ __('ملغاة') }}</span>
                            @else
                                <span class="text-xs bg-amber-100 text-amber-700 rounded-full px-2 py-1">{{ __('متبقي') }}: {{ number_format((float) $adv->remaining, 2) }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-xs tone-muted mb-3">{{ __('لا سلف مسجلة.') }}</p>
                @endforelse

                <form method="POST" action="{{ route('facility.hr.employees.advances.store', $employee) }}" class="mt-4 pt-3 border-t border-gray-100 grid grid-cols-2 gap-2">
                    @csrf
                    <input type="number" step="0.01" min="1" name="amount" required placeholder="{{ __('مبلغ السلفة') }}" class="border rounded px-2 py-1.5 text-sm">
                    <input type="number" step="0.01" min="1" name="monthly_deduction" required placeholder="{{ __('القسط الشهري') }}" class="border rounded px-2 py-1.5 text-sm">
                    <input type="text" name="reason" placeholder="{{ __('السبب (اختياري)') }}" class="border rounded px-2 py-1.5 text-sm col-span-2">
                    <button type="submit" class="col-span-2 bg-blue-600 hover:bg-blue-700 text-white rounded px-3 py-1.5 text-sm">{{ __('تسجيل سلفة') }}</button>
                </form>
                <p class="text-xs tone-muted mt-2">{{ __('يخصم القسط تلقائيا من كل مسير حتى تنتهي السلفة.') }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
