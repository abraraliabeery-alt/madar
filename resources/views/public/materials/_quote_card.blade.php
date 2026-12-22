{{-- Price and quote request card of a building-material product (public product page). --}}
@php
    $availability = \App\Services\MaterialCatalog::availabilityOptions()[$product->availability ?? 'in_stock'] ?? null;
    $unitLabel = \App\Services\MaterialCatalog::unitLabel($product->price_unit);
@endphp
<div class="bg-white rounded-lg shadow-lg border border-gray-200 p-6" id="quote">
    <div class="text-sm text-gray-500 mb-1">{{ __('السعر') }}</div>
    <div class="text-3xl font-bold text-gray-900 mb-4">{{ $product->material_price_label }}</div>

    <dl class="grid grid-cols-2 gap-3 text-sm mb-5">
        @if($availability)
            <div class="bg-gray-50 rounded-lg p-3">
                <dt class="text-gray-500">{{ __('التوفر') }}</dt>
                <dd class="font-semibold {{ $product->availability === 'out_of_stock' ? 'text-red-700' : ($product->availability === 'on_order' ? 'text-amber-700' : 'text-green-700') }}">{{ $availability }}</dd>
            </div>
        @endif
        @if($product->lead_time_days !== null)
            <div class="bg-gray-50 rounded-lg p-3">
                <dt class="text-gray-500">{{ __('مدة التوريد') }}</dt>
                <dd class="font-semibold text-gray-900">{{ $product->lead_time_days }} {{ __('يوم') }}</dd>
            </div>
        @endif
        @if($product->min_order_qty)
            <div class="bg-gray-50 rounded-lg p-3">
                <dt class="text-gray-500">{{ __('أقل كمية') }}</dt>
                <dd class="font-semibold text-gray-900">{{ rtrim(rtrim(number_format((float) $product->min_order_qty, 2), '0'), '.') }} {{ $unitLabel }}</dd>
            </div>
        @endif
        @if($unitLabel)
            <div class="bg-gray-50 rounded-lg p-3">
                <dt class="text-gray-500">{{ __('وحدة البيع') }}</dt>
                <dd class="font-semibold text-gray-900">{{ $unitLabel }}</dd>
            </div>
        @endif
    </dl>

    @if(session('quote_requested'))
        <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-4 text-sm">
            <i class="fas fa-check-circle ml-1"></i>
            {{ __('وصلنا طلبك. بنتواصل معك قريبا بعرض السعر.') }}
        </div>
    @else
        <h3 class="text-lg font-semibold text-gray-900 mb-3">{{ __('اطلب عرض سعر') }}</h3>
        <form method="POST" action="{{ route('public.materials.quote', $product) }}" class="space-y-3">
            @csrf
            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
            <div>
                <label for="q_quantity" class="block text-sm font-medium text-gray-700 mb-1">{{ __('الكمية') }}{{ $unitLabel ? ' (' . $unitLabel . ')' : '' }} <span class="text-red-500">*</span></label>
                <input type="number" step="0.01" min="0.01" name="quantity" id="q_quantity" required value="{{ old('quantity', $product->min_order_qty) }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                @error('quantity')<p class="text-red-600 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="q_name" class="block text-sm font-medium text-gray-700 mb-1">{{ __('الاسم') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="q_name" required maxlength="120" value="{{ old('name', auth()->user()?->name) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                    @error('name')<p class="text-red-600 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="q_phone" class="block text-sm font-medium text-gray-700 mb-1">{{ __('رقم الجوال') }} <span class="text-red-500">*</span></label>
                    <input type="tel" name="phone" id="q_phone" required dir="ltr" maxlength="20" value="{{ old('phone', auth()->user()?->phone) }}" placeholder="05xxxxxxxx"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                    @error('phone')<p class="text-red-600 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label for="q_city" class="block text-sm font-medium text-gray-700 mb-1">{{ __('مدينة التوصيل') }}</label>
                <input type="text" name="city" id="q_city" maxlength="100" value="{{ old('city') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label for="q_notes" class="block text-sm font-medium text-gray-700 mb-1">{{ __('ملاحظات') }}</label>
                <textarea name="notes" id="q_notes" rows="2" maxlength="2000" placeholder="{{ __('مثل: المقاس، موعد التوريد، مكان المشروع') }}"
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">{{ old('notes') }}</textarea>
            </div>
            <label class="flex items-start gap-2 text-xs text-gray-600">
                <input type="checkbox" name="consent" value="1" required class="mt-0.5" @checked(old('consent'))>
                <span>{{ __('أوافق على تواصل المنصة معي بخصوص هذا الطلب، وعلى') }} <a href="{{ route('public.privacy') }}" target="_blank" rel="noopener" class="text-primary-600 underline">{{ __('سياسة الخصوصية') }}</a></span>
            </label>
            @error('consent')<p class="text-red-600 text-xs">{{ $message }}</p>@enderror
            <button type="submit" class="w-full bg-primary-600 hover:bg-primary-700 text-white py-3 rounded-lg font-semibold">
                <i class="fas fa-file-invoice-dollar ml-1"></i> {{ __('اطلب عرض سعر') }}
            </button>
            <p class="text-xs text-gray-500 text-center">{{ __('المنصة توصل طلبك للمصنع وترجع لك بالعرض.') }}</p>
        </form>
    @endif
</div>
