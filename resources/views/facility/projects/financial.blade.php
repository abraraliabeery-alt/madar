@extends('facility.layouts.app')

@section('title', __('التقرير المالي للمشاريع'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <a href="{{ route('facility.projects.index') }}" class="text-xs text-gray-400 hover:text-gray-600"><i class="fas fa-arrow-right ml-1"></i>{{ __('مشاريع التنفيذ') }}</a>
        <h1 class="text-2xl font-semibold text-gray-800 mt-1">{{ __('التقرير المالي للمشاريع') }}</h1>
        <p class="text-sm text-gray-500">{{ __('قيمة العقود، نسب الإنجاز المعتمدة، المحتجزات، والتكلفة مقابل الربحية لكل مشروع.') }}</p>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-gray-800">{{ number_format($totals['contract_value'], 2) }}</p>
            <p class="text-xs text-gray-500">{{ __('قيمة العقود') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-blue-700">{{ number_format($totals['certified'], 2) }}</p>
            <p class="text-xs text-gray-500">{{ __('أعمال معتمدة (مستخلصات)') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-gray-800">{{ number_format($totals['cost'], 2) }}</p>
            <p class="text-xs text-gray-500">{{ __('تكلفة حتى تاريخه') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-amber-600">{{ number_format($totals['held'], 2) }}</p>
            <p class="text-xs text-gray-500">{{ __('محتجزات محتجزة') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold text-green-600">{{ number_format($totals['released'], 2) }}</p>
            <p class="text-xs text-gray-500">{{ __('محتجزات محررة') }}</p>
        </div>
        <div class="bg-white rounded-lg shadow-sm p-4 text-center">
            <p class="text-2xl font-bold {{ $totals['outstanding'] > 0 ? 'text-red-600' : 'text-green-600' }}">{{ number_format($totals['outstanding'], 2) }}</p>
            <p class="text-xs text-gray-500">{{ __('محتجزات قائمة') }}</p>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 text-gray-600 text-xs">
                    <th class="px-4 py-3 text-right">{{ __('المشروع') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('قيمة العقد') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('نسبة الإنجاز') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('المعتمد') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('التكلفة') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('هامش محقق') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('هامش متوقع') }}</th>
                    <th class="px-4 py-3 text-center">{{ __('محتجز قائم') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-gray-100">
                        <td class="px-4 py-3">
                            <a href="{{ route('facility.projects.show', $row['project']) }}" class="text-blue-700 hover:underline font-medium">{{ $row['project']->getTranslatedTitle() ?: (__('مشروع #') . $row['project']->id) }}</a>
                        </td>
                        <td class="px-4 py-3 text-center">{{ number_format($row['contract_value'], 2) }}</td>
                        <td class="px-4 py-3 text-center">
                            <div class="w-20 mx-auto bg-gray-200 rounded-full h-2">
                                <div class="bg-blue-600 h-2 rounded-full" style="width: {{ min(100, $row['percent']) }}%"></div>
                            </div>
                            <span class="text-xs text-gray-500">{{ number_format($row['percent'], 1) }}%</span>
                        </td>
                        <td class="px-4 py-3 text-center">{{ number_format($row['certified'], 2) }}</td>
                        <td class="px-4 py-3 text-center">{{ number_format($row['cost'], 2) }}</td>
                        <td class="px-4 py-3 text-center font-medium {{ $row['earned_margin'] >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ number_format($row['earned_margin'], 2) }}</td>
                        <td class="px-4 py-3 text-center font-medium {{ $row['margin'] >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ number_format($row['margin'], 2) }}</td>
                        <td class="px-4 py-3 text-center {{ $row['outstanding'] > 0 ? 'text-amber-600' : 'text-gray-400' }}">{{ number_format($row['outstanding'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">{{ __('لا توجد مشاريع بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
