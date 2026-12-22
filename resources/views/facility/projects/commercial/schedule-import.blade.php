@extends('facility.layouts.app')

@section('title', __('معاينة استيراد الجدول الزمني'))

@section('content')
@php
    $formats = ['mspdi' => 'MS Project XML', 'xer' => 'Primavera XER', 'p6xml' => 'Primavera P6 XML'];
    $acts = $parsed['activities'];
@endphp
<div class="container mx-auto px-4 my-8 max-w-7xl space-y-4">
    <div class="flex justify-between items-start">
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ __('معاينة استيراد الجدول الزمني') }}</h1>
            <p class="text-sm text-gray-500">{{ $parsed['file_name'] ?? '' }} · {{ $formats[$parsed['format']] }} · {{ count($acts) }} {{ __('نشاط') }} · {{ count($parsed['links']) }} {{ __('علاقة') }}
                @if($parsed['project']['name']) · {{ $parsed['project']['name'] }} @endif</p>
        </div>
        <a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'schedule']) }}" class="bg-gray-100 hover:bg-gray-200 rounded-lg px-4 py-2 text-sm">{{ __('إلغاء') }}</a>
    </div>

    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ session('error') }}</div>@endif
    @foreach($parsed['warnings'] as $w)
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-2 text-sm">{{ $w }}</div>
    @endforeach
    <p class="text-sm text-gray-600">{{ __('لكل نشاط اختر: مرحلة جديدة، أو تحديث مرحلة موجودة (تتغير تواريخها ونسبة إنجازها)، أو تجاهل. اقترحت الربط حسب الاستيراد السابق أو تطابق الاسم. لا يحفظ شيء قبل الضغط على «استيراد».') }}</p>

    <form method="POST" action="{{ route('facility.projects.phases.schedule-commit', [$project, $token]) }}">
        @csrf
        <div class="bg-white rounded-lg shadow overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50"><tr>
                    <th class="px-3 py-2 text-right">{{ __('الرمز') }}</th><th class="px-3 py-2 text-right">{{ __('النشاط') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('البداية') }}</th><th class="px-3 py-2 text-right">{{ __('النهاية') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('الإنجاز') }}</th><th class="px-3 py-2 text-right">{{ __('بنود الكميات') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('الحفظ في') }}</th>
                </tr></thead>
                <tbody>
                @foreach($acts as $key => $a)
                    <tr class="border-t">
                        <td class="px-3 py-1 text-xs text-gray-500" dir="ltr">{{ $a['code'] }}</td>
                        <td class="px-3 py-1">{{ $a['name'] }} @if($a['milestone'])<span class="text-xs bg-purple-100 text-purple-800 rounded px-1">{{ __('معلم') }}</span>@endif
                            @if($a['wbs'])<div class="text-xs text-gray-400">{{ $a['wbs'] }}</div>@endif</td>
                        <td class="px-3 py-1" dir="ltr">{{ $a['start'] }}</td>
                        <td class="px-3 py-1" dir="ltr">{{ $a['finish'] }}</td>
                        <td class="px-3 py-1">{{ $a['percent'] }}%</td>
                        <td class="px-3 py-1 text-xs" dir="ltr">
                            @foreach($a['boq_codes'] as $c)<span class="{{ isset($boqCodes[$c]) ? 'text-green-700' : 'text-gray-400 line-through' }}">{{ $c }}</span> @endforeach
                        </td>
                        <td class="px-3 py-1">
                            <select name="map[{{ $key }}]" class="border rounded px-2 py-1 text-sm">
                                <option value="new" @selected($mapping[$key] === 'new')>{{ __('مرحلة جديدة') }}</option>
                                <option value="skip">{{ __('تجاهل') }}</option>
                                @foreach($phases as $ph)
                                    <option value="{{ $ph->id }}" @selected($mapping[$key] === (string) $ph->id)>{{ __('تحديث:') }} {{ $ph->tr('name') }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex items-center gap-4 mt-4">
            <label class="text-sm flex items-center gap-2"><input type="checkbox" name="link_boq" value="1" checked> {{ __('ربط بنود جدول الكميات بالرمز (حقل Text1 في MS Project)') }}</label>
            <button class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-6 py-2">{{ __('استيراد') }}</button>
        </div>
    </form>
</div>
@endsection
