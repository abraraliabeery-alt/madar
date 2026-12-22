@extends('facility.layouts.app')

@section('title', __('سجل مقاولي الباطن'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'contracting.commercial.manage');
    $gTypes = ['performance' => __('ضمان حسن تنفيذ'), 'advance_payment' => __('ضمان دفعة مقدمة'), 'retention' => __('ضمان بديل المحتجز'), 'warranty' => __('ضمان صيانة'), 'other' => __('أخرى')];
    $gStatus = ['held' => __('لدينا'), 'returned' => __('معاد'), 'claimed' => __('مسيل')];
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('سجل مقاولي الباطن') }}</h1>
        <p class="text-sm">{{ __('كل مقاولي الباطن في المشاريع: قيمة العقد، المستخلص، المحتجز، الضمانات المقدمة منهم وانتهاؤها، والمطالبات وتقارير عدم المطابقة المفتوحة') }}</p>
    </div>
    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @forelse($rows as $r)
        @php $s = $r['sub']; $p = $projects->get($s->product_id); @endphp
        <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
            <div class="flex justify-between flex-wrap gap-2 mb-3">
                <div>
                    <p class="font-bold">{{ $s->tr('subcontractor_name') }}</p>
                    <p class="text-xs tone-muted">{{ $s->tr('scope') }} · <a href="{{ route('facility.projects.commercial', [$s->product_id, 'tab' => 'subcontracts']) }}">{{ $p?->title ?? '#' . $s->product_id }}</a> @if($s->phone)· {{ $s->phone }}@endif</p>
                </div>
                <div class="flex flex-wrap gap-4 text-sm">
                    <span>{{ __('قيمة العقد') }} <strong>{{ $fmt($s->value) }}</strong></span>
                    <span>{{ __('المستخلص') }} <strong>{{ $fmt($r['certified']) }}</strong> <span class="text-xs tone-muted">({{ (float) $s->value > 0 ? round($r['certified'] / (float) $s->value * 100) : 0 }}%)</span></span>
                    <span>{{ __('محتجز') }} <strong>{{ $fmt($r['retention']) }}</strong></span>
                    @if($r['claims_open'])<span class="tone-text">{{ __('مطالبات مفتوحة') }} {{ $r['claims_open'] }}</span>@endif
                    @if($r['ncrs_open'])<span class="tone-text">{{ __('عدم مطابقة مفتوح') }} {{ $r['ncrs_open'] }}</span>@endif
                </div>
            </div>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الضمان') }}</th><th>{{ __('البنك') }}</th><th>{{ __('الرقم') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الانتهاء') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($r['guarantees'] as $g)
                    <tr>
                        <td>{{ $gTypes[$g->type] ?? $g->type }}</td><td>{{ $g->bank_name }}</td><td>{{ $g->guarantee_number }}</td><td>{{ $fmt($g->amount) }}</td>
                        <td class="{{ $g->expires_soon ? 'tone-text font-semibold' : '' }}">{{ $g->expiry_date?->format('Y-m-d') ?? '—' }}@if($g->expires_soon) <i class="fas fa-triangle-exclamation"></i>@endif</td>
                        <td class="text-xs">{{ $gStatus[$g->status] ?? $g->status }}</td>
                        <td class="whitespace-nowrap">@if($canEdit && $g->status === 'held')
                            <details><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('إجراء') }}</summary>
                                <form method="POST" action="{{ route('facility.subcontractors.guarantees.update', $g) }}" class="grid gap-1 mt-1">@csrf
                                    <input type="hidden" name="action" value="extend"><input type="date" name="expiry_date" required><button class="btn btn-sm btn-outline-primary">{{ __('تمديد') }}</button>
                                </form>
                                <form method="POST" action="{{ route('facility.subcontractors.guarantees.update', $g) }}" class="mt-1">@csrf<input type="hidden" name="action" value="return"><button class="btn btn-sm btn-outline-primary">{{ __('إعادة للمقاول') }}</button></form>
                                <form method="POST" action="{{ route('facility.subcontractors.guarantees.update', $g) }}" class="mt-1" onsubmit="return confirm(@js(__('تسييل الضمان يسجل المبلغ في البنك كإيراد. تكمل؟')))">@csrf<input type="hidden" name="action" value="claim"><button class="btn btn-sm btn-outline-danger">{{ __('تسييل') }}</button></form>
                            </details>
                        @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-xs tone-muted">{{ __('لا توجد ضمانات مسجلة من هذا المقاول') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            @if($canEdit)
            <details class="mt-2"><summary class="cursor-pointer tone-text text-xs font-semibold">{{ __('تسجيل ضمان من المقاول') }}</summary>
                <form method="POST" action="{{ route('facility.subcontractors.guarantees.store', $s) }}" class="grid grid-cols-2 md:grid-cols-7 gap-2 mt-2 items-end">@csrf
                    <select name="type">@foreach($gTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <input name="bank_name" placeholder="{{ __('البنك') }}">
                    <input name="guarantee_number" placeholder="{{ __('رقم الضمان') }}">
                    <input type="number" step="0.01" min="0.01" name="amount" placeholder="{{ __('المبلغ') }}" value="{{ round((float) $s->value * 0.05, 2) }}" required>
                    <input type="date" name="issue_date" title="{{ __('تاريخ الإصدار') }}">
                    <input type="date" name="expiry_date" title="{{ __('تاريخ الانتهاء') }}">
                    <button class="btn btn-sm btn-primary">{{ __('تسجيل') }}</button>
                </form>
            </details>
            @endif
        </div>
    @empty
        <div class="bg-white rounded-lg shadow-sm p-8 text-center tone-muted">{{ __('لا يوجد مقاولو باطن — يضافون من تبويب مقاولو الباطن في صفحة التجاري لكل مشروع') }}</div>
    @endforelse
</div>
@endsection
