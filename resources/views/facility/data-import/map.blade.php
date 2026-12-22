@extends('facility.layouts.app')

@section('title', __('ترحيل البيانات') . ' — ' . $entity->label())

@section('content')
@php
    $fields = $entity->fields();
    $errorCount = count($problems);
    $fileErrors = $problems[0] ?? [];
    $okCount = count(array_diff_key($rows, $problems));
@endphp
<div class="container mx-auto px-4 my-8 max-w-7xl space-y-6">
    <div class="flex justify-between items-center">
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ $entity->label() }}</h1>
            <p class="text-sm text-gray-500">{{ $upload['file'] }} — {{ number_format(count($rows)) }} {{ __('سطر') }}</p>
        </div>
        <a href="{{ route('facility.data-import.index') }}" class="text-sm text-gray-600 hover:underline">{{ __('إلغاء') }}</a>
    </div>

    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ session('error') }}</div>@endif

    <form method="POST" action="{{ route('facility.data-import.check', $token) }}" class="bg-white rounded-lg shadow p-5 space-y-4">
        @csrf
        <h2 class="font-semibold text-gray-800">{{ __('١. اربط أعمدة ملفك بالحقول') }}</h2>
        <div class="grid md:grid-cols-3 gap-3">
            @foreach($upload['headers'] as $i => $h)
            <label class="text-sm border rounded p-2">
                <span class="block text-xs text-gray-500 truncate" title="{{ $h }}">{{ __('عمود') }}: <b>{{ $h !== '' ? $h : '—' }}</b></span>
                <select name="map[{{ $i }}]" class="mt-1 w-full border rounded px-2 py-1 text-sm">
                    <option value="">{{ __('— تجاهل —') }}</option>
                    @foreach($fields as $key => $f)
                        <option value="{{ $key }}" @selected(($upload['mapping'][$i] ?? null) === $key)>{{ $f['label'] }}{{ !empty($f['required']) ? ' *' : '' }}</option>
                    @endforeach
                </select>
            </label>
            @endforeach
        </div>

        @if($options)
        <h2 class="font-semibold text-gray-800 pt-2">{{ __('٢. خيارات') }}</h2>
        <div class="flex flex-wrap gap-4">
            @foreach($options as $name => $o)
                @if($o['type'] === 'bool')
                    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="options[{{ $name }}]" value="1" @checked(!empty($values[$name]))> {{ $o['label'] }}</label>
                @elseif($o['type'] === 'date')
                    <label class="text-sm">{{ $o['label'] }}<input type="date" name="options[{{ $name }}]" value="{{ $values[$name] ?? '' }}" class="block mt-1 border rounded px-2 py-1"></label>
                @elseif($o['type'] === 'select')
                    <label class="text-sm">{{ $o['label'] }}
                        <select name="options[{{ $name }}]" class="block mt-1 border rounded px-2 py-1">
                            <option value="">—</option>
                            @foreach($o['options'] as $v => $l)<option value="{{ $v }}" @selected((string) ($values[$name] ?? '') === (string) $v)>{{ $l }}</option>@endforeach
                        </select>
                    </label>
                @endif
            @endforeach
        </div>
        @endif

        <button class="bg-gray-800 hover:bg-gray-900 text-white rounded-lg px-5 py-2 text-sm">{{ __('تحقق من البيانات') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow p-5 space-y-4">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <h2 class="font-semibold text-gray-800">{{ __('تقرير التحقق') }}</h2>
            <div class="flex gap-2 text-xs">
                <span class="bg-green-100 text-green-800 rounded px-2 py-1">{{ __('سليم') }}: {{ number_format($okCount) }}</span>
                <span class="bg-red-100 text-red-800 rounded px-2 py-1">{{ __('توجد مشاكل') }}: {{ number_format($errorCount - ($fileErrors ? 1 : 0)) }}</span>
            </div>
        </div>

        @if($fileErrors)
            <div class="bg-red-50 border border-red-200 text-red-800 rounded p-3 text-sm space-y-1">@foreach($fileErrors as $m)<div>{{ $m }}</div>@endforeach</div>
        @endif

        @if($errorCount === 0)
            <div class="bg-green-50 border border-green-200 text-green-800 rounded p-3 text-sm">{{ __('كل الأسطر سليمة. الاستيراد يحفظها كلها معا أو لا شيء.') }}</div>
            <form method="POST" action="{{ route('facility.data-import.commit', $token) }}">
                @csrf
                <button class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-5 py-2 text-sm">{{ __('استيراد :n سطر', ['n' => number_format(count($rows))]) }}</button>
            </form>
        @else
            <p class="text-sm text-gray-600">{{ __('صحح الملف وارفعه من جديد، أو عدل ربط الأعمدة وأعد التحقق. لن يحفظ أي سطر ما دامت هناك مشاكل.') }}</p>
        @endif

        <div class="overflow-x-auto max-h-[32rem]">
        <table class="w-full text-xs">
            <thead class="sticky top-0 bg-gray-50"><tr>
                <th class="p-2 text-start">{{ __('سطر') }}</th>
                @foreach($fields as $key => $f)<th class="p-2 text-start whitespace-nowrap">{{ $f['label'] }}</th>@endforeach
                <th class="p-2 text-start">{{ __('المشاكل') }}</th>
            </tr></thead>
            <tbody>
            @foreach(collect($rows)->sortBy(fn ($r, $n) => isset($problems[$n]) ? 0 : 1)->take(500) as $n => $r)
            <tr class="border-b {{ isset($problems[$n]) ? 'bg-red-50' : '' }}">
                <td class="p-2 text-gray-500">{{ $n }}</td>
                @foreach($fields as $key => $f)
                    <td class="p-2 whitespace-nowrap">{{ is_bool($r[$key]) ? ($r[$key] ? '✓' : '') : $r[$key] }}</td>
                @endforeach
                <td class="p-2 text-red-700">{{ implode(' • ', $problems[$n] ?? []) }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @if(count($rows) > 500)<p class="text-xs text-gray-500">{{ __('يعرض أول 500 سطر (الأسطر التي فيها مشاكل أولا).') }}</p>@endif
    </div>
</div>
@endsection
