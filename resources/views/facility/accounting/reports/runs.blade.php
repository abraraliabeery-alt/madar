@extends('facility.layouts.app')

@section('title', __('التقارير الكبيرة'))

@section('content')
@php($isAr = app()->getLocale() === 'ar')
<div class="container mx-auto px-4 my-8 max-w-6xl">
    <div class="flex justify-between items-center mb-4">
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ __('التقارير الكبيرة') }}</h1>
            <p class="text-sm text-gray-500">{{ __('للفترات الطويلة وكل الحركات: يجهز التقرير في الخلفية دون إبطاء النظام، ثم يظهر رابط التنزيل (ملف CSV يفتح في Excel). تحفظ الملفات :days أيام.', ['days' => \App\Models\ReportRun::KEEP_DAYS]) }}</p>
        </div>
        <a href="{{ route('facility.accounting.reports.index') }}" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg text-sm">{{ __('العودة للتقارير') }}</a>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 mb-4">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3 mb-4">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3 mb-4">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('facility.accounting.reports.runs.store') }}" class="bg-white rounded-lg shadow p-4 mb-6 grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
        @csrf
        <label class="text-sm">{{ __('التقرير') }}
            <select name="report" class="mt-1 w-full border rounded-lg px-2 py-2">
                @foreach(\App\Models\ReportRun::REPORTS as $key => $names)
                    <option value="{{ $key }}" @selected(old('report', request('report')) === $key)>{{ $names[$isAr ? 0 : 1] }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">{{ __('من') }}<input type="date" name="from" value="{{ old('from', request('from', now()->startOfYear()->toDateString())) }}" class="mt-1 w-full border rounded-lg px-2 py-2"></label>
        <label class="text-sm">{{ __('إلى') }}<input type="date" name="to" value="{{ old('to', request('to', now()->toDateString())) }}" class="mt-1 w-full border rounded-lg px-2 py-2"></label>
        <label class="text-sm">{{ __('الحساب (اختياري)') }}
            <select name="account_id" class="mt-1 w-full border rounded-lg px-2 py-2">
                <option value="">{{ __('كل الحسابات') }}</option>
                @foreach($accounts as $a)
                    <option value="{{ $a->id }}" @selected((string) old('account_id', request('account_id')) === (string) $a->id)>{{ $a->account_code }} — {{ $isAr ? $a->account_name_ar : $a->account_name_en }}</option>
                @endforeach
            </select>
        </label>
        <button class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">{{ __('تجهيز في الخلفية') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-4 py-2 text-right">{{ __('التقرير') }}</th><th class="px-4 py-2 text-right">{{ __('المعايير') }}</th>
                <th class="px-4 py-2 text-right">{{ __('الحالة') }}</th><th class="px-4 py-2 text-right">{{ __('الصفوف') }}</th>
                <th class="px-4 py-2 text-right">{{ __('بواسطة') }}</th><th class="px-4 py-2 text-right">{{ __('الوقت') }}</th><th></th>
            </tr></thead>
            <tbody>
            @forelse($runs as $run)
                <tr class="border-t" data-run="{{ $run->id }}" data-status="{{ $run->status }}">
                    <td class="px-4 py-2">{{ $run->label() }}</td>
                    <td class="px-4 py-2 text-xs text-gray-600" dir="ltr">{{ collect($run->params)->map(fn ($v, $k) => $k . ': ' . $v)->implode(' · ') }}</td>
                    <td class="px-4 py-2 run-status">
                        @php($cls = ['done' => 'bg-green-100 text-green-800', 'failed' => 'bg-red-100 text-red-800', 'running' => 'bg-blue-100 text-blue-800'][$run->status] ?? 'bg-yellow-100 text-yellow-800')
                        <span class="px-2 py-1 rounded {{ $cls }}">{{ ['queued' => __('في الانتظار'), 'running' => __('قيد التجهيز'), 'done' => __('جاهز'), 'failed' => __('فشل')][$run->status] ?? $run->status }}</span>
                    </td>
                    <td class="px-4 py-2">{{ $run->row_count !== null ? number_format($run->row_count) : '—' }}</td>
                    <td class="px-4 py-2">{{ $run->user?->name }}</td>
                    <td class="px-4 py-2 text-xs">{{ $run->created_at?->format('Y-m-d H:i') }}@if($run->finished_at && $run->started_at) · {{ $run->started_at->diffInSeconds($run->finished_at) }}s @endif</td>
                    <td class="px-4 py-2">
                        @if($run->status === 'done')
                            <a href="{{ route('facility.accounting.reports.runs.download', $run->id) }}" class="text-blue-600 hover:underline">{{ __('تنزيل') }} ({{ number_format(($run->file_size ?? 0) / 1048576, 1) }} MB)</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">{{ __('لا توجد تقارير بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($runs->whereIn('status', ['queued', 'running'])->isNotEmpty())
<script>setTimeout(() => location.reload(), 5000);</script>
@endif
@endsection
