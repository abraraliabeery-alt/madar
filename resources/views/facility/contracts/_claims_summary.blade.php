{{-- الدفعات والمستخلصات: كم انفوتر وكم انحصل من العقد، وكل فاتورة بحالتها --}}
@php
    $claims = $contract->invoices->where('invoice_type', '!=', 'purchase')->sortBy('due_date');
    $issued = $claims->whereNotIn('status', ['draft', 'cancelled']);
    $billed = (float) $issued->sum(fn ($i) => $i->net_amount ?? $i->amount);
    $collected = (float) $contract->payments->where('status', 'confirmed')->sum('amount');
    $value = (float) $contract->total_amount;
    $pct = fn ($v) => $value > 0 ? min(100, round($v / $value * 100)) : 0;
    $statusLabels = ['draft' => __('مسودة'), 'sent' => __('مرسلة'), 'paid' => __('مدفوعة'), 'overdue' => __('متأخرة'), 'cancelled' => __('ملغاة')];
    $statusColors = ['draft' => 'tone-outline', 'sent' => 'tone-soft', 'paid' => 'tone-solid', 'overdue' => 'tone-alert', 'cancelled' => 'tone-outline'];
@endphp
<div class="bg-gray-50 rounded-lg p-6 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h5 class="text-lg font-semibold text-gray-800">{{ __('الدفعات والتحصيل') }}</h5>
        <a href="{{ route('facility.invoices.index', ['search' => $contract->contract_number]) }}" class="text-sm tone-text hover:underline">{{ __('كل فواتير العقد') }}</a>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-center mb-4">
        <div class="bg-white rounded-lg p-3"><p class="text-xs text-gray-500">{{ __('قيمة العقد') }}</p><p class="font-bold text-gray-800">{{ number_format($value) }}</p></div>
        <div class="bg-white rounded-lg p-3"><p class="text-xs text-gray-500">{{ __('المفوتر') }}</p><p class="font-bold tone-fg">{{ number_format($billed) }} <span class="text-xs text-gray-400">({{ $pct($billed) }}%)</span></p></div>
        <div class="bg-white rounded-lg p-3"><p class="text-xs text-gray-500">{{ __('المحصل') }}</p><p class="font-bold tone-text">{{ number_format($collected) }} <span class="text-xs text-gray-400">({{ $pct($collected) }}%)</span></p></div>
        <div class="bg-white rounded-lg p-3"><p class="text-xs text-gray-500">{{ __('المتبقي من العقد') }}</p><p class="font-bold tone-fg">{{ number_format(max(0, $value - $collected)) }}</p></div>
    </div>

    @if($claims->isEmpty())
        <p class="text-sm text-gray-500">{{ __('لا توجد فواتير على هذا العقد بعد.') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-right">
                <thead class="text-xs text-gray-500">
                    <tr>
                        <th class="py-2 px-2">{{ __('الفاتورة') }}</th>
                        <th class="py-2 px-2">{{ __('الاستحقاق') }}</th>
                        <th class="py-2 px-2">{{ __('المبلغ') }}</th>
                        <th class="py-2 px-2">{{ __('المتبقي') }}</th>
                        <th class="py-2 px-2">{{ __('الحالة') }}</th>
                        <th class="py-2 px-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($claims as $inv)
                        @php $late = $inv->remaining_amount > 0 && !in_array($inv->status, ['paid', 'cancelled', 'draft'], true) && $inv->due_date && $inv->due_date->isPast(); @endphp
                        <tr class="border-t border-gray-200 {{ $late ? 'tone-alert-row' : '' }}">
                            <td class="py-2 px-2 whitespace-nowrap"><a href="{{ route('facility.invoices.show', $inv) }}" class="tone-text hover:underline">{{ $inv->invoice_number ?: ('#' . $inv->id) }}</a></td>
                            <td class="py-2 px-2 whitespace-nowrap {{ $late ? 'tone-text font-bold' : '' }}">{{ optional($inv->due_date)->format('Y-m-d') }}</td>
                            <td class="py-2 px-2 whitespace-nowrap">{{ number_format($inv->net_amount ?? $inv->amount, 2) }}</td>
                            <td class="py-2 px-2 whitespace-nowrap">{{ number_format($inv->remaining_amount, 2) }}</td>
                            <td class="py-2 px-2"><span class="px-2 py-0.5 rounded-full text-xs {{ $late ? 'tone-alert' : ($statusColors[$inv->status] ?? 'tone-outline') }}">{{ $late ? __('متأخرة') : ($statusLabels[$inv->status] ?? $inv->status) }}</span></td>
                            <td class="py-2 px-2 whitespace-nowrap">
                                @if($inv->status === 'draft')
                                    <form method="POST" action="{{ route('facility.invoices.issue', $inv) }}" class="inline">
                                        @csrf
                                        <button class="tone-text text-xs font-semibold"><i class="fas fa-paper-plane ml-1"></i>{{ __('إصدار') }}</button>
                                    </form>
                                @elseif(in_array($inv->status, ['sent', 'overdue'], true) && $inv->remaining_amount > 0)
                                    <a href="{{ route('facility.payments.create', ['invoice_id' => $inv->id]) }}" class="tone-text text-xs font-semibold"><i class="fas fa-hand-holding-dollar ml-1"></i>{{ __('تسجيل دفعة') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
