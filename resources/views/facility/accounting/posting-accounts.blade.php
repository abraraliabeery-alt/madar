@extends('facility.layouts.app')

@section('title', __('ربط الحسابات وإعدادات المحاسبة'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('ربط الحسابات') }}</h1>
        <p class="text-sm">{{ __('اختر لكل عملية ترحيل آلي الحساب الذي ترحل إليه من دليل حسابات شركتك. اترك الخيار على "الافتراضي" للإبقاء على الحساب الحالي. التغيير يسري على القيود القادمة فقط.') }}</p>
    </div>

    @if(session('success'))<div class="mb-4 p-3 rounded bg-green-50 text-green-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded bg-red-50 text-red-800">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded bg-red-50 text-red-800">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ route('facility.accounting.posting-accounts.update') }}">
        @csrf
        @method('PUT')

        <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
            <h2 class="font-bold mb-3">{{ __('إعدادات المحاسبة للشركة') }}</h2>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm">{{ __('الإطار المحاسبي') }}</label>
                    <select name="accounting_framework" class="w-full border rounded px-2 py-1">
                        <option value="ifrs_full" @selected($facility->accountingFramework() === 'ifrs_full')>{{ __('المعايير الدولية الكاملة (IFRS) المعتمدة في المملكة') }}</option>
                        <option value="ifrs_sme" @selected($facility->accountingFramework() === 'ifrs_sme')>{{ __('المعيار الدولي للمنشآت الصغيرة والمتوسطة') }}</option>
                    </select>
                    <p class="text-xs tone-muted mt-1">{{ __('في معيار المنشآت الصغيرة والمتوسطة تحمل تكاليف الاقتراض على المصروفات ولا ترسمل على مشاريع التطوير.') }}</p>
                </div>
                <div>
                    <label class="text-sm">{{ __('بداية السنة المالية') }}</label>
                    <select name="fiscal_year_start_month" class="w-full border rounded px-2 py-1" @disabled($hasClosedYears)>
                        @foreach(range(1, 12) as $m)
                            <option value="{{ $m }}" @selected($facility->fiscalYearStartMonth() === $m)>{{ \Carbon\Carbon::create(2000, $m, 1)->locale('ar')->translatedFormat('F') }} ({{ $m }})</option>
                        @endforeach
                    </select>
                    @if($hasClosedYears)<p class="text-xs tone-muted mt-1">{{ __('لا تتغير بعد إقفال سنة مالية.') }}</p>@endif
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
            <h2 class="font-bold mb-2">{{ __('حسابات النقدية والبنوك') }}</h2>
            <p class="text-xs tone-muted mb-3">{{ __('تظهر في سندات القبض والصرف والتسوية البنكية وقائمة التدفقات النقدية.') }}</p>
            <label class="me-4"><input type="radio" name="cash_mode" value="pattern" @checked($cashChosen === null)> {{ __('تلقائي حسب رقم الحساب (11xx و12xx)') }}</label>
            <label><input type="radio" name="cash_mode" value="list" @checked($cashChosen !== null)> {{ __('القائمة التالية فقط') }}</label>
            <select name="cash_accounts[]" multiple size="6" class="w-full border rounded px-2 py-1 mt-3">
                @foreach($assetAccounts as $a)
                    <option value="{{ $a->id }}" @selected(in_array($a->id, $cashChosen ?? $cashCurrent, true))>{{ $a->account_code }} — {{ $a->account_name_ar }}</option>
                @endforeach
            </select>
        </div>

        @foreach($rows as $group => $items)
            <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
                <h2 class="font-bold mb-3">{{ __(\App\Support\PostingAccounts::GROUPS[$group] ?? $group) }}</h2>
                <table class="w-full text-sm">
                    <thead><tr><th class="text-start">{{ __('العملية') }}</th><th class="text-start">{{ __('الحساب الافتراضي') }}</th><th class="text-start">{{ __('الحساب المستخدم') }}</th></tr></thead>
                    <tbody>
                    @foreach($items as $r)
                        <tr>
                            <td>{{ __($r->label) }}</td>
                            <td dir="ltr" class="text-end">{{ $r->code }}{{ $r->default ? '' : ' *' }}</td>
                            <td>
                                <select name="map[{{ $r->key }}]" class="w-full border rounded px-2 py-1">
                                    <option value="">{{ __('الافتراضي') }} ({{ $r->code }})</option>
                                    @foreach($r->options as $a)
                                        @continue($a->account_code === $r->code)
                                        <option value="{{ $a->id }}" @selected($r->mapped_id === $a->id)>{{ $a->account_code }} — {{ $a->account_name_ar }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
        <p class="text-xs tone-muted mb-4">{{ __('* الحساب الافتراضي غير موجود بعد في دليلك، وينشأ تلقائيا عند أول ترحيل ما لم تربطه بحساب آخر.') }}</p>
        <button class="btn btn-primary">{{ __('حفظ الربط') }}</button>
    </form>
</div>
@endsection
