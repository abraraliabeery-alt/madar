@extends('facility.layouts.app')

@section('title', __('وصفات الإنتاج'))

@section('content')
<div class="p-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">{{ __('وصفات الإنتاج') }}</h1>
        @if(\App\Support\FacilityAccess::can(auth()->user(), 'workorders.factory'))
            <a href="{{ route('facility.recipes.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">{{ __('+ وصفة جديدة') }}</a>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">{{ __('الوصفة') }}</th>
                    <th class="px-4 py-3">{{ __('الوحدة') }}</th>
                    <th class="px-4 py-3">{{ __('المواد') }}</th>
                    <th class="px-4 py-3">{{ __('تكلفة الوحدة التقديرية') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($recipes as $recipe)
                    <tr>
                        <td class="px-4 py-3 font-semibold text-gray-800">{{ $recipe->name }}</td>
                        <td class="px-4 py-3">{{ $recipe->unit ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $recipe->items_count }} {{ __('مادة') }}</td>
                        <td class="px-4 py-3">
                            @php $cost = $recipe->estimatedUnitCost(); @endphp
                            {{ $cost !== null ? number_format($cost, 2) . ' ' . __('ر.س') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-left">
                            @if(\App\Support\FacilityAccess::can(auth()->user(), 'workorders.factory'))
                                <a href="{{ route('facility.recipes.edit', $recipe) }}" class="text-indigo-600 hover:underline text-xs">{{ __('تعديل') }}</a>
                                <form method="POST" action="{{ route('facility.recipes.destroy', $recipe) }}" class="inline" onsubmit="return confirm('{{ __('حذف الوصفة؟') }}')">
                                    @csrf @method('DELETE')
                                    <button class="text-red-600 hover:underline text-xs mr-2">{{ __('حذف') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">{{ __('لا وصفات بعد — الوصفة تحدد مواد كل وحدة منتجة وتستخدم للصرف التلقائي في أوامر العمل') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $recipes->links() }}
</div>
@endsection
