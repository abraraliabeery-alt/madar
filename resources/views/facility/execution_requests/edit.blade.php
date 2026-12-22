@extends('facility.layouts.app')

@section('title', __('facility.execution_requests.edit'))
@section('content')
<div class="container-fluid py-4">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('تعديل طلب التنفيذ') }}</h1>
            <p class="text-muted mb-0">{{ __('تحديث بيانات الطلب — الطلبات المرساة لا يمكن تعديلها.') }}</p>
        </div>
        <a href="{{ route('facility.execution-requests.show', $executionRequest) }}" class="btn btn-outline-secondary btn-sm">{{ __('عودة للطلب') }}</a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('facility.execution-requests.update', $executionRequest) }}" class="vstack gap-4">
                @csrf
                @method('PUT')

                <div class="border rounded-3 p-3">
                    <div class="fw-bold mb-2">{{ __('الترجمات') }}</div>
                    @foreach($executionRequest->translations as $i => $t)
                        <div class="row g-3 mb-2">
                            <div class="col-12 col-md-2">
                                <label class="form-label">{{ __('اللغة') }}</label>
                                <input type="hidden" name="translations[{{ $i }}][locale]" value="{{ $t->locale }}">
                                <input type="text" class="form-control" value="{{ strtoupper($t->locale) }}" disabled>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label">{{ __('العنوان') }} <span class="text-danger">*</span></label>
                                <input type="text" name="translations[{{ $i }}][title]" value="{{ old('translations.'.$i.'.title', $t->title) }}" class="form-control" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label">{{ __('الوصف') }}</label>
                                <input type="text" name="translations[{{ $i }}][description]" value="{{ old('translations.'.$i.'.description', $t->description) }}" class="form-control">
                            </div>
                        </div>
                    @endforeach
                    @if($executionRequest->translations->isEmpty())
                        @php $defaultLocale = app()->getLocale(); @endphp
                        <div class="row g-3 mb-2">
                            <div class="col-12 col-md-2">
                                <label class="form-label">{{ __('اللغة') }}</label>
                                <input type="hidden" name="translations[0][locale]" value="{{ $defaultLocale }}">
                                <input type="text" class="form-control" value="{{ strtoupper($defaultLocale) }}" disabled>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label">{{ __('العنوان') }} <span class="text-danger">*</span></label>
                                <input type="text" name="translations[0][title]" class="form-control" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label">{{ __('الوصف') }}</label>
                                <input type="text" name="translations[0][description]" class="form-control">
                            </div>
                        </div>
                    @endif
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label">{{ __('النوع (اختياري)') }}</label>
                        <input type="text" name="type" value="{{ old('type', $executionRequest->type) }}" class="form-control" placeholder="{{ __('مثال: مقاولات، صيانة، تصميم') }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">{{ __('الأولوية') }}</label>
                        @php $cur = \App\Enums\ExecutionRequestPriority::normalize(old('priority', $executionRequest->priority))->value; @endphp
                        <select name="priority" class="form-select">
                            @foreach(\App\Enums\ExecutionRequestPriority::cases() as $p)
                                <option value="{{ $p->value }}" {{ $cur === $p->value ? 'selected' : '' }}>{{ $p->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">{{ __('تاريخ مستهدف (اختياري)') }}</label>
                        <input type="date" name="due_date" value="{{ old('due_date', $executionRequest->due_date) }}" class="form-control">
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label">{{ __('الميزانية الدنيا (اختياري)') }}</label>
                        <input type="number" step="0.01" name="budget_min" value="{{ old('budget_min', $executionRequest->budget_min) }}" class="form-control">
                        @error('budget_min') <div class="text-danger small">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">{{ __('الميزانية القصوى (اختياري)') }}</label>
                        <input type="number" step="0.01" name="budget_max" value="{{ old('budget_max', $executionRequest->budget_max) }}" class="form-control">
                        @error('budget_max') <div class="text-danger small">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('facility.execution-requests.show', $executionRequest) }}" class="btn btn-outline-secondary">{{ __('إلغاء') }}</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save ms-2"></i>
                        {{ __('حفظ التعديلات') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
