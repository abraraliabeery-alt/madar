@extends('facility.layouts.app')

@section('title', __('طلبات الموافقة'))

@php
    use App\Support\ApprovalChain;
    $statusLabels = ['pending' => __('بانتظار الاعتماد'), 'approved' => __('معتمد'), 'rejected' => __('مرفوض')];
    $money = fn ($v) => number_format((float) $v, 2);
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('طلبات الموافقة') }}</h1>
        <p class="text-sm tone-muted">{{ __('عندما يتجاوز المبلغ حد اعتماد الموظف لا ينفذ الإجراء ويرفع هنا. يعتمده صاحب الحد الأعلى، وإذا لم يكف حده تنتقل الموافقة للمستوى الأعلى. عند الاعتماد النهائي ينفذ الإجراء تلقائيا.') }}</p>
    </div>

    @if($errors->any())<div class="rounded-lg tone-outline p-3 text-sm mb-4">{{ $errors->first() }}</div>@endif

    <h2 class="text-sm font-semibold mb-3"><i class="fas fa-inbox ml-1 tone-text"></i>{{ __('بانتظار قرارك') }} <span class="tone-muted">({{ $waiting->count() }})</span></h2>
    @forelse($waiting as $a)
        @php $can = $forMe->contains('id', $a->id); $link = ApprovalChain::link($a); @endphp
        <div class="bg-white rounded-lg shadow-sm p-5 mb-3">
            <div class="flex items-start justify-between flex-wrap gap-3">
                <div>
                    <p class="font-semibold">{{ __(ApprovalChain::TYPES[$a->type][0] ?? $a->type) }} — <span class="tone-text">{{ $money($a->amount) }} {{ __('ر.س') }}</span></p>
                    <p class="text-xs tone-muted mt-1">
                        @if($a->payload['summary'] ?? null){{ $a->payload['summary'] }} · @endif
                        {{ __('طلبه') }} {{ $a->requester?->name ?? '—' }} · {{ $a->created_at?->diffForHumans() }}
                        @if(($a->payload['requester_limit'] ?? null) !== null) · {{ __('حده') }} {{ $money($a->payload['requester_limit']) }}@endif
                    </p>
                    @if($a->steps)
                        <p class="text-xs mt-1"><i class="fas fa-stairs ml-1 tone-text"></i>{{ __('وافق عليه') }}: {{ ApprovalChain::stepsText($a) }}</p>
                    @endif
                    @if($link)<a href="{{ $link }}" class="text-xs"><i class="fas fa-arrow-up-right-from-square ml-1"></i>{{ __('فتح المستند') }}</a>@endif
                </div>
                @if($can)
                    <form method="POST" action="{{ route('facility.approval-requests.decide', $a) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <input name="notes" maxlength="500" placeholder="{{ __('ملاحظة (اختياري)') }}" class="text-sm">
                        <button name="decision" value="approved" class="btn btn-primary btn-sm"><i class="fas fa-circle-check me-1"></i>{{ __('اعتماد') }}</button>
                        <button name="decision" value="rejected" class="btn btn-outline-secondary btn-sm" onclick="return confirm({{ \Illuminate\Support\Js::from(__('رفض الطلب؟')) }})"><i class="fas fa-ban me-1"></i>{{ __('رفض') }}</button>
                    </form>
                @else
                    <span class="text-xs tone-muted">{{ __('بانتظار صاحب حد أعلى') }}</span>
                @endif
            </div>
        </div>
    @empty
        <p class="text-sm tone-muted mb-6">{{ __('لا توجد طلبات بانتظارك.') }}</p>
    @endforelse

    <h2 class="text-sm font-semibold mb-3 mt-8"><i class="fas fa-paper-plane ml-1 tone-text"></i>{{ __('طلباتي') }}</h2>
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-8">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('صاحب القرار') }}</th><th>{{ __('التاريخ') }}</th></tr></thead>
            <tbody>
                @forelse($mine as $a)
                    <tr>
                        <td>{{ __(ApprovalChain::TYPES[$a->type][0] ?? $a->type) }}@if($a->payload['summary'] ?? null) <span class="tone-muted text-xs">— {{ $a->payload['summary'] }}</span>@endif</td>
                        <td>{{ $money($a->amount) }}</td>
                        <td><span class="px-2 py-0.5 rounded-full text-xs {{ $a->status === 'approved' ? 'tone-soft' : 'tone-outline' }}">{{ $statusLabels[$a->status] ?? $a->status }}</span></td>
                        <td>{{ $a->decider?->name ?? ($a->steps ? ApprovalChain::stepsText($a) : '—') }}</td>
                        <td class="whitespace-nowrap" dir="ltr">{{ ($a->decided_at ?? $a->created_at)?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center tone-muted py-4">{{ __('لم ترفع أي طلبات بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($decided->isNotEmpty())
        <h2 class="text-sm font-semibold mb-3"><i class="fas fa-clock-rotate-left ml-1 tone-text"></i>{{ __('آخر القرارات') }}</h2>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('مقدم الطلب') }}</th><th>{{ __('السلسلة') }}</th><th>{{ __('القرار') }}</th><th>{{ __('التاريخ') }}</th></tr></thead>
                <tbody>
                    @foreach($decided as $a)
                        <tr>
                            <td>{{ __(ApprovalChain::TYPES[$a->type][0] ?? $a->type) }}@if($a->payload['summary'] ?? null) <span class="tone-muted text-xs">— {{ $a->payload['summary'] }}</span>@endif</td>
                            <td>{{ $money($a->amount) }}</td>
                            <td>{{ $a->requester?->name ?? '—' }}</td>
                            <td class="text-xs">{{ ApprovalChain::stepsText($a) ?: '—' }}</td>
                            <td><span class="px-2 py-0.5 rounded-full text-xs {{ $a->status === 'approved' ? 'tone-soft' : 'tone-outline' }}">{{ $statusLabels[$a->status] ?? $a->status }}</span> {{ $a->decider?->name }}</td>
                            <td class="whitespace-nowrap" dir="ltr">{{ $a->decided_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
