@extends('admin.layouts.app')

@section('title', __('أنشطة الأعمال'))

@section('content')
@php
    $fields = function ($a = null) use ($locales) {
        return compact('a', 'locales');
    };
@endphp
<div class="container-fluid">
    <div class="card mb-4">
        <div class="card-header"><h4 class="mb-0">{{ __('أنشطة الأعمال') }}</h4></div>
        <div class="card-body">
            <p class="text-muted mb-3">{{ __('قائمة الأنشطة التي تستطيع الشركات تشغيلها. إضافة نشاط جديد هنا لا تحتاج تعديل الكود.') }}</p>
            @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

            <form method="POST" action="{{ route('admin.activities.store') }}" class="border rounded p-3 mb-4">
                @csrf
                <h6 class="mb-3"><i class="fas fa-plus"></i> {{ __('نشاط جديد') }}</h6>
                @include('admin.activities._fields', $fields(null))
                <button class="btn btn-primary mt-3">{{ __('إضافة') }}</button>
            </form>

            @foreach($activities as $a)
                <details class="border rounded mb-2">
                    <summary class="p-3 d-flex justify-content-between align-items-center">
                        <span><i class="fas {{ $a->icon ?: 'fa-puzzle-piece' }}"></i> <strong>{{ $a->name() }}</strong> <code class="ms-2">{{ $a->code }}</code></span>
                        <span>
                            @unless($a->is_active)<span class="badge bg-secondary">{{ __('معطل') }}</span>@endunless
                            <span class="badge bg-info">{{ $a->facilities_count }} {{ __('شركة') }}</span>
                        </span>
                    </summary>
                    <form method="POST" action="{{ route('admin.activities.update', $a) }}" class="p-3 border-top">
                        @csrf @method('PUT')
                        @include('admin.activities._fields', $fields($a))
                        <button class="btn btn-primary mt-3">{{ __('حفظ') }}</button>
                    </form>
                </details>
            @endforeach
        </div>
    </div>
</div>
@endsection
