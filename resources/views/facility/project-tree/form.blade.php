@extends('facility.layouts.app')

@php
    $levelName = $level?->getTranslatedName() ?? __('عنصر');
    $pageTitle = $node->exists ? __('تعديل') . ': ' . $node->title : __('إضافة :level', ['level' => $levelName]);
    // Arabic first: its row shows with no language picker, other languages are optional (same as the project form)
    $nameItems = collect($items ?? [])->sortBy(fn ($r) => ($r['locale'] ?? '') === 'ar' ? 0 : 1)->values();
    if (($nameItems->first()['locale'] ?? null) !== 'ar') {
        $nameItems->prepend(['locale' => 'ar']);
    }
    $posted = collect(old('attributes', []))->mapWithKeys(fn ($r, $k) => [($r['attribute_id'] ?? $k) => $r['value'] ?? '']);
    $valueOf = fn ($id) => $posted->has($id) ? $posted[$id] : ($values[$id] ?? '');
    $imageUrl = $node->main_image ? asset($node->main_image) : null;
@endphp

@section('title', $pageTitle)

@section('content')
<style>
    #nodeNames [data-tr-items] > [data-tr-item]:first-child > .card-body > .d-flex:first-child { display: none !important; }
    #nodeNames [data-tr-items] > [data-tr-item]:first-child { border: 0; box-shadow: none !important; }
    #nodeNames [data-tr-items] > [data-tr-item]:first-child > .card-body { padding: 0; }
    .pj-section { border-top: 1px solid rgba(0,0,0,.08); padding-top: 1rem; margin-top: 1rem; }
    .pj-section > h6 { font-weight: 700; margin-bottom: .75rem; }
</style>
<div class="container mx-auto px-4 py-6" style="max-width:900px">
    {{-- Breadcrumbs: project > ... > parent --}}
    <nav class="text-sm mb-2 flex flex-wrap items-center gap-1 tone-muted">
        <a href="{{ route('facility.project-tree.show', $root) }}"><i class="fas fa-sitemap ml-1"></i>{{ __('شجرة المشروع') }}</a>
        @foreach($crumbs as $c)
            <i class="fas fa-angle-left text-xs"></i>
            <a href="{{ route('facility.project-tree.show', $root) }}#node-{{ $c->id }}">{{ $c->title ?: ('#' . $c->id) }}</a>
        @endforeach
        @if($node->exists && $node->id !== $root->id)
            <i class="fas fa-angle-left text-xs"></i><span class="font-semibold">{{ $node->title }}</span>
        @endif
    </nav>
    <h1 class="text-2xl font-bold mb-4">
        @if($level)<i class="{{ $level->icon ?: 'fas fa-cube' }} ml-1 tone-text"></i>@endif{{ $pageTitle }}
    </h1>

    @if($errors->any())
        <div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="POST" enctype="multipart/form-data" class="bg-white rounded-lg shadow-sm p-5"
          action="{{ $node->exists ? route('facility.project-tree.update', [$root, $node->id]) : route('facility.project-tree.store', $root) }}">
        @csrf
        @if($node->exists)
            @method('PUT')
        @else
            <input type="hidden" name="parent_id" value="{{ $parent->id }}">
            <input type="hidden" name="level_id" value="{{ $level->id }}">
        @endif

        {{-- 1. Name and description, in every language: the same component as projects and products --}}
        <div id="nodeNames">
            @include('components.translations-repeater', [
                'locales' => config('locales.available', []),
                'namePrefix' => 'translations',
                'items' => $nameItems->all(),
                'addLabel' => __('إضافة الاسم بلغة أخرى (اختياري)'),
                'fields' => [
                    ['key' => 'title', 'label' => __('الاسم'), 'requiredFirst' => true, 'placeholder' => __('مثال: :level 1', ['level' => $levelName])],
                    ['key' => 'description', 'label' => __('الوصف'), 'type' => 'textarea', 'rows' => 2],
                ],
            ])
        </div>

        {{-- 2. The fields of this level (and of its category) --}}
        <div class="pj-section">
            <h6>{{ __('خصائص :level', ['level' => $levelName]) }}</h6>
            @include('components.node-fields', [
                'fields' => $fields,
                'values' => $fields->mapWithKeys(fn ($f) => [$f->id => $valueOf($f->id)])->all(),
                'emptyLink' => route('facility.attributes.index', array_filter(['level_id' => $level?->id])),
            ])
        </div>

        {{-- 3. Image --}}
        <div class="pj-section">
            <h6>{{ __('صورة') }} <span class="text-muted fw-normal small">({{ __('اختياري') }})</span></h6>
            <input type="file" name="main_image" accept="image/jpeg,image/png,image/webp" class="form-control">
            @if($imageUrl)
                <img src="{{ $imageUrl }}" alt="" class="mt-2" style="max-height:140px;border-radius:.5rem">
                <label class="d-inline-flex align-items-center gap-1 small mt-2"><input type="checkbox" name="remove_image" value="1"> {{ __('حذف الصورة الحالية') }}</label>
            @endif
        </div>

        <div class="pj-section flex flex-wrap gap-2">
            <button class="btn btn-primary"><i class="fas fa-check me-1"></i>{{ $node->exists ? __('حفظ') : __('إضافة') }}</button>
            <a href="{{ route('facility.project-tree.show', $root) }}" class="btn btn-outline-secondary">{{ __('رجوع') }}</a>
            @if(!$node->exists && \App\Support\FacilityAccess::canOpen('facility.products.create') && in_array(auth()->user()->mainFacility()?->facilityCategory?->platform_mode ?? 'lifecycle', ['real_estate', 'lifecycle'], true))
                {{-- The full product page (offers, location, gallery...) for the same place in the tree --}}
                <a href="{{ route('facility.products.create', ['parent_id' => $parent->id, 'level_id' => $level->id]) }}" class="btn btn-outline-secondary ms-auto">
                    <i class="fas fa-up-right-from-square me-1"></i>{{ __('نموذج المنتج الكامل') }}
                </a>
            @endif
        </div>
    </form>
</div>
@endsection
