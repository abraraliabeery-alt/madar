@extends('facility.layouts.app')

@section('title', __('أمر الشراء ') . ($po->reference ?? ''))

@section('content')
@php $desc = $po->translations->firstWhere('locale', app()->getLocale()) ?? $po->translations->first();
$labels = ['draft'=>__('مسودة'),'sent'=>__('مرسل'),'accepted'=>__('مقبول'),'invoiced'=>__('مفوتر'),'paid'=>__('مدفوع'),'completed'=>__('مكتمل'),'cancelled'=>__('ملغي')]; @endphp
<div class="p-6 max-w-5xl">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $po->reference }} — {{ $po->title() }} <x-audit-link :model="$po" class="text-xs font-normal tone-muted ms-2" /></h1>
            <p class="text-sm text-gray-500 mt-1">
                {{ __('المورد:') }} {{ $po->supplier_display_name ?? '—' }}@if($po->supplier_phone) · <span dir="ltr">{{ $po->supplier_phone }}</span>@endif
                @if($po->product) {{ __('· المشروع:') }} <a href="{{ route('facility.projects.show', $po->product) }}" class="text-indigo-600 hover:underline">{{ ($po->product->translations->firstWhere('locale', app()->getLocale()) ?? $po->product->translations->first())?->title ?? __('مشروع #').$po->product->id }}</a>@endif
            </p>
        </div>
        <div class="flex gap-2">
            @if($po->status === 'draft')
                @if(($po->supplier_facility_id || $po->supplier_name) && $po->items()->exists())
                <form method="POST" action="{{ route('facility.procurement.send', $po) }}">@csrf@php $noSupplier = blank($po->supplier_display_name); @endphp<button class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-semibold disabled:opacity-50 disabled:cursor-not-allowed" @disabled($noSupplier) @if($noSupplier) title="{{ __('يجب تحديد المورد قبل إرسال أمر الشراء') }}" @endif>{{ __('إرسال للمورد') }}</button>@if($noSupplier)<p class="text-xs text-red-700 mt-1">{{ __('يجب تحديد المورد قبل إرسال أمر الشراء') }}</p>@endif</form>
                @else
                <button disabled title="{{ !$po->supplier_facility_id && !$po->supplier_name ? __('حدد المورد أولا') : __('أضف بندا واحدا على الأقل') }}" class="px-4 py-2 bg-gray-300 text-gray-500 rounded-lg text-sm font-semibold cursor-not-allowed">{{ __('إرسال للمورد') }}</button>
                @endif
            @endif
            @if($po->status === 'sent')
            <form method="POST" action="{{ route('facility.procurement.accept', $po) }}">@csrf@php $noSupplier = blank($po->supplier_display_name); @endphp<button class="px-4 py-2 bg-green-600 text-white rounded-lg text-sm font-semibold disabled:opacity-50 disabled:cursor-not-allowed" @disabled($noSupplier) @if($noSupplier) title="{{ __('يجب تحديد المورد قبل قبول أمر الشراء') }}" @endif>{{ __('تأكيد القبول + توليد فاتورة مورد') }}</button>@if($noSupplier)<p class="text-xs text-red-700 mt-1">{{ __('يجب تحديد المورد قبل قبول أمر الشراء') }}</p>@endif</form>
            @endif
            @if(in_array($po->status, ['draft','sent','accepted']))
            <form method="POST" action="{{ route('facility.procurement.cancel', $po) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('إلغاء الأمر؟')) }})">@csrf<button class="px-4 py-2 bg-red-50 text-red-600 rounded-lg text-sm font-semibold">{{ __('إلغاء') }}</button></form>
            @endif
        </div>
    </div>

    @if($errors->any())<div class="bg-red-50 text-red-600 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('الحالة') }}</p><p class="font-bold">{{ $labels[$po->status] ?? $po->status }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('الإجمالي (شامل الضريبة)') }}</p><p class="font-bold text-indigo-600">{{ number_format($po->total, 2) }} {{ $po->currency === 'SAR' || !$po->currency ? __('ر.س') : $po->currency }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('تاريخ الاستحقاق') }}</p><p class="font-bold">{{ $po->due_date?->format('Y-m-d') ?? '—' }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><p class="text-xs text-gray-500">{{ __('فاتورة المورد') }}</p><p class="font-bold">{{ $invoice ? $invoice->invoice_number : '—' }}@if($invoice) <span class="text-xs font-normal text-gray-500">{{ __('متبقي') }} {{ number_format($invoice->remaining_amount, 2) }}</span>@endif</p></div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('البند') }}</th>
                    <th class="px-4 py-3">{{ __('الوحدة') }}</th>
                    <th class="px-4 py-3">{{ __('الكمية') }}</th>
                    <th class="px-4 py-3">{{ __('المستلم') }}</th>
                    <th class="px-4 py-3">{{ __('سعر الوحدة') }}</th>
                    <th class="px-4 py-3">{{ __('الإجمالي') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach($po->items as $item)
                <tr>
                    <td class="px-4 py-3 font-semibold">{{ $item->description }}</td>
                    <td class="px-4 py-3">{{ $item->unit ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $item->quantity + 0 }}</td>
                    <td class="px-4 py-3 {{ $item->received_qty >= $item->quantity ? 'text-green-600 font-semibold' : 'text-orange-600' }}">{{ $item->received_qty + 0 }}</td>
                    <td class="px-4 py-3">{{ number_format($item->unit_price, 2) }}</td>
                    <td class="px-4 py-3 font-semibold">{{ number_format($item->total, 2) }}</td>
                </tr>
                @endforeach
                <tr class="bg-gray-50 text-sm">
                    <td colspan="5" class="px-4 py-2 text-gray-600">{{ __('الإجمالي قبل الضريبة') }}</td>
                    <td class="px-4 py-2 font-semibold">{{ number_format($po->subtotal, 2) }}</td>
                </tr>
                <tr class="bg-gray-50 text-sm">
                    <td colspan="5" class="px-4 py-2 text-gray-600">{{ __('الضريبة (') }}{{ $po->tax_rate + 0 }}%)</td>
                    <td class="px-4 py-2 font-semibold">{{ number_format($po->tax_amount, 2) }}</td>
                </tr>
                <tr class="bg-gray-100 font-bold">
                    <td colspan="5" class="px-4 py-3">{{ __('الإجمالي') }}</td>
                    <td class="px-4 py-3 text-indigo-600">{{ number_format($po->total, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if(in_array($po->status, ['invoiced', 'paid'], true) && $po->items->contains(fn ($i) => $i->received_qty < $i->quantity))
    <form method="POST" action="{{ route('facility.procurement.receive', $po) }}" class="bg-white rounded-lg shadow-sm p-5 mt-4">
        @csrf
        <h2 class="font-bold text-gray-700 mb-3">{{ __('تسجيل استلام كميات') }}</h2>
        <div class="space-y-2">
            @foreach($po->items as $item)
            @php $remaining = max(0, $item->quantity - $item->received_qty); @endphp
            <div class="flex items-center gap-3 text-sm">
                <span class="w-40 font-semibold">{{ $item->description }}</span>
                <span class="text-gray-500 text-xs">{{ __('متبقي:') }} {{ $remaining + 0 }} {{ $item->unit }}</span>
                <input type="number" name="items[{{ $item->id }}]" step="0.001" min="0" max="{{ $remaining }}" value="{{ $remaining }}"
                    {{ $remaining <= 0 ? 'disabled' : '' }} class="w-28 rounded-lg border-gray-300 text-sm">
            </div>
            @endforeach
        </div>
        <button class="mt-4 px-5 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold">{{ __('تسجيل الاستلام') }}</button>
    </form>
    @endif

    @if($invoice && $invoice->remaining_amount > 0 && in_array($po->status, ['invoiced', 'completed']) && \App\Support\FacilityAccess::can(auth()->user(), 'payments.edit'))
    <form method="POST" action="{{ route('facility.procurement.pay', $po) }}" class="bg-white rounded-lg shadow-sm p-5 mt-4">
        @csrf
        <h2 class="font-bold text-gray-700 mb-3">{{ __('سداد المورد') }} <span class="text-xs font-normal text-gray-500">{{ __('(متبقي') }} {{ number_format($invoice->remaining_amount, 2) }} {{ $po->currency === 'SAR' || !$po->currency ? __('ر.س') : $po->currency }})</span></h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm text-gray-600 mb-1">{{ __('المبلغ') }}</label>
                <input type="number" name="amount" step="0.01" min="0.01" max="{{ $invoice->remaining_amount }}" value="{{ $invoice->remaining_amount }}" required class="w-full rounded-lg border-gray-300 text-sm">
            </div>
            <div>
                <label class="block text-sm text-gray-600 mb-1">{{ __('طريقة الدفع') }}</label>
                <select name="payment_method" required class="w-full rounded-lg border-gray-300 text-sm">
                    <option value="bank_transfer">{{ __('تحويل بنكي') }}</option>
                    <option value="cash">{{ __('نقدي') }}</option>
                    <option value="check">{{ __('شيك') }}</option>
                    <option value="online">{{ __('إلكتروني') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-sm text-gray-600 mb-1">{{ __('رقم المرجع') }}</label>
                <input name="reference_number" class="w-full rounded-lg border-gray-300 text-sm">
            </div>
        </div>
        <button class="mt-4 px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold">{{ __('تسجيل السداد') }}</button>
    </form>
    @endif

    @if(\App\Support\CustomFields::fields('purchase_order', $po->facility_id)->isNotEmpty())
    <form method="POST" action="{{ route('facility.procurement.fields', $po) }}" class="mt-4">
        @csrf @method('PUT')
        <x-custom-fields entity="purchase_order" :model="$po" />
        <button type="submit" class="px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('حفظ الحقول الإضافية') }}</button>
    </form>
    @endif

    @if($desc?->description)
    <div class="bg-white rounded-lg shadow-sm p-5 mt-4">
        <h2 class="font-bold text-gray-700 mb-2">{{ __('ملاحظات') }}</h2>
        <p class="text-sm text-gray-600">{{ $desc->description }}</p>
    </div>
    @endif
</div>
@endsection
