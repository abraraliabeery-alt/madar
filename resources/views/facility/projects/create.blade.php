@extends('facility.layouts.app')

@section('title', __('مشروع جديد'))

@section('content')
<div class="container-fluid py-4" style="max-width: 860px">
    <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('مشروع جديد') }}</h1>
            <p class="text-muted mb-0">{{ __('أنشئ المشروع هنا، أو ينشأ تلقائيا لما تقبل عرضا على طلب تنفيذ.') }}</p>
        </div>
        <a href="{{ route('facility.projects.index') }}" class="btn btn-outline-secondary btn-sm text-nowrap">{{ __('عودة للمشاريع') }}</a>
    </div>

    @if($facility->facilityCategory?->isRealEstate() && \Illuminate\Support\Facades\Route::has('facility.accounting.real-estate.index'))
        <div class="alert alert-info d-flex align-items-center justify-content-between gap-2 py-2">
            <span class="small"><i class="fas fa-city me-1"></i>{{ __('مشروع تبنيه لتبيع وحداته؟ أنشئه من التطوير العقاري ليكون له حساب ضمان ووحدات ومبيعات ومراحل تطوير.') }}</span>
            <a href="{{ route('facility.accounting.real-estate.index') }}" class="btn btn-sm btn-primary text-nowrap">{{ __('مشروع تطوير جديد') }}</a>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('facility.projects.store') }}" class="vstack gap-3" enctype="multipart/form-data">
                @csrf

                @include('facility.projects._form', ['project' => null, 'items' => []])

                @if($templates->isNotEmpty())
                <div class="border rounded p-3">
                    <label for="template_id" class="form-label"><i class="fas fa-clone ms-1"></i>{{ __('ابدأ من مشروع سابق (اختياري)') }}</label>
                    <select id="template_id" name="template_id" class="form-select">
                        <option value="">{{ __('مشروع فارغ') }}</option>
                        @foreach($templates as $t)
                            @php
                                $parts = array_filter([
                                    $t->boq_count ? __('بنود') . ': ' . $t->boq_count : null,
                                    $t->phases_count ? __('مراحل') . ': ' . $t->phases_count : null,
                                    $t->attributes_count ? __('خصائص') . ': ' . $t->attributes_count : null,
                                ]);
                            @endphp
                            <option value="{{ $t->id }}" @selected(old('template_id') == $t->id)>{{ $t->title ?: ('#' . $t->id) }} ({{ implode('، ', $parts) }})</option>
                        @endforeach
                    </select>
                    {{-- Copy options only matter once a previous project is chosen --}}
                    <div id="templateOptions" class="{{ old('template_id') ? '' : 'd-none' }}">
                        <label class="d-inline-flex align-items-center gap-1 mt-2 small"><input type="checkbox" name="template_quantities" value="1" @checked(old('template_quantities', '1'))> {{ __('انسخ الكميات أيضا') }}</label>
                        <p class="text-muted small mb-0 mt-1">{{ __('ينسخ جدول الكميات (بدون أوامر التغيير) وخصائص المشروع، والبرنامج الزمني يبدأ من تاريخ بداية المشروع. لا ينسخ أي شيء مالي.') }}</p>
                    </div>
                </div>
                <script>
                    (function () {
                        var sel = document.getElementById('template_id'), box = document.getElementById('templateOptions');
                        if (!sel || !box) return;
                        function sync() { box.classList.toggle('d-none', !sel.value); box.querySelectorAll('input').forEach(function (i) { i.disabled = !sel.value; }); }
                        sel.addEventListener('change', sync); sync();
                    })();
                </script>
                @endif

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('facility.projects.index') }}" class="btn btn-outline-secondary">{{ __('إلغاء') }}</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save ms-2"></i>{{ __('إنشاء المشروع') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
