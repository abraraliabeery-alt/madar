@extends('facility.layouts.app')

@section('title', __('حقول مخصصة'))

@php
    $typeLabels = ['text' => __('نص'), 'number' => __('رقم'), 'boolean' => __('نعم/لا'), 'textarea' => __('نص طويل'), 'date' => __('تاريخ'), 'select' => __('قائمة')];
    $catName = fn ($c) => $c?->translations?->firstWhere('locale', app()->getLocale())?->name ?? $c?->translations?->first()?->name ?? ('#' . $c?->id);
    $fields = function ($a = null) use ($types, $typeLabels, $categories, $catName, $entities, $levels, $levelFilter) {
        return compact('a', 'types', 'typeLabels', 'categories', 'catName', 'entities', 'levels', 'levelFilter');
    };
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('حقول مخصصة') }}</h1>
        <p class="text-sm">{{ __('عرف حقولا إضافية خاصة بشركتك تظهر في نموذج العقار/المشروع. لا تظهر لأي شركة أخرى.') }}</p>
    </div>

    {{-- Filter by level of the project tree / category --}}
    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-4 flex flex-wrap items-end gap-3 text-sm">
        <label class="flex flex-col">
            <span>{{ __('مستوى المشروع') }}</span>
            <select name="level_id" onchange="this.form.submit()">
                <option value="">{{ __('الكل') }}</option>
                @foreach($levels as $l)
                    <option value="{{ $l->id }}" @selected($levelFilter === $l->id)>{{ $l->getTranslatedName() }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col">
            <span>{{ __('التصنيف') }}</span>
            <select name="category_id" onchange="this.form.submit()">
                <option value="">{{ __('الكل') }}</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}" @selected($categoryFilter === $c->id)>{{ $catName($c) }}</option>
                @endforeach
            </select>
        </label>
        @if(\Illuminate\Support\Facades\Route::has('facility.node-levels.index'))
            <a href="{{ route('facility.node-levels.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-sitemap me-1"></i>{{ __('مستويات المشاريع') }}</a>
        @endif
    </form>

    @if($errors->any())
        <div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('facility.attributes.store') }}" class="bg-white rounded-lg shadow-sm p-5 mb-6">
        @csrf
        <h2 class="text-sm font-semibold mb-4"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('حقل جديد') }}</h2>
        @include('facility.attributes._fields', $fields(null))
        <button class="btn btn-primary mt-4"><i class="fas fa-check me-1"></i>{{ __('إضافة الحقل') }}</button>
    </form>

    @forelse($attributes as $a)
        <details class="bg-white rounded-lg shadow-sm mb-3">
            <summary class="p-5 cursor-pointer flex items-center justify-between flex-wrap gap-3">
                <span class="font-semibold">{{ $a->getTranslatedName() }}</span>
                <span class="flex items-center gap-2 text-xs">
                    <span class="px-2 py-0.5 rounded-full tone-soft">{{ $entities[$a->entity_type] ?? $a->entity_type }}</span>
                    <span class="px-2 py-0.5 rounded-full tone-outline">{{ $typeLabels[$a->type] ?? $a->type }}</span>
                    @if($a->entity_type === 'product' && $a->level)<span class="px-2 py-0.5 rounded-full tone-soft"><i class="fas fa-sitemap ml-1"></i>{{ $a->level->getTranslatedName() }}</span>@endif
                    @if($a->entity_type === 'product')<span class="px-2 py-0.5 rounded-full tone-outline">{{ $a->category ? $catName($a->category) : __('كل التصنيفات') }}</span>@endif
                    @if($a->required)<span class="px-2 py-0.5 rounded-full tone-soft">{{ __('إلزامي') }}</span>@endif
                    @unless($a->is_active)<span class="px-2 py-0.5 rounded-full tone-outline">{{ __('معطل') }}</span>@endunless
                    <span class="px-2 py-0.5 rounded-full tone-soft">{{ $a->values_count }} {{ __("سجل") }}</span>
                </span>
            </summary>
            <div class="px-5 pb-5">
                <form method="POST" action="{{ route('facility.attributes.update', $a) }}">
                    @csrf @method('PUT')
                    @include('facility.attributes._fields', $fields($a))
                    <button class="btn btn-primary mt-4"><i class="fas fa-floppy-disk me-1"></i>{{ __('حفظ') }}</button>
                </form>
                <form method="POST" action="{{ route('facility.attributes.destroy', $a) }}" class="mt-3" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف الحقل؟')) }})">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-secondary btn-sm" @disabled($a->values_count > 0) title="{{ $a->values_count > 0 ? __('عليه بيانات: عطله بدل الحذف') : '' }}"><i class="fas fa-trash me-1"></i>{{ __('حذف الحقل') }}</button>
                </form>
            </div>
        </details>
    @empty
        <p class="text-sm tone-muted">{{ __('ما أضفت أي حقل بعد.') }}</p>
    @endforelse
</div>
@endsection
