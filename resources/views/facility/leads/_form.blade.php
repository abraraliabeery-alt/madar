@php
    $leadCat = auth()->user()?->mainFacility()?->facilityCategory;
    $leadRealEstate = $leadCat?->isRealEstate() ?? true;
    $leadContracting = $leadCat?->isContracting() ?? false;
@endphp
<div class="row g-3">
    <div class="col-12">
        @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'name', 'label' => __('الاسم'), 'requiredFirst' => true], ['key' => 'notes', 'label' => __('ملاحظات'), 'type' => 'textarea', 'rows' => 3]], 'items' => \App\Support\Translations::items($lead ?? null, ['name','notes'])])
    </div>
    <div class="col-md-3">
        <label class="form-label">{{ __('الجوال') }}</label>
        <input type="text" name="phone" class="form-control" value="{{ old('phone', $lead->phone ?? '') }}" dir="ltr">
    </div>
    <div class="col-md-3">
        <label class="form-label">{{ __('البريد') }}</label>
        <input type="email" name="email" class="form-control" value="{{ old('email', $lead->email ?? '') }}" dir="ltr">
    </div>

    <div class="col-md-3">
        <label class="form-label">{{ __('المصدر') }}</label>
        <select name="source" class="form-select">
            <option value="">—</option>
            @foreach(\App\Models\Lead::SOURCES as $key => $label)
                <option value="{{ $key }}" @selected(old('source', $lead->source ?? '') === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>
    @if($leadRealEstate)
    <div class="col-md-3">
        <label class="form-label">{{ __('الاهتمام') }}</label>
        <select name="interest_type" class="form-select">
            <option value="">—</option>
            <option value="buy" @selected(old('interest_type', $lead->interest_type ?? '') === 'buy')>{{ __('شراء') }}</option>
            <option value="rent" @selected(old('interest_type', $lead->interest_type ?? '') === 'rent')>{{ __('إيجار') }}</option>
        </select>
    </div>
    @endif
    <div class="col-md-3">
        <label class="form-label">{{ __('المرحلة') }}</label>
        <select name="stage" class="form-select" data-lost-toggle="#leadLostReason">
            @foreach(\App\Models\Lead::STAGES as $key => $label)
                <option value="{{ $key }}" @selected(old('stage', $lead->stage ?? 'new') === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3" id="leadLostReason">
        <label class="form-label">{{ __('سبب الخسارة') }}</label>
        <select name="lost_reason" class="form-select @error('lost_reason') is-invalid @enderror">
            <option value="">—</option>
            @foreach(\App\Models\Lead::LOST_REASONS as $key => $label)
                <option value="{{ $key }}" @selected(old('lost_reason', $lead->lost_reason ?? '') === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
        @error('lost_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        <label class="form-label">{{ __('الميزانية') }}</label>
        <input type="number" name="budget" class="form-control" min="0" step="0.01" value="{{ old('budget', $lead->budget ?? '') }}">
    </div>

    @if($leadContracting)
    <div class="col-md-6">
        <label class="form-label">{{ __('نوع المشروع / الأعمال') }}</label>
        <input type="text" name="project_type" class="form-control" maxlength="100" value="{{ old('project_type', $lead->project_type ?? '') }}" placeholder="{{ __('مثال: فيلا سكنية، تشطيب، بنية تحتية') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">{{ __('موقع المشروع') }}</label>
        <input type="text" name="location" class="form-control" maxlength="255" value="{{ old('location', $lead->location ?? '') }}">
    </div>
    @endif

    @if($leadRealEstate)
    <div class="col-md-6">
        <label class="form-label">{{ __('العقار المهتم به') }}</label>
        <select name="product_id" class="form-select">
            <option value="">—</option>
            @foreach($products as $product)
                <option value="{{ $product->id }}" @selected(old('product_id', $lead->product_id ?? '') == $product->id)>
                    {{ $product->getTranslatedTitle() ?: '#'.$product->id }}
                </option>
            @endforeach
        </select>
    </div>
    @endif
    <div class="col-md-6">
        <label class="form-label">{{ __('الموظف المسؤول') }}</label>
        <select name="assigned_to" class="form-select">
            <option value="">—</option>
            @foreach($users as $u)
                <option value="{{ $u->id }}" @selected(old('assigned_to', $lead->assigned_to ?? '') == $u->id)>{{ $u->name }}</option>
            @endforeach
        </select>
    </div>

    

    <div class="col-12"><x-custom-fields entity="lead" :model="$lead" /></div>
</div>
@include('facility.leads._lost-reason-toggle')
