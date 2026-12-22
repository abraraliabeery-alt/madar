@extends('layouts.app')

@section('title', __('مواد البناء'))

@section('content')
<div class="min-h-screen bg-gray-50">
    <div class="bg-gradient-to-r from-primary-600 to-primary-800 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 text-center">
            <h1 class="text-3xl md:text-4xl font-bold mb-3">{{ __('مواد البناء') }}</h1>
            <p class="text-lg text-primary-100 max-w-3xl mx-auto">{{ __('منتجات المصانع والموردين: رخام، سيراميك، عزل، حديد وغيرها. اختر المنتج واطلب عرض سعر بالكمية اللي تحتاجها.') }}</p>
        </div>
    </div>

    <div class="bg-white shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">
            <form action="{{ route('public.materials.index') }}" method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                <div class="md:col-span-2">
                    <label for="q" class="block text-sm font-medium text-gray-700 mb-1">{{ __('بحث') }}</label>
                    <input type="text" name="q" id="q" value="{{ request('q') }}" placeholder="{{ __('اسم المنتج أو المصنع') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                </div>
                <div>
                    <label for="city" class="block text-sm font-medium text-gray-700 mb-1">{{ __('المدينة') }}</label>
                    <select name="city" id="city" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                        <option value="">{{ __('كل المدن') }}</option>
                        @foreach($cities as $city)
                            <option value="{{ $city->id }}" @selected((string) request('city') === (string) $city->id)>{{ $city->localized_name ?? $city->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    @if(request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
                    <button class="flex-1 bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-md font-medium">{{ __('بحث') }}</button>
                    @if(request()->hasAny(['q', 'city', 'category']))
                        <a href="{{ route('public.materials.index') }}" class="px-3 py-2 border border-gray-300 rounded-md text-gray-600 hover:bg-gray-50">{{ __('مسح') }}</a>
                    @endif
                </div>
            </form>

            @if($subCategories->isNotEmpty())
                <div class="flex flex-wrap gap-2 mt-4">
                    <a href="{{ route('public.materials.index', request()->except(['category', 'page'])) }}"
                       class="px-3 py-1.5 rounded-full text-sm border {{ request('category') ? 'border-gray-300 text-gray-700 hover:bg-gray-50' : 'bg-primary-600 border-primary-600 text-white' }}">{{ __('الكل') }}</a>
                    @foreach($subCategories as $sub)
                        <a href="{{ route('public.materials.index', array_merge(request()->except(['page']), ['category' => $sub->id])) }}"
                           class="px-3 py-1.5 rounded-full text-sm border {{ (string) request('category') === (string) $sub->id ? 'bg-primary-600 border-primary-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">{{ $sub->getTranslatedName() }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <p class="text-gray-600 mb-6">{{ $products->total() }} {{ __('منتج') }}</p>

        @if($products->count())
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                @foreach($products as $product)
                    <a href="{{ route('public.products.show', $product) }}" class="group bg-white rounded-xl shadow-sm hover:shadow-md transition overflow-hidden flex flex-col">
                        <div class="aspect-[4/3] bg-gray-100 overflow-hidden">
                            <img src="{{ $product->image_url }}" alt="{{ $product->getTranslatedTitle() }}" loading="lazy"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        </div>
                        <div class="p-4 flex flex-col flex-1">
                            <span class="text-xs text-primary-700 font-medium mb-1">{{ $product->category?->getTranslatedName() }}</span>
                            <h3 class="font-semibold text-gray-900 mb-1 line-clamp-2">{{ $product->getTranslatedTitle() }}</h3>
                            <p class="text-sm text-gray-500 mb-3"><i class="fas fa-industry ms-1"></i> {{ $product->facility?->name }}</p>
                            <div class="mt-auto flex items-center justify-between gap-2">
                                <span class="font-bold text-primary-700">{{ $product->material_price_label }}</span>
                                @if($product->availability && $product->availability !== 'in_stock')
                                    <span class="text-xs px-2 py-0.5 rounded-full {{ $product->availability === 'out_of_stock' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700' }}">{{ \App\Services\MaterialCatalog::availabilityOptions()[$product->availability] ?? '' }}</span>
                                @endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
            @if($products->hasPages())
                <div class="mt-10">{{ $products->links() }}</div>
            @endif
        @else
            <div class="bg-white rounded-xl shadow-sm p-10 text-center">
                <i class="fas fa-boxes-stacked text-4xl text-gray-300 mb-3"></i>
                <h3 class="text-lg font-semibold text-gray-900 mb-1">{{ __('ما فيه منتجات هنا بعد') }}</h3>
                <p class="text-gray-600">{{ __('جرب تصنيف ثاني أو امسح البحث.') }}</p>
            </div>
        @endif
    </div>
</div>
@endsection
