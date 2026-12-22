@extends('facility.layouts.app')

@section('title', __('مخزون المواد'))

@section('content')
<div class="field-screen p-4 md:p-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ __('مخزون المواد') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('الوارد من أوامر الشراء والمصروف على المشاريع') }}</p>
        </div>
        <a href="{{ route('facility.procurement.index') }}" class="px-4 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">{{ __('أوامر الشراء') }}</a>
    </div>

    @if($errors->any())<div class="bg-red-50 text-red-600 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-4">{{ __('الأرصدة الحالية') }}</h2>
            <table class="w-full text-sm text-right">
                <thead class="bg-gray-50 text-gray-600">
                    <tr><th class="px-3 py-2">{{ __('المادة') }}</th><th class="px-3 py-2">{{ __('الوحدة') }}</th><th class="px-3 py-2">{{ __('الرصيد') }}</th></tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($stock as $s)
                    <tr><td class="px-3 py-2 font-semibold">{{ $s->description }}</td><td class="px-3 py-2">{{ $s->unit ?? '—' }}</td><td class="px-3 py-2 font-bold text-indigo-600">{{ $s->stock + 0 }}</td></tr>
                    @empty
                    <tr><td colspan="3" class="px-3 py-6 text-center text-gray-400">{{ __('المخزون فارغ') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold text-gray-700 mb-4">{{ __('صرف مواد على مشروع') }}</h2>
            <form method="POST" action="{{ route('facility.procurement.issue') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">{{ __('المادة') }}</label>
                        <select name="description" required class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">{{ __('— اختر —') }}</option>
                            @foreach($stock as $s)
                            <option value="{{ $s->description }}">{{ $s->description }} ({{ $s->stock + 0 }} {{ $s->unit }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">{{ __('الوحدة') }}</label>
                        <input name="unit" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    @if($warehouses->isNotEmpty())
                    <div class="col-span-2">
                        <label class="block text-sm text-gray-600 mb-1">{{ __('من المستودع') }}</label>
                        <select name="warehouse_id" class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">{{ __('المستودع الرئيسي') }}</option>
                            @foreach($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }} — {{ $w->tr('name') }}</option>@endforeach
                        </select>
                        <a href="{{ route('facility.warehouses.index') }}" class="text-xs tone-text">{{ __('الرصيد في كل مستودع') }}</a>
                    </div>
                    @endif
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">{{ __('الكمية') }}</label>
                        <input type="number" name="quantity" step="0.001" min="0.001" required class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm text-gray-600 mb-1">{{ __('المشروع') }}</label>
                        <select name="product_id" required class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">{{ __('— اختر —') }}</option>
                            @foreach($projects as $p)
                            <option value="{{ $p->id }}">{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? __('مشروع #').$p->id }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">{{ __('ملاحظات') }}</label>
                    <input name="notes" class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <button class="px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold">{{ __('تسجيل الصرف') }}</button>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mt-6">
        <h2 class="font-bold text-gray-700 mb-4">{{ __('سجل الحركات') }}</h2>
        <table class="w-full text-sm text-right">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-3 py-2">{{ __('التاريخ') }}</th><th class="px-3 py-2">{{ __('النوع') }}</th><th class="px-3 py-2">{{ __('المادة') }}</th>
                    <th class="px-3 py-2">{{ __('الكمية') }}</th><th class="px-3 py-2">{{ __('المشروع') }}</th><th class="px-3 py-2">{{ __('ملاحظات') }}</th><th class="px-3 py-2">{{ __('بواسطة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($movements as $m)
                <tr>
                    <td class="px-3 py-2 text-xs text-gray-500">{{ $m->created_at->format('Y-m-d H:i') }}</td>
                    <td class="px-3 py-2"><span class="px-2 py-0.5 rounded text-xs {{ $m->type === 'in' ? 'bg-green-100 text-green-700' : 'bg-orange-100 text-orange-700' }}">{{ $m->type === 'in' ? __('وارد') : __('صادر') }}</span></td>
                    <td class="px-3 py-2 font-semibold">{{ $m->description }}</td>
                    <td class="px-3 py-2">{{ $m->quantity + 0 }} {{ $m->unit }}</td>
                    <td class="px-3 py-2 text-xs">{{ ($m->product?->translations->firstWhere('locale', app()->getLocale()) ?? $m->product?->translations->first())?->title ?? '—' }}</td>
                    <td class="px-3 py-2 text-xs text-gray-500">{{ $m->notes ?? '—' }}</td>
                    <td class="px-3 py-2 text-xs text-gray-500">{{ $m->creator?->name ?? '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-3 py-6 text-center text-gray-400">{{ __('لا حركات بعد') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
