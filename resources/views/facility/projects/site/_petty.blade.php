@php
    $types = \App\Models\ProjectCostEntry::typeLabels();
    $txTypes = \App\Support\SiteLabels::map(\App\Support\SiteLabels::TX_TYPES);
    $canSpend = $can('pettycash.edit');
    $canApprovePc = $can('pettycash.approve');
@endphp

@if($funds->isEmpty())
    <div class="bg-white rounded-lg shadow-sm p-8 text-center tone-muted">
        {{ __('لا توجد عهدة نقدية لهذا المشروع أو باسمك.') }}
        @if(\App\Support\FacilityAccess::canOpen('facility.petty-cash.index'))<a href="{{ route('facility.petty-cash.index') }}">{{ __('افتح عهدة من صفحة العهد النقدية') }}</a>@endif
    </div>
@else
<div class="grid md:grid-cols-2 gap-4 mb-6">
    @foreach($funds as ['fund' => $f, 'balance' => $b])
        <div class="bg-white rounded-lg shadow-sm p-4">
            <div class="flex justify-between items-start mb-3">
                <div><p class="font-bold">{{ $f->tr('name') }}</p><p class="text-xs tone-muted">{{ __('أمين العهدة') }}: {{ $f->custodian?->name }}</p></div>
                <div class="text-end"><p class="text-xs tone-muted">{{ __('الرصيد المتاح') }}</p><p class="text-xl font-bold">{{ $fmt($b['available']) }}</p>@if($b['pending'] > 0)<p class="text-[11px] tone-text">{{ __('بانتظار الاعتماد') }} {{ $fmt($b['pending']) }}</p>@endif</div>
            </div>
            @if($canSpend && $f->status === 'active')
            <form method="POST" action="{{ route('facility.projects.site.petty.expense', [$project, $f]) }}" class="grid grid-cols-2 gap-2">
                @csrf
                <div><label>{{ __('التاريخ') }}</label><input type="date" name="transaction_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="w-full" required></div>
                <div><label>{{ __('نوع التكلفة') }}</label><select name="cost_type" class="w-full">@foreach($types as $k => $l)<option value="{{ $k }}" @selected($k === 'materials')>{{ $l }}</option>@endforeach</select></div>
                <div><label>{{ __('المبلغ قبل الضريبة') }}</label><input type="number" step="0.01" min="0.01" name="amount" class="w-full" required></div>
                <div><label>{{ __('ضريبة القيمة المضافة') }}</label><input type="number" step="0.01" min="0" name="vat_amount" class="w-full"></div>
                <div><label>{{ __('المورد') }}</label><input name="supplier_name" class="w-full"></div>
                <div><label>{{ __('رقم الإيصال') }}</label><input name="receipt_number" class="w-full"></div>
                <div class="col-span-2"><label>{{ __('البند') }}</label><select name="boq_item_id" class="w-full"><option value="">—</option>@foreach($boq as $bi)<option value="{{ $bi->id }}">{{ $boqLabel($bi) }}</option>@endforeach</select></div>
                <div class="col-span-2">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'description', 'label' => __('البيان'), 'requiredFirst' => true]]])</div>
                <div class="col-span-2"><button class="btn btn-primary"><i class="fas fa-receipt me-1"></i>{{ __('تسجيل مصروف') }}</button></div>
            </form>
            @endif
        </div>
    @endforeach
</div>
@endif

<div class="bg-white rounded-lg shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العهدة') }}</th><th>{{ __('النوع') }}</th><th>{{ __('البيان') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الضريبة') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
        <tbody>
        @forelse($transactions as $t)
            <tr>
                <td>{{ $t->transaction_date->format('Y-m-d') }}</td>
                <td class="text-xs">{{ $t->fund?->tr('name') }}</td>
                <td>{{ $txTypes[$t->type] ?? $t->type }}@if($t->type === 'expense') <span class="text-[11px] tone-muted">· {{ $types[$t->cost_type] ?? '' }}</span>@endif</td>
                <td>{{ $t->tr('description') }} @if($t->supplier_name)<span class="text-[11px] tone-muted">— {{ $t->supplier_name }} {{ $t->receipt_number }}</span>@endif</td>
                <td>{{ $fmt($t->amount) }}</td><td>{{ (float) $t->vat_amount ? $fmt($t->vat_amount) : '—' }}</td>
                <td class="text-xs {{ $t->status === 'pending' ? 'tone-text font-semibold' : '' }}">{{ $status($t->status) }}</td>
                <td class="whitespace-nowrap">
                    @if($t->status === 'pending' && $canApprovePc && (int) $t->product_id === (int) $project->id)
                        <form method="POST" action="{{ route('facility.projects.site.petty.approve', [$project, $t]) }}" class="inline">@csrf<button class="btn btn-sm btn-primary" title="{{ __('اعتماد') }}"><i class="fas fa-check"></i></button></form>
                        <form method="POST" action="{{ route('facility.projects.site.petty.approve-reject', [$project, $t]) }}" class="inline">@csrf<button class="btn btn-sm btn-outline-danger" title="{{ __('رفض') }}"><i class="fas fa-xmark"></i></button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center tone-muted py-6">{{ __('لا توجد حركات') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
