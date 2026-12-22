@extends('facility.layouts.app')

@section('title', __('facility.sidebar.profile'))

@section('content')
<div class="container-fluid">
    <div class="mb-3">
        <h1 class="h4 fw-bold mb-1">{{ __('facility.sidebar.profile') }}</h1>
        <p class="text-muted small mb-0">{{ $facility->name }}</p>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('facility.profile.update') }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'name', 'label' => __('اسم المنشأة'), 'requiredFirst' => true]], 'items' => $facility->translations->count() ? $facility->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all() : [['locale' => app()->getLocale(), 'name' => $facility->name]]])
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ __('الجوال') }}</label>
                        <input type="text" name="phone" class="form-control" value="{{ old('phone', $facility->phone ?? $facility->phone_number) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ __('البريد الإلكتروني') }}</label>
                        <input type="email" name="email" class="form-control" value="{{ old('email', $facility->email) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ __('الموقع الإلكتروني') }}</label>
                        <input type="url" name="website" class="form-control" value="{{ old('website', $facility->website) }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">{{ __('العنوان') }}</label>
                        <input type="text" name="address" class="form-control" value="{{ old('address', $facility->address) }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">{{ __('الوصف') }}</label>
                        <textarea name="description" class="form-control" rows="3">{{ old('description', $facility->description) }}</textarea>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('الرقم الضريبي') }}</label>
                        <input type="text" name="tax_number" class="form-control" dir="ltr" value="{{ old('tax_number', $facility->tax_number) }}" placeholder="3xxxxxxxxxxxxx">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('سنة التأسيس') }}</label>
                        <input type="number" name="established_year" class="form-control" dir="ltr" min="1900" max="{{ date('Y') }}" value="{{ old('established_year', $facility->established_year) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('السجل التجاري') }}</label>
                        <input type="text" name="commercial_register_number" class="form-control" dir="ltr" value="{{ old('commercial_register_number', $facility->commercial_register_number) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('تصنيف المقاولين') }}</label>
                        <input type="text" name="contractor_classification" class="form-control" value="{{ old('contractor_classification', $facility->contractor_classification) }}" placeholder="{{ __('مثال: الدرجة الأولى — مباني') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">IBAN</label>
                        <input type="text" name="iban" class="form-control" dir="ltr" value="{{ old('iban', $facility->iban) }}" placeholder="SAxx xxxx xxxx xxxx xxxx xxxx" maxlength="34">
                    </div>
                    <div class="col-12">
                        <label class="form-label">{{ __('السجل التجاري (PDF / صورة)') }}</label>
                        <input type="file" name="qualification_commercial_register" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> {{ __('حفظ التعديلات') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
