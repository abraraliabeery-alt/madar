@extends('facility.layouts.app')

@section('title', __('الحضور اليومي'))

@section('content')
@php
    $attLabels = ['present' => __('حاضر'), 'absent' => __('غائب'), 'leave' => __('إجازة'), 'sick' => __('مرضية')];
    $projectName = fn ($p) => $p ? (($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id)) : null;
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('الحضور اليومي') }}</h1>
            <p class="text-sm">{{ __('سجل حضور العمالة على المواقع — يوم الحضور على مشروع ينحسب من تكلفة المشروع') }}</p>
        </div>
    </div>

    @include('facility.hr._nav')

    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-6 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        <div><label>{{ __('التاريخ') }}</label><input type="date" name="date" value="{{ $date }}" class="w-full"></div>
        <div class="md:col-span-2">
            <label>{{ __('الموقع / المشروع') }}</label>
            <select name="product_id" class="w-full">
                <option value="">{{ __('كل الموظفين') }}</option>
                @foreach($projects as $p)
                    <option value="{{ $p->id }}" @selected((string) $projectId === (string) $p->id)>{{ $projectName($p) }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2"><button class="btn btn-primary">{{ __('عرض') }}</button></div>
    </form>

    <form method="POST" action="{{ route('facility.hr.attendance.save') }}">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="filter_product_id" value="{{ $projectId }}">

        <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-4">
            <div class="flex items-center justify-between flex-wrap gap-2 p-4" data-no-unify>
                <span class="font-semibold">{{ $employees->count() }} {{ __('موظف') }} · {{ \Carbon\Carbon::parse($date)->translatedFormat('l d F Y') }}</span>
                <span class="flex gap-2">
                    <button type="button" class="px-3 py-1.5 rounded-full text-sm tone-outline" onclick="document.querySelectorAll('.att-status').forEach(s => s.value = 'present')"><i class="fas fa-check-double ml-1"></i>{{ __('الكل حاضر') }}</button>
                </span>
            </div>
            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <th>{{ __('الموظف') }}</th>
                        <th>{{ __('الحالة') }}</th>
                        <th>{{ __('الموقع / المشروع') }}</th>
                        <th>{{ __('الساعات') }}</th>
                        <th>{{ __('ساعات إضافية') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $e)
                        @php $r = $records->get($e->id); @endphp
                        <tr>
                            <td>
                                <a href="{{ route('facility.hr.employees.show', $e) }}" class="font-semibold">{{ $e->name }}</a>
                                <span class="block text-xs tone-muted">{{ $e->job_title }}</span>
                            </td>
                            <td>
                                <select name="rows[{{ $e->id }}][status]" class="att-status w-full">
                                    @foreach($attLabels as $k => $l)
                                        <option value="{{ $k }}" @selected(($r->status ?? 'present') === $k)>{{ $l }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <select name="rows[{{ $e->id }}][product_id]" class="w-full">
                                    <option value="">—</option>
                                    @foreach($projects as $p)
                                        <option value="{{ $p->id }}" @selected((string) ($r->product_id ?? $e->product_id) === (string) $p->id)>{{ $projectName($p) }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input type="number" step="0.5" min="0" max="24" name="rows[{{ $e->id }}][hours]" value="{{ $r->hours ?? 8 }}" class="w-full"></td>
                            <td><input type="number" step="0.5" min="0" max="24" name="rows[{{ $e->id }}][overtime_hours]" value="{{ $r->overtime_hours ?? 0 }}" class="w-full"></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center tone-muted py-6">{{ __('لا يوجد موظفون على هذا الموقع.') }} <a href="{{ route('facility.hr.employees.create') }}" class="tone-text font-semibold">{{ __('أضف موظف') }}</a></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($employees->isNotEmpty())
            <div class="flex gap-3">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>{{ __('حفظ الحضور') }}</button>
            </div>
        @endif
    </form>
</div>
@endsection
