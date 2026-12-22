@extends('facility.layouts.app')

@section('title', __('ملف حماية الأجور') . ' ' . $run->period)

@section('content')
<div class="container mx-auto px-4 py-6">
    <a href="{{ route('facility.hr.payroll.show', $run) }}" class="text-sm text-indigo-600">← {{ __('مسيّر رواتب') }} {{ $run->period }}</a>
    <div class="flex flex-wrap items-center justify-between gap-3 mt-1 mb-6">
        <h1 class="text-2xl font-bold">{{ __('ملف حماية الأجور') }} — {{ $run->period }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('facility.hr.payroll.wps-settings') }}" class="px-4 py-2.5 bg-gray-100 rounded-lg text-sm">{{ __('إعدادات حماية الأجور') }}</a>
            @if(!$file['issues'])
            <a href="{{ route('facility.hr.payroll.wps.download', $run) }}" class="px-4 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold"><i class="fas fa-download me-1"></i>{{ __('تنزيل الملف') }}</a>
            @endif
        </div>
    </div>

    @if($file['issues'])
    <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
        <p class="font-semibold text-red-800 mb-2">{{ __('يلزم تصحيح التالي قبل تنزيل الملف') }}</p>
        <ul class="list-disc pe-5 text-sm text-red-700 space-y-1">
            @foreach($file['issues'] as $issue)<li>{{ $issue }}</li>@endforeach
        </ul>
    </div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6 text-sm">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-gray-500">{{ __('رقم المنشأة') }}</div><div class="font-bold" dir="ltr">{{ $file['settings']->mol_establishment_number ?: '—' }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-gray-500">{{ __('حساب الصرف') }}</div><div class="font-bold text-xs" dir="ltr">{{ $file['settings']->iban ?: '—' }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-gray-500">{{ __('عدد الموظفين') }}</div><div class="font-bold">{{ count($file['rows']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-gray-500">{{ __('إجمالي الصافي') }}</div><div class="font-bold">{{ number_format($file['total'], 2) }}</div></div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600"><tr>
                <th class="px-3 py-2">{{ __('الموظف') }}</th><th class="px-3 py-2">{{ __('الهوية / الإقامة') }}</th><th class="px-3 py-2">{{ __('البنك') }}</th><th class="px-3 py-2">IBAN</th>
                <th class="px-3 py-2">{{ __('الأساسي') }}</th><th class="px-3 py-2">{{ __('السكن') }}</th><th class="px-3 py-2">{{ __('إضافات أخرى') }}</th><th class="px-3 py-2">{{ __('الاستقطاعات') }}</th><th class="px-3 py-2">{{ __('الصافي') }}</th>
            </tr></thead>
            <tbody class="divide-y">
                @foreach($file['rows'] as $r)
                <tr>
                    <td class="px-3 py-2">{{ $r['name'] }}</td><td class="px-3 py-2" dir="ltr">{{ $r['id_number'] }}</td>
                    <td class="px-3 py-2">{{ \App\Services\WpsFileService::BANKS[$r['bank_code']] ?? $r['bank_code'] }}</td><td class="px-3 py-2 text-xs" dir="ltr">{{ $r['iban'] }}</td>
                    <td class="px-3 py-2">{{ $r['basic'] }}</td><td class="px-3 py-2">{{ $r['housing'] }}</td><td class="px-3 py-2">{{ $r['other'] }}</td><td class="px-3 py-2">{{ $r['deductions'] }}</td><td class="px-3 py-2 font-semibold">{{ $r['net'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-3">{{ __('الملف بصيغة CSV: سطور بيانات المنشأة ثم سطر لكل موظف. ارفعه على منصة مدد أو بوابة بنكك؛ إن طلب بنكك ترتيب أعمدة مختلفا فأبلغنا بالقالب.') }}</p>
</div>
@endsection
