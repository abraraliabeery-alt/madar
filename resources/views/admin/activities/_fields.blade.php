@php $byLocale = $a ? $a->translations->keyBy('locale') : collect(); @endphp
<div class="row g-3">
    <div class="col-md-3">
        <label class="form-label">{{ __('الرمز (إنجليزي)') }}</label>
        @if($a)
            <input class="form-control" value="{{ $a->code }}" disabled>
        @else
            <input name="code" class="form-control" value="{{ old('code') }}" required maxlength="40" pattern="[a-z][a-z0-9_]{1,39}" placeholder="furniture_showroom" dir="ltr">
        @endif
    </div>
    <div class="col-md-3">
        <label class="form-label">{{ __('الأيقونة') }}</label>
        <input name="icon" class="form-control" value="{{ old('icon', $a->icon ?? '') }}" maxlength="60" placeholder="fa-store" dir="ltr">
    </div>
    <div class="col-md-2">
        <label class="form-label">{{ __('الترتيب') }}</label>
        <input type="number" name="sort" min="0" class="form-control" value="{{ old('sort', $a->sort ?? 0) }}">
    </div>
    <div class="col-md-2 d-flex align-items-end">
        <label class="form-check"><input type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $a->is_active ?? true))> {{ __('مفعل') }}</label>
    </div>
</div>
<div class="row g-3 mt-1">
    @foreach($locales as $code => $meta)
        <div class="col-md-6">
            <label class="form-label">{{ $meta['native_name'] ?? $code }} — {{ __('الاسم') }}</label>
            <input name="translations[{{ $code }}][name]" class="form-control mb-2" value="{{ old("translations.$code.name", $byLocale[$code]->name ?? '') }}" maxlength="255" dir="{{ ($meta['direction'] ?? 'ltr') }}">
            <textarea name="translations[{{ $code }}][description]" class="form-control" rows="2" maxlength="1000" placeholder="{{ __('وصف مختصر') }}" dir="{{ ($meta['direction'] ?? 'ltr') }}">{{ old("translations.$code.description", $byLocale[$code]->description ?? '') }}</textarea>
        </div>
    @endforeach
</div>
